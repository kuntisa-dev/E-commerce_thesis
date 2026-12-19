# Marketplace capacity checks

The pilot has no measured production traffic target. Exercise the authenticated API under a repeatable, local synthetic workload. Preserve membership checks, stable ordering and the existing JSON array shape.

- [x] Compare the original and revised catalog responses on disposable PostgreSQL with fictional student data. Run concurrent requests through distinct sessions.
- [x] Bound catalog and history reads, add indexes for frequent lookups, reduce redundant work on filters, and limit bursts per account.
- [x] Let members load more results on each affected screen. Maintain scoped filters, private histories, deep links and retry behavior.
- [x] Check authorization, simultaneous reservations, cross-account separation and narrow screen behavior. Record observed limits and remaining deployment work.

**Verification** — The release run passed 65 Laravel tests, 37 role checks and 44 browser tests. PostgreSQL rollback and reapplication passed for both new migrations. See [local capacity results](../../backend-capacity.md) for 1,925 mixed API requests and 100 private cover downloads. Staging and real Norton sign-in remain outside the local test.
