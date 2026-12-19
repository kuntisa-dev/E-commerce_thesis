# Searchable majors and reusable Browse queries

**Goal** — Find a major quickly by typing a few letters, an abbreviation or a Khmer keyword. Reopen a saved Browse link without rebuilding the filters.

- [x] Keep public search terms separate from fields supplied by Norton ID. Use Norton's academic pages as references and include other majors from visible posts.
- [x] Match major names and aliases on the server and serve available majors first. Test filtering, new majors, hidden records and unrecognized input.
- [x] Add a searchable picker with keyboard access on Browse and in Filters. Only include the selected major, study year, category and sort in a bookmark. Keep names and search text out of bookmarks.
- [x] Verify narrow layouts, empty states, reopening a link, and the complete local test suite.

**Verification** — The release run of `./scripts/check` passed 57 Laravel tests, 37 role checks and 39 browser tests. The major picker passed the accessibility scan. The 44 starting entries have 132 distinct names and search terms. In the local demo a bookmarked search for Architecture survived sign-in and combined filters survived reload and tab changes. See the [major search guide](../../major-search.md) for the source pages and query fields.
