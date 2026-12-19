# Phsar Norton | Product requirements and technology stack

**Version 1.0 · 19 December 2026 · First release · Draft for development**

Phsar Norton is a private, peer-to-peer marketplace for Norton University. Students, lecturers and staff can sell used items, contact sellers, offer donations and collect free items on campus. One university account supports all four activities.

**Core architecture** — Next.js and TypeScript power the website. A separate Laravel REST API owns the marketplace rules and stores records in MySQL. Norton University verifies membership. The exact authentication method still needs confirmation.

## 1. Technology stack

| Area | Technology | Responsibility |
| --- | --- | --- |
| Website | Next.js App Router, React, TypeScript | Public information, sign-in and authenticated marketplace features |
| Frontend packages | Tailwind CSS, shadcn/ui, Lucide React, Motion for React | Shared frontend components, icons and optional animation |
| API access | Axios, TanStack Query | Send HTTP requests, cache results and refresh changed records |
| Application server | PHP, Laravel REST API | Validate requests, enforce permissions and manage listings, donations and conversations |
| Identity and sessions | Norton University API, Laravel Sanctum | Verify university membership, then establish a first-party application session |
| Database | MySQL, Laravel Eloquent | Store related records and update donation quantities in transactions |
| Search | MySQL queries and indexes | Search titles and filter by category, sale or donation, condition, price and pickup location |
| Real-time communication | Laravel Reverb, Laravel Echo | Deliver chat messages and activity updates over private WebSocket channels |
| Media | Cloudflare R2 | Store listing photos separately from database records |
| Administration | Filament within Laravel | Review reports, moderate listings and manage accounts |
| Source control | Git and GitHub | Track changes and review contributions |

**Proposed development and hosting setup** — Keep `frontend/` and `backend/` in one GitHub repository. Use Node.js for Next.js and PHP with Composer for Laravel. Laravel Herd on macOS or Docker can support local development. For the first deployment, use a VPS with Nginx, a Next.js process, PHP-FPM, MySQL, Reverb and a Laravel queue worker. Hosting and budget remain open.

## 2. Product requirements

| ID | Requirement | Expected behavior |
| --- | --- | --- |
| P1 | Campus access | Visitors can read the welcome information. Only verified, active Norton members can access listings, photos, profiles and messages. |
| P2 | Listings | Members can create, edit and withdraw their own sale or donation posts. Record title, category, description, condition, photos and campus pickup details. |
| P3 | Buying and selling | A sale requires a positive price and currency. Buyers contact the seller to negotiate and arrange pickup. The seller can mark an item reserved, available or sold. |
| P4 | Donations | A donation is free. Record a positive whole-number quantity, pickup location, collection times and instructions. Members can request an item and contact the donor. |
| P5 | Discovery | Members can search and filter listings, save favorites and see current availability. |
| P6 | Messaging | Each conversation links two members to one listing. Keep message history and notify recipients of new messages and donation decisions. |
| P7 | Moderation | Members can report listings or accounts. Authorized administrators can review reports, remove listings and suspend accounts. |

### Example transactions

- **Sale** — A student lists a used laptop for USD 450. A lecturer messages the student, agrees to meet at Room G_102 and collects the laptop. The student marks it sold.
- **Donation** — A staff member offers three Python books for pickup in the DCS Room. A student requests one copy. When the donor approves, two copies remain available.

### Proposed donation rules

A request starts as **pending**. Donor approval reserves one copy and sends pickup instructions. The donor records collection after handoff. A declined request leaves the quantity unchanged. Cancelling an approved request before collection releases the reserved copy.

Calculate availability as **total copies − reserved copies − collected copies**. Check availability and record approval in one database transaction. Prevent duplicate active requests by the same member for the same listing. If the last copy is reserved, pause new requests. Mark the listing complete once all copies are collected.

## 3. System boundaries and data

**Sign-in** — Laravel verifies identity through Norton's approved integration, matches the member using a stable university identifier and establishes a Sanctum session. Prefer university-hosted sign-in if available. Do not store Norton passwords. Confirm the API contract before building the production login.

**Access and storage** — Laravel checks membership and ownership on each protected operation. Only participants can read a conversation or subscribe to its channel. Save messages in MySQL before broadcasting them. Keep R2 files private and grant temporary access after checking membership. Validate uploaded image types and sizes.

**Core records**

| Group | Proposed MySQL tables |
| --- | --- |
| Membership | `users`, `departments` |
| Listings | `listings`, `listing_images`, `categories`, `pickup_locations`, `favorites` |
| Donation fulfillment | `donation_requests` with requester, listing, status and timestamps |
| Communication | `conversations`, `messages`, `notifications` |
| Moderation | `reports`, `moderation_actions` |

Use one listings table with a `sale` or `donation` type. Store the price and currency for sales only. Store the total quantity for donations. Keep university affiliation separate from administrator privileges.

## 4. First-release acceptance checks

- [ ] An unauthenticated visitor can read the introduction. Opening a private listing or requesting its photos directly fails.
- [ ] A verified student, lecturer or staff member can both post and request items using the same account. Signing in again retains the existing profile.
- [ ] A member cannot edit another member's listing or read another pair's messages.
- [ ] A sale without a price and a donation with zero initial quantity are rejected.
- [ ] A buyer can find a laptop, message its owner and reopen the conversation after signing in again. The sold listing no longer appears as available.
- [ ] With one copy left and two simultaneous approvals, only one succeeds. Cancelling that reservation restores one available copy.
- [ ] A removed listing disappears from active results. A suspended member loses marketplace access.

## 5. Decisions before launch

| Decision | What to confirm |
| --- | --- |
| Norton authentication | University API access, supported sign-in method, test accounts, stable member ID, active status and access for all three member groups |
| Donation handoff | Whether donors approve requests or allow direct collection, who confirms pickup and how long reservations last |
| Campus locations | Which rooms accept drop-offs, their opening hours and who maintains those details |
| Operations | Hosting budget, backup and restore procedures, message retention period and responsible moderators |

**Outside the first release** — Integrated payments, shopping carts, shipping, public marketplace browsing and native mobile apps. Members arrange payment and handoff directly. A dedicated search service and Redis can be reconsidered if usage warrants them.
