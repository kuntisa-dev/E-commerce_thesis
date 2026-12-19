# Phsar Norton

A private campus marketplace for Norton University. One member account can sell, buy, give items away and request donations. Members arrange handoff and payment themselves.

## Open the local demo

The initial setup has been run on this Mac. Visit [Phsar Norton](http://127.0.0.1:3000) while the services are running. To restart from the project root, use the following command.

```sh
./scripts/serve start
```

Use the exact address above. The website and API share cookies on `127.0.0.1`. Select **Get started** or **Sign in**, then choose a role. Use a private window or another browser profile for the second person. Tabs in the same profile share the current account.

| Account | Try it |
| --- | --- |
| Student · Dara Sok | Find the silver laptop, save it, message the seller and request a Python book. |
| Lecturer · Sopheak Lim | Reply in Messages. Open the laptop from My listings and update its availability. |
| Staff · Malis Chan | Approve a request from Requests, then record the handoff or release the reservation. |
| Administrator · Rina Kim | Open the account menu and select Moderation to review reports, listings, members and action history. |

Choose the initials at the top right to sign out. Demo accounts are shared local identities. Anyone with access to this running demo can choose any role, including administrator. Keep it on loopback and use synthetic data.

## Local commands

| Command | Purpose |
| --- | --- |
| `./scripts/setup` | Prepare the database and environment files, install locked dependencies, migrate, seed and build. Existing credentials and records are preserved. |
| `./scripts/serve` | Start Next.js in development mode, Laravel, Reverb and the queue worker. |
| `./scripts/serve start` | Start the same services using the built frontend. |
| `./scripts/serve stop` | Shut down the running website, API, WebSocket server and worker from another terminal. |
| `./scripts/check` | With the app stopped, run formatting checks, Laravel tests, lint, build and Playwright against a disposable local database and media directory. |
| `./scripts/mysql-local stop` | Stop the private database after stopping the other processes. Its records persist. |

Press **Ctrl+C** in the server terminal to stop web, API, worker and WebSocket processes. MySQL stays available until stopped separately. App logs live under `.local/` and `backend/storage/logs/`.

## Setup on another machine

The Bash helper scripts target macOS with MySQL Community Server, PHP 8.4 with intl, GD, PDO MySQL and SQLite, Composer 2, Node.js 22 or newer, npm, OpenSSL and curl. Chrome is used for browser checks. To use bundled Chromium instead, run `npx playwright install chromium` in `frontend/`, then use `PW_CHANNEL=chromium ./scripts/check` from the root.

1. Make sure the MySQL binaries are in `/usr/local/mysql/bin` or on PATH. For another installation, export `MYSQL_BIN` pointing at the directory containing `mysqld`, `mysql` and `mysqladmin`.
2. Check PHP with `php -m`. On the original Homebrew PHP 8.4.15 build only, `./scripts/build-intl` compiles the missing intl module into `.local/` using the matching PHP source, ICU 78, phpize, pkg-config, autoconf and the command line tools. The helper scripts load it per process. This Mac already has the local module.
3. Run `./scripts/setup` and then `./scripts/serve start`. The wrapper expects ports 3000, 8000 and 8080 to be free. The private MySQL instance uses a Unix socket inside the owner-only `.local/` directory with networking disabled. Its database users have no passwords. Never reuse these settings for a networked database.
4. If moving an existing installation, update the absolute `DB_SOCKET` path in `backend/.env` and, if needed, the local extension path in `.local/php/intl.ini`. Never commit credentials, databases, runtime uploads or server logs.

For individual PHP commands on this Mac, run `bash -c 'source scripts/environment && cd backend && php artisan test'`. The backend tests use SQLite in memory. The [browser tests](frontend/tests) exercise MySQL concurrency, real sessions, private photo access, live Reverb delivery, member workflows, responsive layouts and automated accessibility checks. Running `npm test` directly in the frontend writes to whichever local API is running. Prefer `./scripts/check` for isolation.

## Implementation

- [Next.js client](frontend/app) uses the App Router, TypeScript, Tailwind CSS, shadcn/ui button styles, Radix, Lucide, Motion, Axios, TanStack Query and Laravel Echo. English copy and sample campus locations are used throughout.
- [Laravel API](backend/README.md) owns membership, listings, private photos, favorites, donation decisions, conversations, activity notifications and Filament moderation. Sanctum authenticates sessions. Reverb pushes change events over private channels. Data is refreshed from MySQL.
- [Demo imagery](docs/artwork.md) is synthetic. The public page loads only the campus illustration. The local seeder copies sample photographs from `demo-media/` into private storage.
- Approval reserves one copy. The requester can cancel a pending request. Either party can release an approved reservation before collection. The donor confirms collection. There is no automatic expiry. A suspension does not by itself cancel a reservation.
- Sales accept USD and KHR. Sorting and price filters use the entered amount without conversion. Replacement photos replace the entire old set.

## Before campus deployment

Norton’s identity contract and provider credentials are still needed. Demo login and demo seeding are disabled outside local and test environments. Connect the approved university flow, match stable IDs and active affiliation, and keep administrator privileges independent. Norton passwords are never collected.

The local installation uses a private filesystem. The [backend configuration](backend/.env.example) supports a private Cloudflare R2 bucket via the S3 driver. Configure and test it before switching storage. Verify campus rooms and hours, reservation policy, moderator assignments, retention, backups and hosting with the university. The local PHP server is for development.

See the [product requirements](Phsar-Norton-PRD.md) and [implementation plan](docs/superpowers/plans/2026-12-19-phsar-norton.md).
