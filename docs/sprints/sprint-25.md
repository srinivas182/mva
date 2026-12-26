# Sprint 25 — Ready for launch: load testing, security audit, DPDP review, running costs and clean import files, release v1.0

Status: **done** (start review posted 27 Dec 2026; end review posted 27 Dec 2026 after the last merge). The 26-sprint plan is complete; the whole-project status is in `docs/sprints/final-status.md`. Srini's standing instruction ("proceed with sprints, complete one after other, as and when its done update status here and automatically move to next", 26 Dec 2026) covers building on these recommendations. Anything that costs money still needs a yes.

## Start-of-sprint review

### Requirement
From the sprint plan (S25, Scale), with the agreements of 25 Dec 2026:
- **Load testing, security audit and DPDP review,** then **release v1.0.**
- **Carried:** a running-cost estimate (year 1 is free for target colleges, so the cost must be known); cleaned import files for HQ (closing ranks, marks-to-rank, scholarships, counselling dates, question banks); expert accounts created after Sprint 25, with experts reviewing the whole journey as learners.

### What the leaders do (checked 27 Dec 2026)
- **Exam-day load:** the big platforms' apps and NTA's own sites have slowed or failed at result time and on mock days. Rural students on 2G/3G feel it first.
- **DPDP:** MeitY notified the DPDP Rules, 2025 in November 2025. Notice, verifiable parental consent for anyone under 18, security safeguards and breach reporting apply 18 months later, which is close to MVA's launch. Rule 10 asks for consent that can be verified, not a checkbox; Schedule 4 gives educational institutions only narrow exemptions. Most coaching apps still rely on a single checkbox.
- **Security:** edtech breaches in India have exposed millions of student records. Leaders rarely publish a security or privacy review.

### Their gaps
- No published load numbers, and no plan for result-day or mock-day peaks.
- Parental consent is a checkbox, and children's data is mixed with ads and tracking.
- No breach runbook a student or parent can see, and no simple "download or delete my data".
- The running cost per student is unknown to the colleges that are asked to adopt the product.

### Our recommendations
| For whom | What we build |
| --- | --- |
| Every student on exam and result days | **Load testing (25A).** k6 scripts for the real peaks (morning tips, a mock starting for a whole state at 10:00, results, the lesson stream), run against a production-like stack. Find and fix the slow paths (indexes, caching, queue splitting). Publish the numbers and the server size each year needs |
| Students, parents, colleges | **Security audit (25B).** Checked against OWASP ASVS level 2: authorisation tests for every role (student, parent, lecturer, partner, mentor, counsellor, HQ), rate limits, headers, upload checks, secrets, dependency audits (Composer, npm, pip) in CI, and session and device rules. Every finding fixed or written down with its risk |
| Students under 18 and their parents | **DPDP review (25C).** Against the Act and Rules 2025: the notice (plain, standalone, Kannada and English), verifiable parental consent (Rule 10), no tracking or ads for children, consent withdrawal, data download and erasure, retention limits, a breach runbook (72-hour report to the Board, informing students and parents), and a grievance contact. Gaps fixed in the product |
| Srini and colleges | **Running costs and clean import files (25D).** A per-student, per-month estimate for year 1 (free colleges), year 2 and year 3, from HQ → Costs rates and the load test. Clean CSV templates with validators and samples for every HQ import |
| Everyone | **Release v1.0 (25E).** Version 1.0.0, changelog, deployment runbook (Docker, backups, a restore drill, monitoring and alerts), the expert-account steps, and the v1.0.0 tag |
| Everyone | **Final review and whole-journey walkthrough (25F).** Every requirement's status since Sprint 0, and where MVA stands against the leaders |

### Learning lens
- **Reliability is learning:** a mock that freezes at question 120 teaches nothing. 25A protects the exam rehearsal.
- **Trust is engagement:** parents who understand and control the data are the ones who keep their children on MVA.

### Learner promises
- All three promises (adaptive toughness, cheering, morning and night tips) are re-checked under load: tips must arrive on time for every student at 06:30 and 21:00.

### Proposed sub-sprints
- **25A** Load testing and performance fixes
- **25B** Security audit and fixes
- **25C** DPDP review and fixes
- **25D** Running-cost estimate and clean import files
- **25E** Release v1.0
- **25F** Final review and whole-journey walkthrough

## End-of-sprint review (27 Dec 2026)

### Requirements status
| Requirement and agreed addition | Status |
| --- | --- |
| Load testing | Built: 25A (#135). k6 scripts for the student peak and a state-wide mock start; the test list went from 309 to 86 queries; 80 users gave 49 requests a second at p95 561 ms on 2 vCPU. Server sizes per year in `docs/ops/load-test.md`. A run on the production stack is part of the release runbook |
| Security audit | Built: 25B (#136). OWASP ASVS L2 checklist, role and IDOR tests for every portal, token expiry (180 days), dependency audits for backend and app in CI (`docs/security/audit-v1.md`). **Waiting:** the outside penetration test by a CERT-In empanelled auditor and a web firewall (both cost money; Srini's yes) |
| DPDP review | Built: 25C (#137). Notice v3 (English and Kannada), deletion across every student table, "My data", retention job, breach runbook (`docs/security/dpdp-review.md`). **Before launch:** appoint the grievance officer, a lawyer's review of the notice and the consent method, processor terms |
| Running costs | Built: 25D (#138). HQ → Economics → "Running costs, years 1 to 3": about ₹32 per student per month; year 1 (5,000 students, free) about ₹19.4 lakh |
| Clean import files | Built: 25D. Closing-ranks and marks-to-rank templates with example rows. **Waiting:** official figures, scholarships and 2027 dates to import in HQ |
| Release v1.0 | Built: 25E (#139). Production image (built in CI), production compose, version 1.0.0 in the health check, runbook, changelog. **For Srini:** add the `v1.0.0` tag on GitHub (this connection cannot create tags) |
| Expert accounts after Sprint 25 | Steps ready (runbook section 5); created after deployment |
| Final whole-journey walkthrough | Done: 25F, below |

### Where MVA stands against the leaders
- **Exam and result days:** leaders publish no load numbers. MVA has published numbers, the server size for each year and a production check in every release.
- **Privacy:** most coaching apps use a consent checkbox and children's data sits alongside ads and tracking. MVA has a plain notice in Kannada and English, parental consent, no ads or trackers, "My data" and deletion in the app, and a breach runbook.
- **Cost to colleges:** leaders sell fees, not costs. MVA shows the cost of a free year and the levers to lower it.
- **Overall (26 sprints):** every leader gap the plan named has a built answer, apart from the items in "Still open" in `final-status.md`, which wait on accounts, money or people rather than code.

### Learning lens
- **The journey a student walks end to end** goes Today → Learn → chapter → topic pack → practice up to L7 → exam screen → result → skills. It now reads the same everywhere: the same exam first (NEET for "both" students), the same level on the topic page and in practice, and readiness that explains itself.
- **Every question type** is covered by the walkthroughs of S20–S21 (single, multiple correct, numerical, matching, assertion-reason, passage, partial marking). This walkthrough re-checked a numerical answer and the CBT.
- **Still open:** real teaching content replaces the demo packs once experts are in. The quality gate (10/10, side-by-side with a named leader) applies to every item.

### Learner promises
- **Adaptive toughness:** the depth ladder and stretch questions are unchanged. The topic page now names the chapter's practice level apart from the topic's ladder.
- **Cheering:** readiness no longer shows 0 to a student who is at 38. "Plan done this week" no longer looks like no work was done when practice happened outside the plan.
- **Morning and night tips:** they arrive at 6:30 and 21:00 (scheduler checked in the runbook's monitoring list).

### Gap scorecard
0–10: how well a rural student with no coaching is served.

| Gap | Leaders | MVA now | What MVA added |
| --- | --- | --- | --- |
| No load numbers or peak plan | 3 | 8 | k6 peaks, fixes, published sizes (production run at release) |
| Security rarely published | 3 | 8 | ASVS L2 audit, role tests, CI audits (outside pen test pending) |
| Parental consent is a checkbox | 2 | 8 | DPDP notice v3, verifiable consent, no tracking (lawyer review pending) |
| No breach runbook or "my data" | 2 | 9 | Breach runbook, My data, full deletion, retention |
| Colleges don't know the cost per student | 2 | 9 | Running costs for years 1 to 3 in HQ |
| Releases without runbooks | 4 | 8 | Production image, runbook, rollback, monitoring |
| **Average** | **2.7** | **8.3** | |

### Learner walkthrough
Walked on 27 Dec 2026 in the app's web build (phone 390 × 844) against the sandbox, as Ravi (NEET and JEE, Kolar), in English. This is the whole journey, not only this sprint's screens. Screenshots are in `docs/sprints/walkthroughs/sprint-25/`.

| Step | Learner | Before | What was wrong | Fix | After |
| --- | --- | --- | --- | --- | --- |
| Today | Ravi | 7 | Today's plan sat below four cards. Readiness showed 0 (JEE Advanced) while NEET was 38. "This week 0 m" after practice | Plan comes right after the check-in; exams in the student's order everywhere (NEET first); readiness says it counts the whole syllabus; "Plan done this week" | 9 |
| Learn | Ravi | 9 | – | – | 9 |
| Chapter (concept map, cheat sheet, past papers) | Ravi | 9 | – | – | 9 |
| Topic pack and depth ladder | Ravi | 8 | Topic page said level 3 while practice resumed at level 7 | Level comes from the session practice resumes; the line names the chapter's level apart from the topic ladder | 9 |
| Practice question and worked solution | Ravi | 9 | – | – | 9 |
| Exam screen (weekly test) | Ravi | 9 | – | – | 9 |
| Tests and mocks | Ravi | 7 | An expired paper said "0:00 left · Continue" | "Time is up. Open it to send your saved answers and see your result" · "See result" | 9 |
| Ask Mayura | Ravi | 9 | – | – | 9 |
| Wellbeing check-in | Ravi | 9 | – | – | 9 |
| My skills | Ravi | 7 | JEE Advanced listed first (0/100) for a NEET-and-JEE student | Same exam order as Today | 9 |
| My data | Ravi | 6 | Field names and codes ("exam_choice", "both", "true") | Plain names and values ("Exam: NEET and JEE", "Notifications: Yes") | 9 |
| **Average** | | **8.1** | | | **9.0** |

Still to improve (all 9):
- Demo content (marked "Demo question", "Demo pack") until experts review. Formulas like f1 and f2 need subscripts in real content.
- Most Kannada strings and content come from the HQ run after deployment, then review by a native Kannada teacher.

### Tracker
`docs/sprints/leader-tracker.md`: Sprint 25 rows marked Built, the running totals row, and the final averages.

## Sources
- DPDP Rules, 2025 notified (November 2025), timelines and children's data: https://lakshmisri.com/insights/articles/digital-personal-data-protection-rules-2025-incremental-tweaks-and-the-way-ahead, https://www.livelaw.in/articles/dpdp-child-data-rules-demand-edtech-platforms-555317, https://www.orfonline.org/expert-speak/dpdp-rules-and-the-future-of-child-data-safety, https://ssrana.in/?p=45905

## Progress

### 25A — Load testing and performance fixes (done)
- **Load scripts** (`tests/load`, k6): the morning peak after the 06:30 tip, and a state-wide mock start.
- **Profile command:** `php artisan mva:profile {student}` gives queries and time for each busy student endpoint.
- **Fixes:**
  - HQ settings were read from the database up to 139 times in one request. They are now kept for 10 seconds per process and cleared on change, and a test holds this (50 reads, 1 query).
  - Chapters per paper section are kept for 60 seconds.
  - Results: tests list 309 → 86 queries, skill score 148 → 76, Me 22 → 16, today's plan 49 → 39.
- **Results on a 2 vCPU sandbox** (built-in PHP server and SQLite, so a floor):
  - 80 students at once: 49 requests/s, p95 561 ms
  - 150 at once: 70 requests/s, p95 1.39 s
  - no errors in any run
  - That box carries about 500–1,000 students using the app at the same moment.
- **Server sizes** for years 1–3 and how to re-run the tests: `docs/ops/load-test.md`.

### 25B — Security audit and fixes (done)
- **Audit** against OWASP ASVS 4 level 2 and MASVS 2. Findings and actions are in `docs/security/audit-v1.md`; the checklist is updated.
- **Fixed:**
  - the portals' npm lock file was outside the CI audit and held 3 critical and 8 high advisories in build tools; it is updated (no breaking changes) and CI now audits both lock files
  - student phone sign-ins now expire after 180 days
  - a new role-separation test: each portal admits only its own role; a student cannot open another student's practice or test; staff cannot use the student API
- **Accepted, with a review date:** a regular-expression advisory in the SVG parser, which only ever parses MVA's own SVGs.
- **Recommended before scale (costs money, Srini's decision):** an outside penetration test by a CERT-In empanelled auditor, and a web application firewall at the host.
- Tests: `Security/RoleAccessTest` (3).

### 25C — DPDP review and fixes (done)
- **Review** against the DPDP Act 2023 and Rules 2025, duty by duty: `docs/security/dpdp-review.md`. It is an engineering review, and a lawyer should confirm it before launch.
- **Fixed:**
  - **Deletion was incomplete:** "Delete my account" reached only 17 of the 71 tables holding student data, so every feature since Sprint 9 was missed. It now finds every table at run time. Records kept for others (content reports, partner money, sponsor reports) lose the link to the student, and payments, invoices and consent evidence stay as the law asks. Tested across every table.
  - **Notice v3, in English and Kannada:** adds colleges and lecturers, mentors and alumni, wellbeing and counselling, WhatsApp practice, shared tablets and labs, talent-search checks, the student's rights, how long data is kept, the breach promise (Board within 72 hours) and the grievance contact. Students consent again to v3.
- **New:**
  - **Me → My data** (`GET /account/data`): account, choices, what the student has done by kind, what is kept by law, and consents. The number is masked.
  - **Retention** (`mva:retention`, daily): accounts unused for 3 years get a WhatsApp notice and are deleted 48 hours later unless the student signs in, which cancels it. Sign-in codes go after 30 days; the security log is kept at least 1 year and removed after 2.
  - **Breach runbook:** `docs/security/breach-runbook.md` (first hour, 24 hours, 72 hours, messages in Kannada and English).
- **For Srini before launch:**
  - appoint the grievance officer
  - a lawyer's review of the notice and the parental consent method (phone link, or add DigiLocker age tokens)
  - data-processing terms with every processor
  - register two WhatsApp templates
- Tests: `Identity/AccountDeletionTest` (+1), `Identity/RetentionTest`.

### 25D — Running-cost estimate and clean import files (done)
- **HQ → Economics → "Running costs, years 1 to 3":** worked out live from the rates and estimates on the page, following the agreed plan (year 1 free, year 2 a minimal fee, year 3 an increase). Measured usage replaces estimates once 20 or more students are active.
- **Defaults:**
  - about ₹32 per student per month (AI ₹22.29, video ₹5.20, messages ₹1.78, servers ₹3)
  - year 1 (5,000 students, free) costs HQ about **₹19.4 lakh**
  - years 2 and 3 show surpluses at ₹99 and ₹199 with 60% paying
  - Levers, with AI first, and what is not included: `docs/ops/running-costs.md`.
- **Import templates:** HQ → Admission downloads closing-ranks and marks-to-rank CSV templates, with example rows to replace with official figures (`resources/import-templates`). The closing-rank import now reports skipped lines.
- Tests: `Ops/RunningCostsTest` (plan and templates).

### 25E — Release v1.0 (done)
- **Production image:** `backend/Dockerfile.prod` builds one image for the API, portals, queue workers and scheduler (FrankenPHP with PHP 8.3, OPcache, PostgreSQL and Redis drivers; portal assets built inside). Config, routes and views are cached when the container starts. `docker-compose.prod.yml` runs web, worker, worker-media, scheduler and ai-media against a managed database and Redis.
- **CI:** a new `prod-image` job builds the image and checks its PHP extensions whenever the recipe changes.
- **Version:** `config('app.version')` is 1.0.0; `/api/v1/health` reports it so every release can be checked after deploying.
- **Release runbook** (`docs/release/runbook.md`): first deployment, every release (back up, migrate first, restart, check), rollback, monitoring, and the expert accounts agreed on 25 Dec 2026 (portal account plus an expert-learner student account).
- **CHANGELOG.md** with v1.0.0 and every sprint. Tag `v1.0.0` after the merge.

### 25F — Final review and whole-journey walkthrough (done)
- Walked the whole student journey (11 steps) and fixed every step below 9:
  - exams in the student's own order everywhere
  - readiness explained on Today
  - Today's plan first
  - "Plan done this week"
  - topic level taken from the session practice resumes
  - expired papers say "See result"
  - plain labels in My data
- Tests: `Learning/ExamOrderTest`.
- `docs/sprints/final-status.md`: the status of every sprint and what is still open.

