# Load test (Sprint 25A, 27 Dec 2026)

## What was tested
- **Morning peak** (`tests/load/student-peak.js`): after the 06:30 tip, each student opens the app and loads who they are, today's plan, the tip, the skill score and the question of the day, with 0.5–1.5 s between screens.
- **Mock start** (`tests/load/mock-start.js`): a whole state opens the tests list and the paper at 10:00, saving answers in the background.
- **Per-endpoint profile** (`php artisan mva:profile {student}`): database queries and time for the busiest student endpoints, on the demo data.

## Where
The sandbox has 2 vCPUs, PHP's built-in server with 4 workers, and SQLite. Production runs PHP-FPM (or Octane) with MySQL/Postgres and Redis and is faster, so treat these figures as a floor.

## Fixes found by the test
| Endpoint | Queries before | Queries after | What changed |
| --- | --- | --- | --- |
| Tests list | 309 | 86 | HQ settings were read up to 139 times in one request; they are now kept for 10 seconds per process and cleared on change. Chapters per paper section are kept for 60 seconds |
| Skill score | 148 | 76 | The same two fixes |
| Me | 22 | 16 | Settings |
| Today's plan | 49 | 39 | Settings |

## Results (after the fixes)
| Test | Students at once | Requests per second | p95 time | Errors |
| --- | --- | --- | --- | --- |
| Morning peak | 30 | 23 | 55 ms | 0% |
| Morning peak | 80 | 49 | 561 ms | 0% |
| Morning peak (beyond the limit) | 150 | 70 | 1.39 s | 0% |
| Mock start (lists and papers) | 40 | 9 | 64 ms | 0% |

**Limit of this small box:** about 50 requests per second with p95 under 0.8 s. In real use a student makes about one request every 10–20 seconds, so this box carries about 500–1,000 students using the app at the same moment.

## Server sizes (estimate)
| Year | Daily active students (planning figure) | Busiest half-hour (15% at once) | Application servers | Database |
| --- | --- | --- | --- | --- |
| 1 (free colleges) | 5,000 | 750 | 2 × 2 vCPU behind a load balancer (one spare) | managed MySQL 2 vCPU / 4 GB, daily backups |
| 2 | 20,000 | 3,000 | 4 × 4 vCPU (autoscale 2–6) | 4 vCPU / 16 GB with a read replica |
| 3 | 60,000 | 9,000 | autoscale 6–12 × 4 vCPU; Octane | 8 vCPU / 32 GB, replica, Redis for sessions and queues |

Lessons, videos and 3D models come from the CDN (Bunny or VdoCipher), not these servers. Re-run the two scripts against staging before each release and after any change to the plan or test screens. Never run them against production with real students' tokens; use the load-test accounts.
