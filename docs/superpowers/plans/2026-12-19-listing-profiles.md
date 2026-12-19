# Listing category and poster details

**Goal** — Make the private marketplace easier to browse by category, poster, year of study and major on desktop and phones.

**Approach** — Extend the existing Laravel listing query, student profile data and Next.js cards. Treat the academic year as a positive year of study. Keep it and the major optional, supplied by a trusted membership record. Use a fictional Year 3 Architecture profile for Dara. Staff and lecturers retain role and department. Keep private identifiers out of member responses.

- [x] Test public fields, missing academic details, name search, combined filters, sorting and private scopes.
- [x] Add nullable academic fields, a trusted input boundary, and demo data. Use a fixed sort allowlist and newest-first ties.
- [x] Update compact card metadata, item details, category access and study filters. Verify real PostgreSQL results and phone layouts.

**Verification** — `./scripts/check` passed with 56 backend tests, 37 role checks and 36 browser tests. Checked the layout at widths from 320 to 1400 pixels and verified a combined search on the running local demo. With Bags, Year 3 and Architecture selected, searching for Dara returned the green canvas backpack. Live ID verification still depends on Norton's API contract and access.
