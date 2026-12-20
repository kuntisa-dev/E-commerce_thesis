# Phsar Norton service

Laravel 12 serves the marketplace REST API and Filament management pages. Follow the [workspace setup](../README.md) for PostgreSQL, PHP, Reverb and the Next.js client. Composer publishes Filament assets during installation.

## Manage Access

The [Filament page](app/Filament/Pages/ManageAccess.php) serves `/admin/manage-access`. Existing role and permission bookmarks open the same editor. The People tab supports `?tab=people`. The Users link includes an internal account number to open the drawer. Access checks run on mount, on subsequent Livewire requests and in each write service.

- [AccessCatalog](app/Support/AccessCatalog.php) groups the registered actions for display. Donation moderation uses the existing listing rules. Settings follows the category and pickup location permissions. Editing a display label leaves the registered action key intact.
- [Access](app/Services/Access.php) protects role definitions and grants. The page retains a fingerprint of the server-generated proposal and shows impact in batches of 20 people. The service recomputes access under the transaction lock before saving.
- [AssignmentReview](app/Services/AssignmentReview.php) applies grants and removals together. A changed reason, assignment, role grant or effective permission requires a new review. Check the end time in Cambodia time. Storage is UTC.
- The Tailwind stylesheet lives in `resources/css/access.css`. From `frontend/`, run `npm run build:office` to rebuild it independently. The full build includes this step. Deploy `backend/public/build/access.css` with the other public assets and run the pending Laravel migration for role icons and colors. Kantumruy Pro ships with its [font license](public/fonts/kantumruy-pro/LICENSE).

## Authentication and authorization

- Browser requests use Sanctum sessions and CSRF protection. Direct photo requests also use the web middleware stack. Mutations send the token issued by `/sanctum/csrf-cookie`. The browser uses the session exclusively.
- [Permissions](app/Services/Permissions.php) defines the action catalog and resolves the roles granting each key. Authorization checks start and end times on every request. Expired rows remain available for review. Management actions require panel entry and their own permission. [Policies](app/Policies) enforce owner and conversation boundaries. The built-in Administrator role does not override marketplace policies.
- Only the signed-in account receives its own panel access flag. Operator lookup uses a name or an exact Norton identifier. The read-only audit history records decisions without copying conversations. Keep private details out of free-form reasons.
- Sessions use the database driver. Private Reverb subscriptions are authorized at `POST /api/broadcasting/auth` and signed with the member’s local ID. Suspension deletes stored sessions and requests socket termination after commit. The content-free `activity` event tells clients to fetch records again. Clients recheck membership and refresh data when reconnecting.
- Management requests use Filament and Livewire under the same session. `GET /api/management/session` verifies current access when a user returns to an open panel tab. The panel hides previous data until that check succeeds.

## Listing discovery and student profiles

`GET /api/listings` searches titles, categories, poster names and student majors with `q`. Combine `category`, `study_year` and `major` for exact filters. `GET /api/options` derives study years and majors from active students with open listings. It also returns `major_directory` with searchable names, aliases and an availability flag. Exact major filters accept equivalent names and shortcuts from the [search vocabulary](../docs/major-search.md). Additional `sort` values are `category`, `poster`, `study_year` and `major`. Missing values sort last and ties use newest first.

Only the local seeder supplies academic details today. When Norton confirms its ID verification contract and permitted uses, map the verified student record on the server to `$user->syncVerifiedStudies($major, $studyYear)`. The method replaces both fields. Pass a major name and a positive integer representing the year of study, using `null` for each missing value. Confirm the meaning of any calendar year or cohort field before mapping it. Listing forms cannot set these fields. The profile returned to members excludes the Norton identifier.

## Voice messages

Apply the voice message migration before deploying the new client. Both `POST /api/listings/{listing}/conversations` and `POST /api/conversations/{conversation}/messages` accept text in `body` or a multipart file in `voice`. [VoiceClip](app/Services/VoiceClip.php) validates the fixed 16 kHz mono PCM WAV layout, limits duration to 300 ms through 60 seconds and computes the waveform and duration. A full minute uses 1,920,044 bytes. Include the private disk's `voices/` directory in backup and retention planning.

History responses include `voice_ms` and `voice_peaks` for audio. The authenticated client fetches the bytes on demand from `GET /api/conversations/{conversation}/messages/{id}/voice`. Access follows the same participant policy as message history. Blocking stops new messages and preserves old recordings. The inbox and notifications expose no storage paths.

## Paging and traffic

The collection endpoints for listings, donation requests, notifications and conversations return arrays of up to 24 records. A conversation returns the latest 50 messages in chronological order. When the `X-Has-More` header is `1`, keep the filters and increment `page` from 1. Prepend older message pages. The server applies access checks and filtering on every request. These are numbered pages over live records, so changes can move rows between reads. Clients should deduplicate by ID and refresh to reconcile changes.

Use `listing_id` to look up requests or conversations for a listing, `open=1` to narrow requests to current ones, or `conversation_id` to open a thread outside the first page. The API restricts each lookup to the signed-in member. The browser requests older records on demand and coalesces private activity events.

Authenticated marketplace requests share per-account budgets. The pilot defaults are 180 reads and 60 writes per minute. Set `MARKETPLACE_READS_PER_MINUTE` and `MARKETPLACE_WRITES_PER_MINUTE` on the backend to tune them. HTTP 429 includes `Retry-After`. These specific budgets exclude photos, management, session handling and channel authentication. A production rollout needs separate capacity planning for those routes. See [measured workload and limitations](../docs/backend-capacity.md).

## Operator lifecycle

Run Artisan from `backend/` with the project PHP environment. The following examples use a placeholder local account number. Run them only for a confirmed membership change or an authorized recovery.

```sh
php artisan access:membership 7 depart "Confirmed departure"
php artisan access:membership 7 verify "Membership confirmed again"
php artisan access:administrator 7
php artisan donations:expire
```

Departure revokes elevated assignments, closes sessions, hides active listings and pauses affected reservations. Verification restores ordinary membership and leaves any local suspension in place. Provisioning works only for an active member when there is no active administrator. The demo seeder provisions its first administrator once. Re-running setup cannot restore a revoked grant.

The local launcher starts the scheduler and a queue worker. In a deployment, run the scheduler every minute and supervise Reverb and the queue. The proposed operations owner checks `php artisan queue:failed` and the worker logs, investigates the cause and retries an individual job only after checking its effects. The designated access administrator reviews expiring duties and grants renewals with a new reason. Norton must confirm these responsibilities before launch.

## Reservations and moderation

[Handoffs](app/Services/Handoffs.php) locks the parent listing before decisions. A partial unique index covers pending, approved and paused requests. Stock equals total minus approved, paused and collected copies. Repeated actions cannot allocate a second copy. The request event history preserves original and proposed locations and deadlines. The donor can release an approved copy before handoff, continuing the earlier demo behavior.

[Moderation](app/Services/Moderation.php) groups repeat submissions into the current open case for that subject. A separate moderation field keeps removal independent of sold, withdrawn and completed states. A different eligible operator reviews the owner’s appeal. The operator, reasons and before and after values are recorded in the shared audit log for access, directory and moderation changes.

## Category experiment

Set `CATEGORY_SUGGESTIONS` in the backend environment and restart the app. Modes are `off`, `sample`, `invalid` and `timeout`. The local setup uses `sample`. All modes are disabled in production. Try “Python textbook, third edition, pencil notes” and review the exact text before requesting a suggestion. A suggestion never publishes a listing.

The service accepts at most 300 characters, checks for common identifiers and contact details, and accepts only an active category ID. Use synthetic text only. The local limit is ten requests per member per minute. Anonymous attempt rows contain an outcome, duration, timestamp and zero cost. No model calls occur. Provider retention, budgets, administrative spending controls and model accuracy measurements belong to a later live trial.

## Photos and recovery

Each listing accepts up to five JPEG, PNG or WebP images of up to 5 MiB each. Replacement photos replace the whole set. Local uploads live under `storage/app/private` and use an authenticated response with caching disabled. For new uploads larger than 640 pixels on the long side and up to 16 megapixels, the app attempts to generate a private WebP cover using GD. The listing feed uses it only when smaller. Other photos, larger inputs, existing files and failed conversions keep the original. Both versions require the same visibility and membership checks. Replacing a photo removes its old preview. For R2, configure a private bucket, `FILESYSTEM_DISK=s3`, endpoint, bucket and server credentials in the environment. Use region `auto`. Moving existing objects to another disk is a separate operation.

The [restore rehearsal](../scripts/restore-check) uses a throwaway PostgreSQL database and a copy of local media. It does not keep a long-term backup. Agree on encrypted backup storage, retention and a named restore operator before using real data. [Evaluation evidence](../docs/rbac-evaluation.md) includes an open reservation in the recovery check.
