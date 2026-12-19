# Pilot verification

The tests use four fictional accounts. The [RBAC evaluation](rbac-evaluation.md) reports expected and observed access decisions, including stored results for selected writes. This checklist covers the rest of the [v1.7 pilot](../Phsar-Norton-Thesis-and-PRD.md). Run `./scripts/check` from the root with the app stopped.

## Acceptance evidence

| Area | Expected behavior | Observed result and evidence |
| --- | --- | --- |
| P1 · Entry | Public landing and login, verified members only at home | Chrome followed `/` → `/login` → `/home`. A signed-out visit to home returned to login. A photo URL returned 401 after sign-out. [Browser tests](../frontend/tests/market.spec.ts) |
| P1 · Unavailable verification | Production rejects the demo and shows retry | The production-mode Laravel test returned 404 on demo login. A separate browser fixture showed retry with no demo chooser. [Server checks](../backend/tests/Feature/MarketplaceTest.php) and [browser fixtures](../frontend/tests/pilot.spec.ts) |
| P2–P5 · Exchange | Validate price and quantity, protect ownership, preserve edits, close sold listings | Invalid amounts failed validation. The seller could mark an item sold and it left search results. A mobile member published a photo and withdrew the listing. [Marketplace checks](../backend/tests/Feature/MarketplaceTest.php) and [integration checks](../frontend/tests/integration.spec.ts) |
| P4 · Final copy | Only one competing approval succeeds | The two PostgreSQL-backed requests returned 200 and 422. Cancellation restored one copy. A second approval and collection closed the listing. [Concurrency scenario](../frontend/tests/integration.spec.ts) |
| P6 and P19 · Messages | A block prevents new sends in both directions without losing history or reporting | Both sends returned 403. Reporting and previous messages stayed available. After both blocks were lifted, sending succeeded. [Privacy tests](../backend/tests/Feature/PrivacyTest.php) |
| P7, P13 and P17 · Corrections | Require separate powers and independent review | A reporter and an owner were denied decisions. A sold laptop stayed sold after reversal. An appeal without an eligible reviewer stayed open for escalation. [Case tests](../backend/tests/Feature/CasesTest.php) |
| P8–P12 and P16 · Access | Check role combinations, protect built-ins, refresh existing sessions | A grant was previewed and saved through Filament. Expiry removed reviewer access on the next request. One overlapping grant preserved access. The last revocation ended it. [Evaluation](rbac-evaluation.md) and [role tests](../backend/tests/Feature/AccessTest.php) |
| P14–P15 · Settings and oversight | Preserve references, restrict dashboard counts and keep audit history read-only | Renames retained existing posts. A closed room left active choices. Panel entry alone exposed no counts. Separate audit filters worked. [Role tests](../backend/tests/Feature/AccessTest.php) |
| P18 · Reservations | Pause deadlines on closure, count each copy once and require reconfirmation | Two approvals, one collection and two expiry runs left two of three books available. The closed-room workflow retained a copy and the original pickup record. [Handoff tests](../backend/tests/Feature/HandoffTest.php) |
| P18 · Deadline boundary | Competing collection and expiry leave one terminal event | Two independent PHP processes used the same deadline instant against PostgreSQL. The only terminal event was expiry. [Evaluation runner](../scripts/evaluate.mjs) and [fixture](../backend/tests/PilotFixture.php) |
| Membership loss | End private access and remove elevated grants | An existing session lost access. Re-verification permitted ordinary browsing and denied the management page. Suspension disconnected a live WebSocket. [Evaluation](rbac-evaluation.md) |
| Category experiment | Preserve the draft during failures and require manual approval | English, Khmer and mixed samples returned a valid active ID. The browser could accept, dismiss or override a sample. Invalid results left manual selection available. [Privacy tests](../backend/tests/Feature/PrivacyTest.php) and [browser fixtures](../frontend/tests/pilot.spec.ts) |

## Findings and retests

| Reproduced issue | Correction and regression check |
| --- | --- |
| An outdated pickup could be accepted without identifying the proposed room and time. | The API compares the reviewed proposal to the locked request. A missing or superseded proposal fails. The latest proposal succeeds. |
| A reporter could qualify to handle an appeal when removal began in the Listings tab. | Assignment and decisions now exclude reporters for the listing regardless of entry point. The case test exercises both restore and uphold. |
| Paused and collected requests revealed updated private pickup instructions. | Only the donor and a recipient with a current unexpired approval see them. Held and collected copies still count against stock. |
| PostgreSQL sorted free listings by the database ordering of nulls. | Price sorting treats donations as zero. The mixed-catalog browser check verifies both directions. |
| A closed room could silently change to the first active room in an edit form. | The form requires a deliberate replacement. The browser fixture checks the empty selection and the new room’s instructions. |
| Repeating setup recreated a category under its old name after a rename. | Once the demo has been provisioned, the seeder preserves the edited directory. A repeat-seed check verifies the old name remains absent. |

## Limits

The tests establish behavior for the scenarios above. They do not estimate security across every possible combination of grants or prove correctness under arbitrary traffic. Browser fixtures isolate rare UI states. Server feature tests use SQLite in memory, and the integrated tests exercise PostgreSQL. The recovery rehearsal uses local media. Real Norton sign-in, live AI quality, cloud object storage and production infrastructure remain untested.
