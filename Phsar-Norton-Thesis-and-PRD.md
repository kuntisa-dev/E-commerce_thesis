# Phsar Norton

**Norton University**  
Sao Kuntisa, 19 December 2026

## Contents

- [Thesis concept](#thesis-concept)
- [Product requirements and technology stack](#product-requirements-and-technology-stack)
- [Back office and role-based access control](#3-back-office-and-role-based-access-control)
- [First-release acceptance checks](#5-first-release-acceptance-checks)
- [Next development phase for AI](#7-next-development-phase-for-ai)

## Thesis concept

**Design and Evaluation of Role-Based Access Control for the Phsar Norton Campus Marketplace**

### The problem

Phsar Norton is a proposed campus marketplace where students, lecturers and staff can sell used items, donate items and arrange pickup. A lecturer might also review reports for two weeks. How can the system grant that temporary responsibility while keeping private conversations and account controls out of reach?

### Research question

How accurately does Phsar Norton enforce its permission rules when a member holds several roles, a temporary role expires or an action involves another member’s listing?

### Prototype and method

I will build the marketplace in Next.js and a management panel in Laravel Filament, with PostgreSQL storing role assignments. For each action, I will use the role and ownership rules to predict whether the system should allow it. I will then test fictional accounts through the website and the API, checking both the response and any change to stored records.

| Test case | Expected outcome |
| --- | --- |
| Temporary reviewer | A lecturer can review reports for two weeks. Once that role expires, the lecturer retains only marketplace access. |
| Two overlapping roles | Removing one role preserves a shared permission. Removing the last role that grants it ends access. |
| Donation ownership | The donor can approve a book request. A moderator who does not own the listing cannot approve it. |

### Evaluation and limits

Of the actions that should be denied, what percentage succeeded? Of the actions that should be allowed, what percentage failed? I will report both counts and rates by role, aiming for zero errors in the tested cases. I will document and retest each failure.

The first tests will use simulated sign-in. Live Norton ID verification depends on university API access. AI listing suggestions are a possible extension for the next development phase.

---

## Product requirements and technology stack

**Version 1.7 · 19 December 2026 · Product requirements · Draft for review**

Phsar Norton is a private, peer-to-peer marketplace for Norton University. Students, lecturers and staff can sell used items, contact sellers, offer donations and collect free items on campus. One university account supports all four activities.

**Two areas share one account system.** Students, lecturers and staff use the **marketplace** to trade and donate. Authorized operators use a separate **back office** to manage Phsar Norton. Role-based access control (RBAC) determines who can enter the back office and which tasks each operator can perform. A Norton staff account alone grants no administrative access.

**Core architecture** — Next.js and TypeScript power the website. A separate Laravel REST API owns the marketplace rules and stores records in PostgreSQL. Norton University verifies membership. The exact authentication method still needs confirmation.

### Development order

| Stage | Work | External access |
| --- | --- | --- |
| Now | Build the marketplace, donation flow, chat and RBAC back office. Test the landing page → login page → main page flow with fictional member accounts. | Use local test data while waiting for school access. |
| Next | Build the AI feature described in Section 7. Category suggestions are the proposed starting point. | Use sample inputs and simulated responses to test the workflow independently of a live service. |
| When Norton provides the key | Confirm which service the school key covers, review the API instructions and connect that service in a test environment. | Verify the live integration before enabling it for users. |

Norton ID verification and AI are separate integrations. Confirm the scope of the school-issued key before use. The marketplace can launch with AI disabled once real university membership verification works.

## Recommended pilot

In a successful pilot, a buyer finds a used item and arranges a handoff. The seller closes the listing. A donor can give away the last copy exactly once. An operator can resolve a report without receiving unrelated account powers.

The following priorities are proposals for the project team. Section 6 lists the decisions Norton still needs to confirm.

| Priority | Deliverable | How to demonstrate it |
| --- | --- | --- |
| 1 · Identity and access | Norton sign-in, member access and back-office roles | A member cannot open management records. A reviewer can read a report but cannot suspend an account. |
| 2 · Campus exchange | Listings, search, photos, private chat and pickup | A student sells a laptop and a donor hands over a book. Neither closed listing accepts new requests. |
| 3 · Pilot operations | Role review, pickup deadlines, reversible moderation and audit history | A missed pickup releases one copy. A mistaken removal can be reversed and both decisions remain visible to an auditor. |
| After the pilot | Staffed pickup desks, if Norton authorizes them | A coordinator assigned to the DCS Room can confirm only that room’s handoffs. |

## 1. Technology stack

| Area | Technology | Responsibility |
| --- | --- | --- |
| Website | Next.js App Router, React, TypeScript | Public information, sign-in and authenticated marketplace features |
| Frontend packages | Tailwind CSS, shadcn/ui, Lucide React, Motion for React | Shared frontend components, icons and optional animation |
| API access | Axios, TanStack Query | Send HTTP requests, cache results and refresh changed records |
| Application server | PHP, Laravel REST API | Validate requests, enforce permissions and manage listings, donations and conversations |
| Identity and sessions | Norton University API, Laravel Sanctum | Verify university membership, then establish a first-party application session |
| Authorization | Laravel Gates and Policies, PostgreSQL roles and permissions | Check role permissions and access to individual records across the API, admin tools and private channels |
| Database | PostgreSQL, Laravel Eloquent | Store related records and update donation quantities in transactions |
| Search | PostgreSQL queries and indexes | Search titles and filter by category, sale or donation, condition, price and pickup location |
| Real-time communication | Laravel Reverb, Laravel Echo | Deliver chat messages and activity updates over private WebSocket channels |
| Media | Cloudflare R2 | Store listing photos separately from database records |
| Back office | Filament within Laravel at `/admin` | Manage users, roles and permissions, review reports, moderate posts and maintain campus pickup locations |
| Source control | Git and GitHub | Track changes and review contributions |

**Proposed development and hosting setup** — Keep `frontend/` and `backend/` in one GitHub repository. Use Node.js for Next.js and PHP with Composer for Laravel. Laravel Herd on macOS or Docker can support local development. For the first deployment, use a VPS with Nginx, a Next.js process, PHP-FPM, PostgreSQL, Reverb, a Laravel queue worker and a scheduled task for handling reservations and temporary roles as they expire. Hosting and budget remain open.

## 2. Member marketplace

### Entry flow

**Landing page → Login page → Main page (marketplace)**

1. **Landing page** (`/`). Visitors learn who can use Phsar Norton and how selling and donating work. Selecting **Sign in** opens the login page.
2. **Login page** (`/login`). Members sign in with their Norton ID. After Norton verifies membership, Laravel checks the local account status, loads assigned roles for active members and starts a session. The website then opens the main page. If verification fails, the member stays on the login page and can retry.
3. **Main page** (`/home`). Verified members can browse sale and donation listings, search, create a post or message another member.

### Marketplace requirements

| ID | Requirement | Expected behavior |
| --- | --- | --- |
| P1 | Campus access | The landing and login pages are public. Only verified, active Norton members can access listings, photos, profiles and messages. |
| P2 | Listings | Members can create, edit and withdraw their own sale or donation posts. Record title, category, description, condition, photos and campus pickup details. |
| P3 | Buying and selling | A sale requires a positive price and currency. Buyers contact the seller to negotiate and arrange pickup. The seller can mark an item reserved, available or sold. |
| P4 | Donations | A donation is free. Record a positive whole-number quantity, pickup location, collection times and instructions. Members can request an item and contact the donor. |
| P5 | Discovery | Members can search and filter listings, save favorites and see current availability. |
| P6 | Messaging | Each conversation links two members to one listing. Keep message history and notify recipients of new messages and donation decisions. |
| P7 | Moderation | Members can report listings or accounts. Reviewing reports, removing listings and suspending accounts each require a separate permission. |

### Example transactions

- **Sale** — A student lists a used laptop for USD 450. A lecturer messages the student, agrees to meet at Room G_102 and collects the laptop. The student marks it sold.
- **Donation** — A staff member offers three Python books for pickup in the DCS Room. A student requests one copy. When the donor approves, two copies remain available.

### Sale and contact rules for the pilot

- The seller may move a sale from **Available** to **Reserved**, return it to **Available** if the buyer cancels, or mark it **Sold** after handoff. An available item may also be sold directly. Sold and withdrawn listings leave active results and stop accepting new inquiries. Participants retain their existing history.
- Reopening a chat about the same listing with the same seller returns to the existing conversation. Show the current listing status. Keep Norton IDs and private contact details out of marketplace profiles and listing cards.
- Members can block or unblock another account. While blocked, neither party can send the other new private messages. Blocking preserves earlier messages and the ability to report a problem. The back office receives the report and submitted details without general access to private conversations.

### Proposed donation rules

**Pilot assumption.** The donor and recipient meet at a campus location. A room name such as DCS Room or G_102 identifies the meetup location. A staffed drop-off needs a separate agreement with the university.

| Event | Who acts | Effect on availability |
| --- | --- | --- |
| Request one copy | Member other than the donor | Pending. Stock stays available until the donor approves. |
| Approve | Donor | Reserve one copy and send the confirmed location, pickup window and deadline. |
| Decline or cancel a pending request | Donor declines or requester cancels | No stock change. |
| Cancel a reservation or miss the deadline | Requester cancels or the system expires it | Release exactly one copy. Notify both parties. |
| Confirm handoff | Donor | Move one reserved copy to collected. Do not subtract it a second time. |

**Available copies = total copies − reserved copies − collected copies.** Allow only one active request per member per listing. A pending request does not guarantee pickup. When all copies are reserved, pause new requests. If a reservation expires, let the donor select another pending request. After the last collection, close remaining pending requests and notify those members.

**Worked example.** A donor has three books. Two approvals leave one available. One recipient collects, so one is still available. The other reservation expires, leaving two available. Repeating the expiry job must still leave two.

**Closed room.** If a room becomes unavailable, flag affected reservations, pause their deadlines and notify both parties. The donor proposes another location or time. Resume the reservation with the new deadline once the recipient agrees. Either party may cancel the affected handoff. Keep the original pickup record for review.

## 3. Back office and role-based access control

### Entry and scope

The proposed **Management System** runs in a separate Filament area at `/admin`. It shares Norton ID authentication, Laravel policies and PostgreSQL records with the marketplace.

1. Everyone follows the same landing page, login and marketplace flow. After sign-in, only members with `panel.access` see **Management System**.
2. Opening `/admin` requires an active session and `panel.access`. Signed-out visitors go to `/login`. Signed-in members without permission receive an access-denied response and can return to `/home`.
3. Operators see only their authorized modules. Laravel checks both panel access and the specific action permission on each request, including direct links and API calls. Panel access alone displays no restricted records or counts.

### Roles and permissions

**Users → Roles → Permissions**. Administrators create roles, select permissions for each role and assign roles to individual Norton accounts. Each permission authorizes a specific task. The same user may hold several roles.

| Role | Back-office responsibility | Limits |
| --- | --- | --- |
| Member | Uses the marketplace only | Cannot enter the back office |
| Report Reviewer (example custom role) | Reads reports and the relevant reported item | Cannot remove posts, suspend users or assign roles |
| Moderator (example custom role) | Reviews reports, removes violating sale or donation posts and closes reports | Cannot suspend users or manage access |
| Location Manager (example custom role) | Maintains campus pickup locations and schedules | Cannot approve requests or mark a pickup collected |
| Administrator | Manages operators, access rules and all modules below | Cannot grant roles to themselves, edit another member’s price, approve another donor’s request or read unrelated private chats |

**Member** and **Administrator** are the two built-in roles. The other roles illustrate how an administrator can delegate work. Every verified, active member keeps the same marketplace privileges. Staff, lecturer and student are university affiliations. Buying, selling and donating are activities.

### Example permission matrix for the pilot

Each column shows a suggested set of grants. Custom roles can be adjusted after review. The pickup location manager maintains the room directory. That role cannot confirm physical collection.

| Task | Member only | Report Reviewer | Moderator | Location Manager | Administrator |
| --- | --- | --- | --- | --- | --- |
| Enter the back office | No | Yes | Yes | Yes | Yes |
| Inspect reports | No | Yes | Yes | No | Yes |
| Remove a listing and resolve a report | No | No | Yes | No | Yes |
| Restore a removed listing | No | No | No | No | Yes |
| Manage pickup locations | No | No | No | Yes | Yes |
| Suspend or reinstate accounts | No | No | No | No | Yes |
| Manage roles and permissions | No | No | No | No | Yes |
| Read unrelated private conversations | No | No | No | No | No |

### Proposed management modules and permissions

Every back-office action requires `panel.access` and its own permission. For example, `reports.review` lets an operator read a report, while `reports.resolve` lets them close it. The Administrator role includes all back-office permissions. A custom role can receive only the tasks it needs. Only the built-in Administrator role can manage roles, permissions and user assignments.

| Module | Permission keys | Management tasks |
| --- | --- | --- |
| Dashboard | `dashboard.view` | Show counts only for permitted modules. Use `users.view` for membership, `moderation.view` for listing totals and `reports.review` for open reports. |
| Pilot metrics | `metrics.view` | Review aggregate response and pickup rates without access to private message text. Requires dashboard access. |
| Users | `users.view`, `users.suspend`, `users.reinstate` | Find accounts by Norton ID or name, inspect account status and suspend or reinstate another account with a reason. |
| Roles | `roles.manage` | Create, rename or remove custom roles. |
| Permissions | `permissions.manage` | Inspect registered actions and grant or revoke them on custom roles. |
| User assignments | `users.assign_roles` | Assign or revoke roles for other active members and review their effective permissions. |
| Sale and donation listings | `moderation.view`, `listings.remove`, `listings.restore` | Review sale and donation posts. Record a reason for removal. A separately authorized operator can restore a mistaken removal. |
| Reports | `reports.review`, `reports.resolve` | Inspect a submitted report and its subject. Record the decision and close the report. Account suspension and post removal require separate permissions. |
| Categories | `categories.manage` | Create, rename or deactivate categories without breaking existing listings. |
| Pickup locations | `pickup_locations.manage` | Maintain approved rooms, availability and pickup instructions. Deactivated rooms cannot be selected for new posts. |
| Audit history | `audit.view` | Inspect a read-only history of changes by operator, date, action and affected record. |

### From report to resolution

1. **Receive.** Create a case with its subject, reason, submitted details and time. A report alone never removes a listing. Group repeat reports about the same incident without losing individual submissions.
2. **Review.** An operator with `reports.review` can inspect the case. If the operator owns the listing, filed the report or is the reported member, assign a different reviewer. Keep the reporter’s identity out of the notice to the subject.
3. **Decide.** An operator with `reports.resolve` records the outcome and reason. Removal and suspension each require their own permission. Notify the affected member of the decision and how to request review.
4. **Correct mistakes.** The owner can request reconsideration. A different operator with `reports.review`, `reports.resolve` and `listings.restore` can reverse a removal. If nobody else qualifies, leave the case open and escalate to the designated Norton contact. Preserve the original action, correction, reasons and timestamps. A sold, withdrawn or fully collected listing stays closed even if the moderation decision is reversed.

**Separate visibility from availability.** Removing a post hides it from discovery and blocks new inquiries and approvals. Notify affected parties and pause open handoffs for review. On restoration, check the listing’s current status and ask both parties to reconfirm any paused pickup. If removal is upheld, cancel outstanding requests and notify affected members. Preserve completed transactions.

### Management requirements

| ID | Requirement | Expected behavior |
| --- | --- | --- |
| P8 | Role-based access control | Check permissions from assigned roles and the relevant record relationship on every protected action. Deny access if either check fails. |
| P9 | Role management | Create, rename and remove custom roles. Protect the built-in Member and Administrator roles. |
| P10 | Permission management | List registered permissions by feature and grant or revoke them on custom roles. |
| P11 | User role assignment | Assign and revoke roles, display effective permissions and retain the history of changes. |
| P12 | Management entry | Require panel access and the relevant permission for every module, record and action. |
| P13 | Moderation | Allow reviewers to inspect reports separately from removing posts, resolving reports or suspending accounts. |
| P14 | Marketplace settings | Maintain categories and campus pickup locations while preserving references on existing listings. |
| P15 | Oversight | Restrict dashboard counts and audit history to authorized operators. |
| P16 | Access review | Preview who gains or loses access before saving a role change. Temporary duties can expire automatically. |
| P17 | Corrections | Allow independent review of removals and restore visibility only when the listing remains eligible. |
| P18 | Pickup exceptions | Release missed reservations once and flag handoffs affected by room closures. |
| P19 | Member safety | Let members block unwanted messages while preserving reporting and conversation history. |

### Managing access in Filament

1. **Roles.** Create a custom role with a unique name and description. New roles start with no permissions. Administrators can rename a custom role or delete it after removing its assignments.
2. **Permissions.** View the catalog by feature, inspect which roles grant each permission and edit its display label or description. Grant or revoke individual permissions on a custom role. Developers register each new action key with its Laravel authorization check and tests.
3. **User assignments.** Assign or revoke one or more roles for a selected member. Show the resulting permissions and the role or roles providing each one. Record the reason for each change.

**Before saving a change**, show the affected accounts and compare effective permissions before and after. Identify grants that still come from another role. Record who made the change and allow an end date for temporary work. Reject changes to the operator’s own role assignments.

**Temporary assignment.** A lecturer covers the report queue for two weeks. Assign Report Reviewer with an end date. When the assignment ends, the lecturer keeps normal marketplace access. If a second role still allows entry to the panel, show that role by name. At each term change, review active operator grants and accounts whose Norton membership has ended.

A member receives the combined permissions of all active assignments. Suspension overrides every role and blocks all private access.

### Member permissions and ownership

These permissions belong to the built-in Member role. They apply on the marketplace, including when an operator uses a personal listing or chat.

| Permission keys | Scope |
| --- | --- |
| `listings.view`, `favorites.manage`, `profiles.view` | Browse and search listings, see member profiles and manage personal favorites |
| `listings.create`, `listings.update`, `listings.withdraw` | Post items for sale or donation. Only the owner can edit, change status or withdraw a post. |
| `donations.request`, `requests.cancel` | Request another member’s item and cancel one’s own request before pickup |
| `requests.decide`, `requests.collect` | During the pilot, only the donor can approve or decline requests and record collection. |
| `messages.read`, `messages.send`, `reports.create`, `blocks.manage` | Chat with a listing owner, access only conversations one participates in, submit reports and manage personal blocks |

## 4. System boundaries and data

**Sign-in** — Laravel verifies identity through Norton's approved integration, matches the member using a stable university identifier and establishes a Sanctum session. Prefer university-hosted sign-in if available. Do not store Norton passwords. Confirm the API contract before building the production login. Use fictional member identities for development and automated tests only. If live verification is unavailable, production sign-in must stop and offer a retry.

### Authorization and role management

- **Enforce permissions in Laravel.** Check the session, active membership and account status first. Laravel Gates check permission keys. Policies enforce ownership or participation on individual records. Apply these checks to direct API calls, Filament actions and private channel subscriptions. Check panel entry with Filament’s `canAccessPanel` method. Define resource policies and explicitly authorize custom actions. Deny access when a required permission is missing.
- **Protect administrative access.** Provision the first administrator during deployment. Protect both built-in roles and their permission sets. Reserve `roles.manage`, `permissions.manage` and `users.assign_roles` for Administrator. Reject self-assignment and changes through login or profile updates. Prevent operators from removing or suspending the last active administrator. If that person loses Norton eligibility, revoke access and use the university-approved recovery process.
- **Apply changes promptly.** Refresh effective permissions on the next request, including existing sessions. Check assignment end times during authorization even if the scheduled task is delayed. Revoking Administrator leaves Member access intact. Suspension ends active sessions and disconnects private channels. Signing in again cannot clear a suspension.
- **Keep an audit history.** Record role edits, permission changes, grants, revocations, suspensions, reinstatements, report decisions, listing removals, restorations and changes to categories or pickup locations. Include actor, target, previous and new values, reason and timestamp. Exclude private chat content.

**After graduation or departure.** When Norton confirms that a member is no longer eligible, close sessions, disable operator grants, hide active posts and pause affected reservations. Notify the other parties without disclosing why access ended. Re-verification restores ordinary member eligibility. Elevated roles require a fresh grant. Confirm how Norton communicates membership changes before launch.

### Reliability and privacy

- **Stock changes.** Lock the parent donation row in a PostgreSQL transaction before approving, collecting, cancelling or expiring a request. Recheck the request state and available quantity under that lock. A paused reservation still holds a copy. Do not allow edits that reduce the total below the reserved plus collected count.
- **Retries and deadlines.** Repeating an action with the same request identifier must not duplicate a reservation, collection or notification. Store deadlines in UTC and show them in Cambodia time. Skip paused reservations during expiry. If an approved reservation reaches its deadline before collection, release it once.
- **Notifications.** Store the status change and notification together. Deliver live updates after the transaction commits. If live chat disconnects, reload missed messages and notifications from storage on reconnect.
- **Member data.** Limit profile fields to the information needed for a campus exchange. Exclude phone numbers, full Norton IDs, private chats and sign-in secrets from dashboards and audit logs. Restrict account lookup by Norton ID to authorized operators.
- **Recovery.** Before inviting pilot members, restore a backup into an isolated environment and verify the sample roles, listing photos and open reservations. Record who handles failed jobs and renewal of expired access.

**Storage** — Save messages in PostgreSQL before broadcasting them. Keep R2 files private and grant temporary access after checking membership and access to the listing. Validate uploaded image types and sizes.

**Core records**

| Group | Proposed PostgreSQL tables |
| --- | --- |
| Membership | `users`, `departments` |
| Role definitions | `roles` with a unique name, description and built-in flag |
| Permission catalog | `permissions` with a unique action key, feature, label and description |
| User assignments | `user_roles` with unique (`user_id`, `role_id`), grantor, start and optional end time |
| Role grants | `role_permissions` with a unique pair of `role_id` and `permission_id` |
| Role and permission history | `role_change_logs` |
| Listings | `listings` with separate availability and moderation status, `listing_images`, `categories`, `pickup_locations`, `favorites` |
| Donation fulfillment | `donation_requests` with requester, listing, status, agreed location, pickup deadline and pause reason. Enforce one pending, reserved or paused request per member and listing with a partial unique index. |
| Donation history | `donation_request_events` with previous state, new state, reason and timestamp |
| Communication | `conversations`, `messages`, `notifications`, `user_blocks` |
| Moderation | `reports`, `moderation_actions`, `review_requests` linked to the original decision |
| Category and pickup location history | `settings_change_logs` |

Use one listings table with a `sale` or `donation` type. Store the price and currency for sales only. Store the total quantity for donations. Keep affiliation and account status on the user record. Use foreign keys on both assignment tables. Reject duplicate assignments and unknown permission keys. Record conversation timestamps for response metrics. Keep location changes and reservation deadlines in the donation history.

## 5. First-release acceptance checks

Use test accounts and sample data. Run the entry, exchange and back-office checks before a campus pilot. Record the expected result, actual result and evidence for each test. The checks below describe intended behavior and have not been run against an application.

- [ ] Production login rejects test accounts. If university verification fails, no marketplace session is created.
- [ ] A signed-out visitor opens `/`, selects **Sign in** and reaches `/login`. Successful Norton ID verification opens the marketplace at `/home`.
- [ ] Failed verification keeps the visitor on `/login` with a retry option. No private content appears.
- [ ] A signed-out visitor opening `/home` is redirected to `/login`. Direct requests for private listings and photos are denied.
- [ ] A verified student, lecturer or staff member can both post and request items using the same account. Signing in again retains the existing profile.
- [ ] A member cannot edit another member's listing or read another pair's messages.
- [ ] A sale without a price and a donation with zero initial quantity are rejected.
- [ ] A buyer can find a laptop, message its owner and reopen the conversation after signing in again. The sold listing no longer appears as available.
- [ ] With one copy left and two simultaneous approvals, only one succeeds. Cancelling that reservation restores one available copy.
- [ ] A removed listing disappears from active results. A suspended member loses marketplace access.

### Pilot scenarios to demonstrate

| Situation | Expected result |
| --- | --- |
| A donor reserves two of three books. One is collected. The expiry task runs twice on the other reservation. | Two books remain available. Exactly one copy is recorded as collected. |
| The donor confirms pickup as the deadline passes | Only one final state is saved. A collected copy cannot return to stock. |
| DCS Room closes during an active reservation | Both parties get a notice. The copy stays reserved until the handoff is rescheduled or cancelled. |
| A member blocks a contact | Both directions of new messaging stop. Existing history and reporting remain available. |
| A report concerns the assigned moderator’s own post | The moderator cannot decide the case. A second reviewer handles it. |
| A sold laptop is wrongly removed and then restored | It remains sold. Both decisions appear in the audit history. |
| A temporary reviewer’s assignment expires while they are signed in | The next management request fails unless another role grants access. Marketplace access continues for an active member. |
| A former operator tries to sign in after losing Norton eligibility | No private access is restored. Later membership verification does not restore operator roles. |

### Back-office acceptance checks

- [ ] A signed-out visitor opening `/admin` reaches login. A member without panel access cannot open a management URL or retrieve its data through the API.
- [ ] With only `panel.access`, a member sees no restricted data. A module permission alone cannot bypass the panel access check.
- [ ] A Moderator with `panel.access`, `reports.review`, `listings.remove` and `reports.resolve` can remove a reported donation and close the report. Suspending the donor, changing a role or approving a donation request is denied.
- [ ] A location manager can deactivate a pickup room. The room disappears from new listing choices, while existing pickup records retain the location.
- [ ] Authorized auditors can filter recorded changes but cannot alter the history. A user without `audit.view` cannot read the log.

### RBAC acceptance checks

- [ ] Create Report Reviewer and confirm it starts empty. Grant `panel.access` and `reports.review` and assign it to a Member. Verify that the member can review reports, but cannot remove listings or suspend accounts.
- [ ] Assign the same role to a second member. Revoke `reports.review` from the role. Both lose report access on their next request unless another role still grants it.
- [ ] Grant the same permission through two custom roles. Removing one role preserves the grant. Removing the second ends it.
- [ ] Reject duplicate assignments, unregistered action keys, deletion of an assigned role and attempts to add access-management permissions to a custom role. Confirm that successful changes appear in the audit history.
- [ ] Test all three university affiliations with only the Member role. Each can use sale and donation features. None can enter Filament or perform a moderation action by calling the API directly.
- [ ] Only the donor can approve a request. A requester or unrelated administrator cannot approve it. A denied attempt leaves the quantity unchanged.
- [ ] An administrator can remove a reported listing and the reason appears in the log. The same administrator cannot edit another member’s price or join a private conversation as an outsider.
- [ ] A profile update cannot grant Administrator. An authorized grant and revocation each produce an audit entry. After revocation, a member without other administrative grants loses panel access while ordinary browsing still works.
- [ ] Suspending a signed-in member stops private updates and blocks access even after a new login. The last active administrator cannot be removed or suspended.

## 6. Pilot review and decisions before launch

### What the team should measure

Use the pilot to set a baseline before choosing targets. Show counts alongside percentages. If a denominator is zero, display “No data”. Require `dashboard.view` and `metrics.view` for aggregate rates. Require `reports.review` for report workload counts.

| Question | Measure | What to investigate |
| --- | --- | --- |
| Are donors completing handoffs? | Collected reservations divided by all approved reservations that ended in collection, expiry or cancellation during the week | Missed pickups by room and closed-room incidents |
| Are sellers responding? | Share of new buyer conversations receiving a seller reply within 24 hours. Count only conversations at least 24 hours old. | Stale listings and missed message notifications, using timestamps only |
| Where do operators need help? | Number of unresolved reports and age of the oldest open case | Unassigned cases, conflicts and pending appeals |

### Decisions for the team

| Decision | What to confirm |
| --- | --- |
| Norton authentication | Confirm the university’s sign-in method, test accounts, stable member ID, active status and access for all three member groups. Norton will provide an API key later. Confirm its service and permissions when issued. |
| Role governance | Name the first administrator, independent appeal reviewer and recovery contact. Decide when to review role grants. |
| Donation handoff | Confirm donor approval, the allowed pickup window, how long a rescheduling pause can last and who handles unclaimed items. |
| Campus locations | Confirm campus meetup locations, hours and who maintains them. Decide separately whether any room accepts staffed drop-offs. |
| Operations | Hosting budget, backup and restore procedures, message retention period and responsible moderators |

### Later option · Staffed donation pickup

If Norton approves a staffed room, add an optional **Pickup Coordinator** role. A coordinator receives `panel.access` and `pickups.confirm`. The system must also check the coordinator’s room assignment for every lookup and confirmation. Record the desk’s receipt of the item before promising collection. The donor still selects the recipient. A coordinator sees only the confirmed pickups for that room and may mark one handoff complete after checking the recipient’s confirmation.

For example, a DCS Room coordinator cannot confirm a pickup at G_102, choose recipients or read private chats. Test that a repeated confirmation leaves the collected count unchanged. This option needs a room assignment record, a campus handoff procedure and separate approval before launch.

**Outside the first release** — Live AI features, integrated payments, shopping carts, shipping, public marketplace browsing and native mobile apps. Members arrange payment and handoff directly. A dedicated search service and Redis can be reconsidered if usage warrants them.

## 7. Next development phase for AI

**Decision.** Build the AI workflow next, after the core marketplace. Live service integration comes later. The first AI feature, model, provider, budget and release date remain open.

**Without a key.** Use a test service in Laravel that returns sample suggestions, an invalid result or a timeout. Test accepting, changing and dismissing a suggestion. These tests verify the workflow only. Evaluate actual model accuracy once the live service is available.

### What to prepare in the first release

Give categories stable IDs and keep item titles, descriptions, condition, price and donation quantity in separate fields. Keep ordinary search, manual listing creation and moderation usable on their own. The existing Next.js, Laravel and PostgreSQL stack stays in place.

### Recommended first experiment · Listing assistant

A member types “Python textbook, third edition, pencil notes” and chooses **Suggest category**. Laravel sends only the reviewed item text and allowed category choices. The assistant suggests **Books**. The member can accept the suggestion, pick another category or ignore it. Only the member can publish the listing.

Start with category suggestions because the team can compare the result with the category the member chooses. Test short Khmer, English and mixed-language examples. If the suggestion is unavailable or invalid, keep the draft intact and leave manual selection available.

| Later idea | Example | Limit |
| --- | --- | --- |
| Listing descriptions | Turn the seller’s notes into a short draft in Khmer or English. | Require review. Never invent a price, condition, warranty or specification. |
| Natural-language search | “Find a laptop under $500” becomes a category and price filter. | Laravel verifies filters and returns only visible, available listings the member can access. |
| Back-office review assistance | Flag possible duplicate posts for a moderator to compare. | A human reviews the evidence. AI cannot remove listings, suspend accounts or change roles. |

### Integration and access controls

- **Architecture.** When the experiment begins, add a Laravel service behind a feature switch. Next.js requests suggestions through Laravel. Keep provider credentials on the server. Validate suggested category IDs against active categories and discard unexpected output.
- **RBAC.** Proposed future permissions are `ai.listings.suggest` for members editing their own drafts, `ai.settings.manage` for administrators controlling availability and spending, and `ai.usage.view` for aggregate usage reports. Back-office actions also require `panel.access`. No AI permission grants publication, donation approval, access to private conversations or moderation powers.
- **Privacy.** Show members which text will be processed before sending it. Exclude Norton IDs, contact details, photos, chat messages, account records and pickup instructions from the first experiment. If personal details cannot be removed confidently, skip the request. Review provider retention and training terms before using real campus data.
- **Service limits.** Set per-member request limits, a timeout and a spending cap. Track counts, cost, errors and response time without logging raw drafts. If the service fails or reaches its cap, keep the manual workflow available.

### Checks before expanding the experiment

- [ ] A local test can complete the suggestion workflow without any external requests. Simulated responses cannot be enabled in production.
- [ ] With AI disabled, members can still create, search, message, donate and collect items. No model calls occur.
- [ ] A member cannot request suggestions for another person’s draft. An operator without the settings permission cannot enable the service.
- [ ] An invalid category, timeout or rejected suggestion leaves the draft unchanged. A suggestion never publishes a listing.
- [ ] Compare category accuracy on reviewed sample listings in each language group. During the AI trial, compare completion time and correction rates with manual category selection. Track cost per accepted suggestion separately. Agree on targets before wider rollout.

## 8. Engineering references

- OWASP guidance on [sensitive information disclosure](https://genai.owasp.org/llmrisk/llm022025-sensitive-information-disclosure/) and [excessive agency](https://genai.owasp.org/llmrisk/llm062025-excessive-agency/) informs the proposed AI data limits and human review requirements.
- [PostgreSQL row locks](https://www.postgresql.org/docs/current/explicit-locking.html) and [partial unique indexes](https://www.postgresql.org/docs/current/indexes-partial.html) support the donation stock and active request rules.
- [Laravel queues](https://laravel.com/docs/queues) covers dispatching work after a transaction commits.
- [OWASP logging guidance](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html) informs the administrative audit history.
- [Filament panel access](https://filamentphp.com/docs/5.x/users/overview) and [Filament authorization](https://filamentphp.com/docs/5.x/advanced/security) cover panel entry, resources and custom actions.
- [NIST role-based access control](https://csrc.nist.gov/projects/role-based-access-control/faqs) explains how users receive permissions through roles.
- [Laravel authorization](https://laravel.com/docs/authorization) explains Gates and Policies.
- [Laravel broadcasting](https://laravel.com/docs/broadcasting) covers authorization for private channels.
- [OWASP authorization guidance](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html) covers permission checks and access control tests.
