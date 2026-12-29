# Phsar Norton

A private campus marketplace for Norton University. The local v1.7 pilot includes a Next.js marketplace, Laravel API, Filament management system and PostgreSQL database. All four demo identities are fictional.

[Open the local app](http://127.0.0.1:3000) · [Thesis and requirements](Phsar-Norton-Thesis-and-PRD.md) · [RBAC results by role](docs/rbac-evaluation.md) · [Pilot checks](docs/pilot-checks.md) · [Service guide](backend/README.md) · [Capacity checks](docs/backend-capacity.md)

## Try the demo

Start the built app from the repository root with `./scripts/serve start`. Open **http://127.0.0.1:3000** and select **Sign in**. Choose an account at `/login` to open `/home`. Use a private window or a separate browser profile for a second member. Tabs in the same profile share one account. Select your initials to sign out.

| Demo account | What to try |
| --- | --- |
| Student · Dara Sok | Search for the $450 laptop. Save it, message its owner, then request a free Python book. |
| Lecturer · Sopheak Lim | Answer in Messages and update the laptop’s availability in My listings. |
| Staff · Malis Chan | Open Requests and approve a Python book pickup. Confirm collection or release the copy. |
| Administrator · Rina Kim | Open the account menu and choose **Management System**. Inspect reports, grant access, manage pickup locations and review audit history. |

Anyone with access to this local server can choose any demo identity. Keep the servers on loopback and use synthetic data. Use the numeric ID shown in Users for console operations. An account’s student, lecturer or staff affiliation never grants management access.

### Find items for your classes

Choose [For You](http://127.0.0.1:3000/home?sort=for_you) to see available items from other members. Items for your study area appear first. Within each group, your course year comes first, then items for any year, then other years. Newer listings break ties. **All items** clears the filters and brings back your own and reserved items. Everyone uses the same marketplace.

On **Browse**, choose **Study areas → IT & Software** to find laptops and programming books from any member. Then choose **Item types → Books** to [show only computing books](http://127.0.0.1:3000/home?category=Books&study_area=IT+%26+Software). Use **More** for additional fields or **Clear all** to remove filters.

When posting or editing, **Study areas** suggests up to three areas from your title and description. A laptop can appear under IT & Software and Architecture. An Arduino kit can appear under IT & Software and Electrical. If a book has no keyword match, the app uses your study area when available. Other unmatched items appear under General.

Select **Edit areas** to change the suggestions. Your choices stay in place through edits until you select **Use automatic**. Set **Course year** if the item is for a specific year of study. Leave it on **Any year** for general supplies.

Search for a name such as **Dara Sok** or a major such as **Architecture**. Select **Item types → Bags**, then open **Filters** and select **Year 3**. The green backpack shows the poster’s name, year of study and major. The **Newest first** menu also sorts by category, poster name, study year or major.

Select **All** to browse every category. Switch between **Grid view** and **List view** to change how products appear. Your browser remembers the layout. Open a card and tap its photo to enlarge it, then choose **Zoom in** for a closer look. The heart saves an item without opening it.

Select **All majors** beside search to look up a program by name, shortcut or Khmer keyword. The picker shows majors with listings first. Bookmark the page to reuse a major, study year, category and sort order after signing in. See the [major search guide and sources](docs/major-search.md).

The poster details come from fictional membership records. Students with no supplied academic details appear as **Student**. Lecturers and staff show their role and department. Norton still needs to confirm which fields the ID service provides and permits members to see.

### Messages

Start a conversation from a listing. In **Messages**, search by member name or listing title. Open the listing from the chat header to check the price or pickup details.

The lightning button inserts a quick reply you can edit before sending. **Enter** sends and **Shift+Enter** adds a line. Drafts stay in memory while you switch conversations and clear when you leave Messages or reload.

Tap the **paperclip** to review one photo or plain-text file, then tap **Send**. The attachment sends separately and leaves an existing chat draft in place. Use a simple filename with one extension. JPEG, PNG and WebP photos can be up to 5 MB and 16 megapixels. The server saves a fresh WebP copy up to 2,048 pixels on the longer side and discards the original metadata. UTF-8 text files (.txt) can be up to 256 KB. Archives and other formats are blocked. Only conversation participants can view and download attachments. Use sample files in the shared demo.

For a **voice message**, tap the microphone and allow recording. Tap **Stop** or wait up to one minute. Press **Play** to listen, use the waveform to seek, or tap the trash icon to discard the clip. Only **Send** uploads the recording. If the upload fails, you can retry from the preview. Closing the composer or switching conversations discards unsent audio.

Recording uses the browser microphone on the local loopback site or HTTPS. Only the two participants can play a sent clip. Open a chat and tap **Play** to download the recording. Use sample audio in the local demo because anyone with access to the demo can sign in as either participant.

### Manage access

Sign in as **Administrator**, then open **Management System → [Manage Access](http://127.0.0.1:8000/admin/manage-access)**. The header includes language, text size and help controls. English and Khmer cover this module and navigation. Operator-entered names and descriptions stay in their original language.

1. In **People**, search for Sopheak Lim by name or exact Norton ID. Select **Manage Roles**, check **Report Reviewer**, choose an optional end time in Cambodia and give a reason.
2. Select **Review Changes**. Check the account, role, expiration and effective permissions, then select **Save Changes**. As the lecturer, refresh the marketplace and open Management System to review reports. Account controls and role administration remain restricted.
3. Grant **Moderator** as well. Preview removing **Report Reviewer**. The shared permissions remain available through Moderator. Remove both roles to end back-office access. Marketplace access remains.
4. In **Roles & Permissions**, choose a custom role and change a switch. The amber highlight and count show pending changes. Review the grants, revocations and people affected before saving. **View Members** opens People with that role selected.
5. **New Role** creates an empty role. Selected permissions remain a draft until you confirm a separate review. The role actions menu also supports editing, duplicating, deleting an unassigned role and editing **Permission details**. Use **Audit Log** to review changes and reasons.

Built-in roles are protected. Only permissions available to custom roles can be copied. Duplicating a role never copies assignments. To remove an expired assignment before deleting its role, use **View Members** and the expired assignments filter. **Users** still handles suspension and reinstatement. Its **Manage Roles** link opens the same assignment drawer.

### Demonstrate pickup and correction

- Approval reserves one copy. The default deadline is 72 hours after approval and the donor can adjust it. The app stores UTC and shows Cambodia time. Either party can release a reservation. Only the donor records collection. The scheduler releases overdue copies every minute.
- Approve a book, then deactivate **DCS Room** under **Settings**. The reservation pauses and still holds its copy. In Requests, the donor proposes another pickup. The recipient reviews and accepts it. A superseded proposal cannot be accepted.
- To demonstrate a reversible removal, grant **Moderator** to the lecturer. Have the student report the staff member’s books. As lecturer, review the report, remove the listing with a reason and resolve the report. The owner requests review from **My listings**. As Administrator, review the appeal in **Reports → Appeals**. Reversing a removal retains the prior sale or donation status. Paused handoffs need a new proposal and acceptance.
- If no independent reviewer qualifies, the case remains open and flagged for escalation. No external message is sent. A university escalation contact still needs to be designated.
- Block a member in Messages to stop new messages in both directions. Existing history and reporting stay available. Only participants can read that conversation.

## Install and operate locally

The scripts target macOS with Bash, PostgreSQL 17 client and server tools, PHP 8.4 with intl, GD, PDO PostgreSQL and SQLite, Composer 2, Node.js 22 or newer, npm, OpenSSL and curl. Browser checks use Google Chrome. To use Playwright’s Chromium, run `npx playwright install chromium` from `frontend/` and set `PW_CHANNEL=chromium` when running the checks.

1. Put PostgreSQL tools on PATH or set `PG_BIN` to their bin directory. The default is `/opt/homebrew/opt/postgresql@17/bin`.
2. Check `php -m`. For the original Homebrew PHP 8.4.15 installation, `./scripts/build-intl` compiles its missing intl extension into `.local/`. The scripts load that extension only in the project processes.
3. Run `./scripts/setup` once to install locked dependencies, initialize the private database, create local configuration, seed the fictional accounts and build Next.js and the Filament theme. This Mac is already configured.
4. Run `./scripts/serve start`. Use the exact host `127.0.0.1` on port 3000 so the website and API share cookies. Laravel listens on 8000 and Reverb on 8080.

| Command from project root | Purpose |
| --- | --- |
| `./scripts/serve` | Run the Next.js development server, Laravel, Reverb, queue worker and scheduler. |
| `./scripts/serve start` | Run the same services using the production frontend build. The backend stays in local demo mode. |
| `./scripts/serve stop` | Stop the app processes. Ctrl+C in the original terminal also works. |
| `./scripts/postgres-local stop` | Stop this project’s database after stopping the app. Records persist. |
| `./scripts/check` | With the app stopped, check PHP formatting, Laravel tests, lint and build, then run the role evaluation and browser suite with separate disposable databases and media directories. |
| `./scripts/test-instance evaluation` | Repeat just the role evaluation and restore rehearsal using the existing build. Writes `.local/evaluation.md`. |
| `./scripts/load-check` | Exercise a disposable marketplace with 1,000 synthetic students and up to 100 simultaneous student sessions. Requires the local PostgreSQL server and free loopback port 18763. |
| `./scripts/load-check --baseline` | Measure the unpaginated catalog at commit `3a478d9` with three serial reads. |
| `./scripts/restore-check` | Rehearse a restore of the local demo during a quiet period. Compares role records, requests, event history and private photo bytes, then discards the temporary copy. |

The database uses a Unix socket under `.local/pg` and has TCP listening disabled. Only the local OS account can reach the directory. This trust configuration is for an isolated demo. Logs live under `.local/` and `backend/storage/logs/`. Run a single Laravel command using `bash -c 'source scripts/environment && cd backend && php artisan test'`.

**Upgrading from v1** uses a separate PostgreSQL cluster with a fresh fictional catalog. Previous MySQL records stay in `.local/mysql-data` and are not imported. On this Mac the previous configuration is preserved at `.local/mysql-v1.env`. On another v1 checkout, stop the old services and save a private copy of `backend/.env`. Keep existing keys and change the database block to match `scripts/configure-local`, using the absolute project path to `.local/pg` for `DB_HOST`. Run setup against the new cluster. Never point migrations at the old demo.

## What remains before a campus pilot

Norton still needs to confirm its sign-in contract, stable identifiers, eligibility changes, operator assignments and recovery contact. Demo sign-in fails closed outside local and testing environments. No university passwords are collected. Private photos use local storage. An approved private R2 bucket needs separate configuration and testing.

**Suggest category** uses deterministic local examples for English, Khmer and mixed-language text. It has no model provider or API key. Acceptance, correction, dismissal and failure handling can be tested independently of live AI accuracy. See the [service switches](backend/README.md#category-experiment).

The 72-hour default, member-to-member pickup, escalation process, retention, backup schedule and operational ownership still need campus approval. Members arrange payments themselves. Staffed desks, shipping and live external integrations are outside this pilot. See the [implementation plan](docs/superpowers/plans/2026-12-19-pilot.md) and [demo artwork notes](docs/artwork.md).
