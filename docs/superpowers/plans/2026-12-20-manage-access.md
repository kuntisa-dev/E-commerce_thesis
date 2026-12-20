# Manage Access

Implement the supplied Phsar Norton RBAC design in Laravel Filament. Keep PostgreSQL relationships, access gates and checks, marketplace rules, session privacy and historical links intact. Use the existing feature branch.

- [x] Persist validated role icons and colors. Compare all members' active permissions in batches, verify the reviewed edit on save and audit the change. Exercise overlap and protected grants in Laravel tests.
- [x] Add People, filters and the Manage Roles drawer with effective permissions, expiration, review and atomic assignment changes. Check self-edit and revocation in tests.
- [x] Unify navigation and expose existing moderation tools via the white sidebar, retaining authorization. Verify deep links and restricted accounts.
- [x] Implement the shared Filament page, role list, rectangular switches, edit/create/duplicate/delete and review. Keep new roles empty until permission review. Include local text preferences, English and Khmer.
- [x] Test keyboard and responsive interaction in Chrome, run the release checks against temporary data, review changes, migrate and smoke-test the demo.

The role appearance migration adds icon and color fields only. The existing list moderation gate also covers donation listings. Category and pickup grants control access to Settings. Both groups explain these rules. New roles start empty and selected permissions open a separate review. The historical Roles and Permissions links now use the same Filament page. The Users page opens the same assignment drawer.

See [the demo guide](../../../README.md#manage-access) and [role evaluation](../../rbac-evaluation.md). The browser checks include switch behavior, a stale session with unsaved changes, automatic expiry coverage in the service tests, overlapping grants, keyboard use, reduced motion, and mobile Khmer text. The examples use fictional accounts.
