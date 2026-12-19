# Phsar Norton Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal** — Build the first-release campus marketplace on one machine using demo accounts and the proposed donation workflow.

**Architecture** — A Next.js browser client talks to a separate, session-authenticated Laravel service. MySQL owns durable data, private local storage stands in for R2, and Reverb alerts members to changes after commit.

**Tech stack** — Use the stack in the PRD including Sanctum, Filament, React Query and Echo.

**Spec** — [Product requirements](../../../Phsar-Norton-PRD.md)

## Global Constraints

- Only verified, active Norton members can access listings, photos, profiles and messages.
- No real Norton passwords, external login simulation, payments, shipping or public catalog. Demo login only in local/testing and for explicitly seeded identities.
- One university account supports all four activities. Admin status is independent of affiliation.
- Calculate availability as total copies − reserved copies − collected copies. Limit one active request per member and listing.
- Use http://127.0.0.1 on ports 3000 for web, 8000 for API and 8080 for Reverb. Sanctum SPA cookies and XSRF. JSON errors with message and optional field errors.

## Review Focus

1. A logged-out browser cannot reuse a photo URL or see prior account data.
2. Concurrent approvals of the last copy yield one success. Editing never reduces stock below allocations.
3. A forged conversation ID cannot expose another person's history.
4. A suspended account cannot use a pre-existing session or private feed.
5. Mobile users can finish a listing, including a photograph, and recover from validation errors.

## API contract

Prefix /api. Objects and arrays returned directly. GET /session returns {user:User|null,demo:boolean}. POST /demo-login {role:student|lecturer|staff|admin} returns User. POST /logout. User {id,name,role,department,is_admin}. GET /options returns {categories:string[],locations:string[]}.
GET /listings supports q, category, type, condition, location, min_price, max_price, scope=mine|saved, sort=newest|price_asc|price_desc. Return Listing[]. GET /listings/{id} returns Listing. POST /listings multipart and POST with _method=PATCH /listings/{id} accept title,description,category,condition,location,type,price,currency,quantity,collection_times,instructions,photos[]. PATCH /listings/{id}/status {status:available|reserved|sold}, DELETE /listings/{id} withdraw. POST and DELETE /listings/{id}/favorite. Listing includes all form fields plus id, owner:User, created_at, status, available_quantity, saved:boolean, photos:string[] (absolute or root relative URLs). Conditions Like new, Good, Fair, New. Currency USD or KHR. Newest first by default. Hide sold, withdrawn, removed, completed from public member feed.
POST /listings/{id}/requests, GET /requests returns own and incoming requests [{id,listing:Listing,requester:User,status,created_at}]. PATCH /requests/{id} {action:approve|decline|cancel|collect}. Only donor and approved/collected requester can see donation instructions.
POST /listings/{id}/conversations {body} returns Conversation. GET /conversations returns Conversation[] with {id,listing_id,title,other:User,last_message:string,updated_at}. GET /conversations/{id}/messages returns [{id,sender_id,body,created_at}], POST same {body}. GET /notifications returns [{id,body,read_at,created_at,conversation_id,listing_id}], POST /notifications/read. POST /reports {target_type:listing|user,target_id,reason}. Private channel members.{id}, event .activity for invalidation, no private content in payload. Authorize participant conversation channel.

---

### Task 1: Marketplace service

Files in backend/ only. Laravel routes/api.php, app/Models, app/Http, app/Filament, app/Events, database/{migrations,seeders}, tests/Feature. Produces the full API above and /admin.

- [x] Write feature tests for P1–P7 against the API above. Include assertUnauthorized() for direct photo, assertForbidden() for another member's edit and conversation, assertUnprocessable() for zero prices and quantities. Check login persistence, suspended access, favorites, reports, notifications and donation transitions including final-copy refusal and cancellation.
- [x] Run php artisan test to see missing behavior, then implement the contract, database constraints, row locking, private storage (R2 configurable), after-commit events and authorized Filament moderation with audit history.
- [x] Seed local demos with the PRD laptop at USD 450 from a lecturer, 3 Python books from staff, other goods and sample pickup rooms. Include at least one listing per member. Read optional photos from ../demo-media/{laptop,books,headphones,backpack,camera,calculator,bottle,keyboard,bike,lamp,chair,shoes}.webp at seed time, copy to protected disk. Ensure missing photos do not break tests. No personal data.
- [x] Verify php artisan test passes on isolated test DB, review diff and commit backend.

### Task 2: Web application and assets

Files in frontend/app, frontend/components, frontend/lib, frontend/tests, demo-media. Consumes the API above.

- [x] Specify visitor, demo, search, save, message, post and donate behavior in browser tests. Run against a blank scaffold to see missing UI.
- [x] Implement the introduction, account chooser, marketplace, details, form, requests, saved items, messages, reports and alerts. Use accessible dialogs, visible focus, mobile layout, responsive artwork and reduced motion support.
- [x] Run npm run build, lint, browser tests and viewport checks. Commit the client and synthetic demonstration photos.

### Task 3: Integration and local startup

Files in scripts/ and README.md. Consumes both apps and local PHP, MySQL and Node.

- [x] Verify dependencies and isolate MySQL data. Provide reproducible install, launch, test and stop instructions.
- [x] Run live checks for session and media access, competing approvals, realtime activity and admin permissions. Confirm the local demo opens, review all changes and commit documentation and scripts.
