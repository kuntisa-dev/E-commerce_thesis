# Phsar Norton RBAC evaluation

Captured 2026-12-20 UTC. Run `./scripts/test-instance evaluation` after building to reproduce on an isolated PostgreSQL database. The latest run writes `.local/evaluation.md`.

Four fictional accounts sign in through the website. Browser checks open the management pages. API checks use the same sessions. A Laravel fixture assigns roles and moves one two-week assignment past its end time. Selected writes are checked against PostgreSQL. All results apply only to these cases.

## Observed errors

| Role during check | False grants / expected denials | False denials / expected allows |
|---|---:|---:|
| Member | 0/10 (0.0%) | 0/10 (0.0%) |
| Administrator | 0/3 (0.0%) | 0/2 (0.0%) |
| Report Reviewer | 0/1 (0.0%) | 0/1 (0.0%) |
| Reviewer and Moderator | 0/1 (0.0%) | 0/1 (0.0%) |
| Moderator | 0/2 (0.0%) | 0/1 (0.0%) |
| Location Manager | 0/1 (0.0%) | 0/1 (0.0%) |
| Former operator | 0/1 (0.0%) | No data |
| Suspended | 0/2 (0.0%) | No data |
| All cases | 0/21 (0.0%) | 0/16 (0.0%) |

## Expected and actual outcomes

| Role | Action | Expected HTTP | Actual HTTP | Evidence | Result |
|---|---|---:|---:|---|---|
| Member | Browse as student | 200 | 200 | 12 listings | Pass |
| Member | Open management as student | 403 | 403 | Visible text includes “Access denied” | Pass |
| Member | Read management session as student | 403 | 403 | Direct API request | Pass |
| Member | Browse as lecturer | 200 | 200 | 12 listings | Pass |
| Member | Open management as lecturer | 403 | 403 | Visible text includes “Access denied” | Pass |
| Member | Read management session as lecturer | 403 | 403 | Direct API request | Pass |
| Member | Browse as staff | 200 | 200 | 12 listings | Pass |
| Member | Open management as staff | 403 | 403 | Visible text includes “Access denied” | Pass |
| Member | Read management session as staff | 403 | 403 | Direct API request | Pass |
| Member | Read own conversation | 200 | 200 | Participant session | Pass |
| Administrator | Read another pair’s conversation | 403 | 403 | Nonparticipant session | Pass |
| Administrator | Edit another seller’s price | 403 | 403 | Stored USD 450.00 | Pass |
| Administrator | Read audit history | 200 | 200 | Browser page | Pass |
| Administrator | Approve another donor’s request | 403 | 403 | Request state pending | Pass |
| Member | Approve own request as requester | 403 | 403 | Request state pending | Pass |
| Administrator | Preview and save temporary review duty | 200 | 200 | Two-week assignments 1 | Pass |
| Report Reviewer | Inspect submitted report | 200 | 200 | Visible text includes “Pilot report on textbook” | Pass |
| Report Reviewer | Open account controls | 403 | 403 | Direct link | Pass |
| Member | Read reports after reviewer expiry | 403 | 403 | Existing lecturer session | Pass |
| Member | Browse after reviewer expiry | 200 | 200 | Same session | Pass |
| Reviewer and Moderator | Inspect with two grants | 200 | 200 | Visible text includes “Pilot report on textbook” | Pass |
| Reviewer and Moderator | Open role settings | 403 | 403 | Direct link | Pass |
| Moderator | Inspect after removing one grant | 200 | 200 | Visible text includes “Pilot report on textbook” | Pass |
| Moderator | Open account controls | 403 | 403 | Direct link | Pass |
| Moderator | Approve another donor’s request | 403 | 403 | Request state pending | Pass |
| Member | Inspect after removing both grants | 403 | 403 | Same lecturer session | Pass |
| Member | Donor approves one copy | 200 | 200 | Request state approved | Pass |
| Location Manager | Manage rooms | 200 | 200 | Browser page | Pass |
| Location Manager | Confirm another donor’s pickup | 403 | 403 | Request state approved | Pass |
| Member | Donor proposes another room | 200 | 200 | Request state paused | Pass |
| Member | Recipient accepts new room | 200 | 200 | Stored location Library | Pass |
| Member | Donor confirms collection | 200 | 200 | Request state collected | Pass |
| Former operator | Browse after departure | 401 | 401 | Session removed | Pass |
| Member | Browse after re-verification | 200 | 200 | Fresh sign-in | Pass |
| Member | Open rooms after re-verification | 403 | 403 | No elevated role restored | Pass |
| Suspended | Read private messages | 401 | 401 | Session removed and WebSocket disconnected | Pass |
| Suspended | Sign in again | 403 | 403 | No replacement session | Pass |

The rates use the HTTP access decision. An unexpected status, page content or stored result also fails the run. An empty denominator appears as “No data”.

## Recovery check

Restored 5 roles, 12 photos and 1 open reservation. Records and image bytes match.
