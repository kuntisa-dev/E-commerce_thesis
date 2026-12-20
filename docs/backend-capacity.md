# Phsar Norton backend capacity check

**Local pilot, 19 December 2026**

All 1,925 mixed API requests across three short bursts passed their response checks. With 100 simultaneous student sessions, the 95th percentile was 541.4 ms. The longest burst lasted 5.57 seconds. This gives us a baseline for a staging trial. It cannot establish how many students the university can support throughout a busy day.

## Catalog response

The same fixture contained 10,012 open listings. Each measurement is the median of three sequential authenticated reads of `GET /api/listings` after verifying the session. Response bytes cover the JSON body, including the photo URLs. The browser downloads the image files separately.

| Version | Items returned | Response bytes | Median | Individual times in ms |
| --- | ---: | ---: | ---: | --- |
| Before, commit `3a478d9` | 10,012 | 6,638,921 | 872.9 ms | 891.5, 872.9, 849.6 |
| First page after changes | 24 | 15,835 | 25.0 ms | 48.4, 24.5, 25.0 |

The initial payload fell by 99.76%. **Load more listings** retrieves subsequent pages. The first page has less work to do because it returns fewer records. The timings measure how long it takes to start browsing. Downloading all pages would take additional requests.

## Concurrent sessions

Each burst used a fresh group of fictional students. Each student sent 11 requests in sequence with no think time. Ten reads covered the authenticated session, catalog, filters, second page, major sorting, CS search, notifications, inbox, message history and saved items. The write saved a popular shared listing with a CSRF token. The harness checked status codes, page boundaries, student-specific results and saved state. Measurements include the response body and exclude parsing and assertion time. Rates include assertions.

| Concurrent students | Requests | Errors | Median | 95th percentile | Requests/s | Duration |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 25 | 275 | 0 | 120.3 ms | 161.3 ms | 191.4 | 1.44 s |
| 50 | 550 | 0 | 246.4 ms | 281.3 ms | 198.3 | 2.77 s |
| 100 | 1,100 | 0 | 501.2 ms | 541.4 ms | 197.4 | 5.57 s |

At 100 sessions, the first catalog page took 537.6 ms at the 95th percentile. Major sorting took 552.2 ms, CS search took 547.3 ms and saving a favorite took 534.1 ms. Throughput was nearly flat between 50 and 100 sessions while response times rose. Plan for queueing at higher traffic.

After the API run, 100 authenticated students downloaded the same 30,032-byte WebP cover at once from private local storage. All 100 matched the original bytes and returned the expected image type and cache policy. Median time was 222.8 ms and the 95th percentile was 414.8 ms. This single-file check does not simulate a catalog of uncached large images.

## Study area and recommendation check, 20 December 2026

The updated workload adds one **For You** read and one **Architecture** filter per session. It also populates the synthetic listings with area and course year data. The current runner sends 13 requests per student. The earlier table records the original 11-request workload.

| Concurrent students | Requests | Errors | Overall p95 | For You p95 | Area filter p95 |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 25 | 325 | 0 | 192.8 ms | 207.9 ms | 193.9 ms |
| 50 | 650 | 0 | 341.7 ms | 356.6 ms | 356.7 ms |
| 100 | 1,300 | 0 | 602.1 ms | 625.7 ms | 597.7 ms |

All 2,275 mixed requests passed. The harness checked that recommended posts were available and belonged to other members, and that every Architecture result included that area. The 100-session burst lasted 7.18 seconds. These local results cover short bursts only.

## Reproduction

The [runner](../scripts/load-check) uses PHP 8.4.15 with `PHP_CLI_SERVER_WORKERS=4`, PostgreSQL 17.7 and a Node 25.2.1 client on the same Mac with 10 logical CPUs and 32 GiB of memory. Sessions and the Laravel cache use PostgreSQL. The temporary server binds only to 127.0.0.1 on port 18763. Use the local setup in the [README](../README.md), keep the load test port free and run each command separately during a quiet period.

```sh
./scripts/postgres-local
./scripts/load-check --baseline
./scripts/load-check
```

The baseline command requires the local commit `3a478d9`. Each run creates and removes a separate database and private directory. The [fixture](../scripts/load-fixture.php) seeds the four demo accounts, then creates 1,000 fictional students across 44 study entries and four years, 10,000 additional listings, 1,000 conversations, 30,000 messages and 30,000 notifications. The [workload](../scripts/load-check.mjs) uses 175 distinct pre-established sessions over the three bursts. The baseline uses serial requests only. Client results vary with machine load.

## Before opening campus access

- Confirm expected simultaneous users, the busiest registration and class-change periods, and acceptable response times with Norton. Use those targets for the next trial.
- Repeat the workload on the intended staging infrastructure with production application workers, private image storage, a shared cache and the actual database connection limits. Test sustained traffic and a longer peak. Include sign-in, interactive chat, Reverb reconnects, large uploads, deep pagination and simultaneous reservation writes.
- Watch response percentiles, HTTP 429 and 5xx counts, database connections and lock waits, queue age, memory, disk usage and open sockets. Check for saturation while the workload runs and verify recovery afterward.
- Verify the approved Norton sign-in integration, operational monitoring and backup restoration before admitting real accounts. Keep the fictional demo on loopback. The local launcher and measurements are for development.
