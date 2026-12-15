# Sprint 15 — Pilot hardening, outcome dashboards, pilot analysis, Gate 3

Status: **complete 15 Dec 2026** (15A–15D merged; end review below). Start review **approved 15 Dec 2026** ("yes proceed and complete it"): Gate 3 is rehearsed on a demo pilot now and passed on the first real pilot after deployment; the proposed success criteria stand (HQ can edit them until a pilot starts); the comparison group is optional, from the same colleges. Question 4: Sentry, which has a free Developer plan (5,000 errors a month, one user). Error reports are kept in MVA as well, so HQ always sees them, and are also sent to Sentry once its DSN is entered in HQ → Integrations. "Watchover" could not be found as an error-tracking service; Watchtower is a WordPress uptime plugin, so it does not fit a Laravel and Expo stack.

## Start-of-sprint review

### Requirement
From the sprint plan (S15, Pilot): pilot hardening; outcome dashboards; pilot analysis. **Gate 3.**

Context that changes how this sprint can work:
- **Students cannot use MVA yet.** On 13 Dec 2026 we decided to finish every sprint before deploying and making content. So no real pilot runs during Sprint 15. Gate 1 (two finished pilot chapters) has already moved to just before the pilot.
- **What already gives partial reports:**
  - mastery map and test analysis (S5–S6)
  - college faculty and mentor dashboards (S10)
  - sponsor impact reports (S11)
  - wellbeing check-ins, with counsellor data kept private (S12)
  - contributor signals (S13)
  - Exam Day readiness and college totals (S14)

  There is no single view that answers "is MVA working for students?", and no way yet to run a pilot and judge it.

### What the leaders do (checked 15 Dec 2026)
- **Allen:** gives students and parents an online analysis of each test: strong and weak areas, and a comparison with other students at national level. Its DSAT app adds a performance graph whose slope shows whether the effort is enough. Sources: Allen DLP results page; DSAT app listing.
- **Aakash:** its app offers full performance analysis showing strengths and areas to improve. Source: Aakash app listing (via Similarweb).
- **Physics Wallah:**
  - Calls student engagement its north star and has students rate every teacher regularly (Q4 FY26 shareholder letter).
  - Reports scale and engagement figures rather than learning outcomes: 3.3M+ daily active learners and 104+ minutes of average daily engagement (FY26 report).
  - Its co-founder says recorded courses are completed by fewer than 3% of learners (June 2026).
  - Dropouts rose 58% in FY25 to 46,019 (Inc42).
- **Unacademy:** analysts list weak tracking of learning outcomes among its problems; it was acquired by upGrad in March 2026. Source: industry analysis.
- **SATHEE (IIT Kanpur):** shows parents goal completion, consistency, accuracy and a wellness score. Source: SATHEE parent dashboard page.
- **What the research says about adaptive learning in India:**
  - J-PAL's evaluations of Mindspark, a personalised adaptive learning program, found it raised test scores, first in a small trial and then at scale in Rajasthan government schools.
  - The gains grew with each student's time on the platform, so time on task became a cheap way to check implementation quality.

  Sources: J-PAL; Muralidharan and Singh (Oct 2025).

### Their gaps
- **Engagement is reported, learning is not.** Leaders publish watch minutes and daily users, but not before-and-after learning gains for the same students on the same check.
- **Rank is the outcome.** Comparing with other students says where a student stands, not whether the product helped them improve.
- **Dropouts are found late,** through refunds and complaints, rather than from early warning signs in how students study.
- **Pilots are not pre-registered.** Success is decided after the results are seen.
- **Rural and low-end phone realities** (bad networks, shared phones, offline days) are not measured, so failures there are invisible.

### Our recommendations
| For | What we build |
| --- | --- |
| HQ | **Outcome dashboard:** active students and active days a week; minutes on task per week (the Mindspark lesson: gains follow time on task); chapters moving from building to strong; accuracy as the level rises; Exam Day readiness trend; how quickly students come back after a missed day or week; wellbeing check-in rates only, never content. Can be filtered by exam, college, sponsor, cohort and month. Never a student ranking |
| HQ and partners | **Pilot kit:** a pilot is a set of colleges or batches with dates. It includes a baseline check at the start and the same-blueprint endline check after 8 weeks (different questions, same balance). Success criteria are written down and locked before the pilot starts. A short feedback form for students, parents and lecturers (3 questions plus a free comment). There is an optional comparison group from the same colleges |
| HQ | **Pilot analysis report:** baseline-to-endline gain for each student and the median; the gain set against minutes on task; what share met each locked criterion; who stopped and when; feedback themes; and problems (crashes, failed syncs, slow screens). Exported as a PDF for sponsors and colleges |
| Mentors and lecturers | **Early warning:** students with no study for 4 days, or whose minutes fell by more than half over two weeks. Their mentor or lecturer gets a reminder to check in. Gargi's kind messages already reach the student. Lecturers see names only for their own batch and never see wellbeing data |
| Everyone | **Pilot hardening:** an HQ system health page (jobs waiting, failed jobs, AI service, storage, last backup); app crash and slow-screen reports sent to our own API; a tested backup and restore drill; offline sync retries and conflict tests; rate limits checked; a demo pilot generator that creates a realistic pilot cohort to rehearse the whole flow |
| Srini | **Gate 3 rehearsed now, held after deployment:** the gate checklist and report run on the demo pilot. The real Gate 3 is passed on the first real pilot |

### Learning lens
- **Learning is measured directly:** baseline and endline checks use the same blueprint as the real exam, so they cover every question type each exam has (single answer, numerical, assertion and reason, statements), at a balanced mix of levels. A gain means the student can now answer kinds of questions they could not before.
- **Engagement that leads to learning:** minutes on task and active days are the signals that predict gains. So the dashboard puts them first and checks them against gains in the pilot report.
- **Students who drift get caught early:** the early warning reaches a human before the student is lost, alongside Gargi's existing kind messages.
- **Not covered here:** predicted exam score and item calibration (Sprint 17); JEE Advanced formats (Sprint 21).

### Learner promises
- **Adaptive toughness:** the dashboard checks that the promise holds, showing that accuracy stays healthy as levels rise. If the ladder climbs too fast or stalls, HQ sees it.
- **Cheering:** the early warning adds a human check-in to Gargi's message when a week goes down. It never shows the student a warning or a comparison.
- **Tips:** the pilot report shows whether students who open their morning and night tips study more days, so HQ can tune the tips.

### Proposed sub-sprints
- **15A** Pilot hardening: system health page, app crash and slow-screen reports, backup and restore drill, offline sync retries and conflict tests, rate-limit check.
- **15B** Outcome dashboard for HQ, with filters, plus the early warning for mentors and lecturers.
- **15C** Pilot kit: pilots, baseline and endline checks, locked success criteria, feedback forms, optional comparison group.
- **15D** Pilot analysis report with PDF export; demo pilot generator; Gate 3 checklist rehearsed on the demo pilot.
- **15E** End review.

### Questions for Srini
1. **Gate 3 timing:** no real students use MVA until every sprint is finished. Should Sprint 15 build the pilot kit and rehearse Gate 3 on a clearly marked demo pilot, with the real Gate 3 held on the first real pilot after deployment (recommended)?
2. **Success criteria for the first pilot.** Proposed, with HQ able to edit them until the pilot starts:
   - 60% of students study on 4 or more days a week in week 8
   - a median of 3.5 hours a week
   - a median endline gain of at least 10 percentage points over baseline
   - at least 30% of "building" chapters reach "strong"
   - an average feedback score of at least 4 out of 5

   Accept these?
3. **Comparison group:** optional, from the same colleges (students who join later take the same baseline and endline checks) (recommended), or no comparison at all?
4. **Crash and error reports:** sent to our own API and shown in HQ, with no outside service and no extra key (recommended), or an outside service such as Sentry, with its key entered in HQ → Integrations?

## Sources
- Allen DLP test results and analysis: https://dlp.allen.ac.in/dlp-test-series-result.asp
- Allen DSAT app: https://apps.apple.com/us/app/allen-dsat/id1421185762
- Aakash app (via Similarweb): https://similarweb.com/app/apple/6449251524/vs/1558431947
- PW Q4 FY26 shareholders' letter: https://financialreports.eu/filings/physicswallah-limited/earnings-release/2026/47537158/
- PW engagement figures: https://www.indiainfoline.com/company/physicswallah-ltd/management-discussions
- PW co-founder on completion rates: https://www.businesstoday.in/technology/story/why-physicswallah-believes-it-can-beat-openai-google-in-indias-ai-tutor-race-534212-2026-06-01
- Inc42 on PW dropouts: https://inc42.com/features/can-physicswallah-fix-its-teacher-problem
- Unacademy analysis: https://deepaksood619.github.io/education/competitors/unacademy-analysis
- SATHEE parent dashboard: https://sathee.iitk.ac.in/parent-dashboard/
- J-PAL, Mindspark scale-up in Rajasthan: https://www.povertyactionlab.org/print/pdf/node/8138364?lang=en
- J-PAL, Mindspark Delhi trial: https://www.povertyactionlab.org/id/print/pdf/node/2242?lang=en
- Muralidharan and Singh, Mindspark Rajasthan (Oct 2025): https://cdep.sipa.columbia.edu/sites/cdep.sipa.columbia.edu/files/content/Mindspark_Rajasthan%20(7%20October%202025).pdf

## Progress — Sprint 15A (15 Dec 2026)

| Item | Where | Verified by |
| --- | --- | --- |
| Server errors are grouped by problem (not by person) with phone numbers, emails and tokens removed. Each shows a count and where it happened, and reopens if it comes back after being marked fixed | `Issues`, exception handler in `bootstrap/app.php` | `IssuesTest` |
| App crashes (saved on the phone and sent on the next start), errors, slow screens (Today and lessons over 3 s, with median timings) and offline items the server refused. Works before sign-in; scrubbed on the phone and again on the server | API `/client-reports`; app `lib/reporting.ts`, `ErrorBoundary` | `IssuesTest`; app tsc |
| Sentry (decision 4): optional, with a DSN in HQ → Integrations and a test event. Each problem is sent when first seen and then at most once an hour, to stay within the free plan; slow screens stay in MVA only | `Sentry`, `ForwardIssue` | `IssuesTest` |
| HQ → System health: the scheduler (heartbeat every minute), background jobs, the AI service, disk, backups and the restore drill, plus open problems | `Health`, `hq/system` | `IssuesTest`, `BackupsTest` |
| Nightly database backup (2:10 am), weekly restore drill (Sunday), keeping the newest 14 plus one a week for 8 weeks; "Back up now" and "Run restore drill" on the health page; step-by-step restore guide | `Backups`, `mva:backup`, `mva:backup-verify`, `docs/setup/backup-and-restore.md` | `BackupsTest` (a tampered file fails the drill) |
| Offline sync: server trouble is retried up to 8 times, a refusal is dropped and reported instead of blocking the rest, and lesson progress sent twice counts once | app `outboxDecision`, `offline.ts`; `LessonCatalog::record` | app test "offline items …"; `LessonApiTest` |
| Rate limits: a baseline limit on every API write (120 a minute), tighter limits on sign-in, consent, onboarding, starting tests and practice, and reports | `ThrottleApiWrites`, `routes/api.php` | `HardeningTest` |
| Every migration rolls back and forward again. Three broken rollbacks were found and fixed (an index left on a dropped column) | migrations | `MigrationsTest` |

Tests: backend 301 passed; app 32 passed.

## Progress — Sprint 15B (15 Dec 2026)

| Item | Where | Verified by |
| --- | --- | --- |
| Time on task per student per day (lessons, practice, tests), capped so a phone left open does not count: 30 min per lesson update, 10 min per answer, a test no longer than its paper | `study_days`, `StudyTime`, hooks on lesson progress, practice answers and submitted tests | `OutcomesTest` |
| HQ → Outcomes, filtered by exam, college, sponsor, month joined and period: students who studied this week; studying on 4+ days; median time a week; chapters reaching strong; ladder health (accuracy by level, with "too easy" and "too hard" flags); mock readiness by week; how soon students come back after a quiet spell; tips opened, and active days of students who read their tips vs those who do not; whether students check in on wellbeing (never what). Groups only, no names, no ranking | `Outcomes`, `hq/outcomes` | `OutcomesTest` |
| Early warning: "no study for 4 days" (after being active) and "study time halved". A short daily email to the mentor and the batch's lecturers (4:40 pm, no names in the email). A "Check in today" list on their pages with "I checked in"; alerts close by themselves when the student comes back. Only people who teach or mentor the student can close one; the student never sees it | `EarlyWarning`, `mva:early-warning`, mentor and faculty pages | `OutcomesTest` |

Tests: backend 303 passed.

## Progress — Sprint 15C (15 Dec 2026)

| Item | Where | Verified by |
| --- | --- | --- |
| HQ → Pilots: create a pilot for an exam, choose pilot batches and optional comparison batches (decision 3), and edit the success criteria. They start from the five Srini accepted (decision 2) | `Pilots`, `hq/pilots` | `PilotsTest` |
| Starting a pilot locks the criteria and the groups, and fixes two papers for everyone: the starting check and the 8-week check. Both use the same blueprint with different questions; it refuses to start if the bank cannot fill both. Students of the batches join during the first check's window | `Pilots::start`, `mva:pilots` | `PilotsTest` |
| The student's check on Today: open for 14 days; one attempt that can be resumed; the same paper for pilot and comparison students | API `/pilot`, `/pilot/check`; app `PilotCard` | `PilotsTest` |
| Feedback near the end: 3 questions (1–5) plus an optional comment. Students answer in the app; parents answer through a signed link the student shares; lecturers answer in the faculty portal | API `/pilot/feedback`; `pilot-feedback` page; faculty pages | `PilotsTest` |
| Progress for HQ: students, starting and 8-week checks taken (pilot and comparison), feedback counts | `hq/pilots/show` | `PilotsTest` |

Tests: backend 305 passed; app 32 passed.

## Progress — Sprint 15D (15 Dec 2026)

| Item | Where | Verified by |
| --- | --- | --- |
| Pilot report on screen and as a PDF:<br>• Did students learn? Starting and 8-week medians, and the median gain for pilot and comparison groups, with the difference and how many comparison students used MVA anyway.<br>• Did more time go with more learning? Gains by thirds of time on task.<br>• Every locked criterion with its result: met, not met, or not measured.<br>• Who stopped, and in which week.<br>• Feedback averages by role, plus comments.<br>• Technical problems in the period.<br>No student is named | `PilotReport`, `hq/pilots/report`, `pilots/report.blade.php` | `PilotReportTest`, `PilotsTest` |
| Demo pilot: a demo college with 60 sample students (40 pilot, 20 comparison), nine weeks of study, both checks and feedback, all from a fixed seed. Kept out of HQ → Outcomes; created or removed from HQ → Pilots or with `mva:demo-pilot [--remove]` | `DemoPilot` | `PilotReportTest` |
| Gate 3 checklist (8 items): Gate 1 passed; criteria locked before the start; 80%+ of students took both checks; all criteria met; gains follow time on task; all three roles gave feedback; no system check needs action; restore drill passed in the last 8 days | `GateThree`, on the report and in the PDF | `PilotReportTest` |

Tests: backend 306 passed.

### Gate 3 rehearsal on the demo pilot (15 Dec 2026)
These are sample data, used to check that the report and the gate work end to end. They say nothing about real students.

**Learning**
- Pilot students: median gain of 12.5 points from the starting check to the 8-week check.
- Comparison group: median gain of 5 points, so pilot students gained 7.5 points more (median).
- 4 comparison students used MVA anyway, which narrows the difference.
- More time went with more learning:

  | Third (by time on MVA) | Hours a week | Median gain |
  | --- | --- | --- |
  | Least time | 2.2 | 6.7 points |
  | Middle | 3.5 | 14.5 points |
  | Most time | 5.3 | 23.4 points |

**Criteria**

| Criterion | Target | Result | Met? |
| --- | --- | --- | --- |
| Studying on 4+ days a week | 60% | 65% | Met |
| Median study time a week | 3.5 h | 3.4 h | Not met |
| Median gain | 10 points | 12.5 points | Met |
| Feedback | 4.0 | 3.94 | Not met |
| Chapters reaching strong | 30% | none | Not measured: the sample data has no practice answers |

**Who stopped**
7 of 40 pilot students stopped, spread over weeks 2–6.

**Gate 3 items**
- Yes: criteria locked before the start; most students took both checks; gains follow time on task; all three roles gave feedback.
- No: Gate 1 not yet decided; not all criteria met; system checks need action (no scheduler or backups in this sandbox); no restore drill yet.

**Result: not passed.** That is the expected result before deployment. The real Gate 3 is held on the first real pilot.

## End-of-sprint review (15 Dec 2026)

### Requirements status
| Requirement and agreed addition | Status |
| --- | --- |
| Pilot hardening: system health, crash and slow-screen reports, backups and restore drill, offline sync retries, rate limits | Built (15A). Every migration also rolls back now; three broken ones were fixed |
| Crash reports in MVA, plus Sentry (decision 4; free Developer plan) | Built (15A). Sentry is optional: enter its DSN in HQ → Integrations after deployment. Each problem is sent at most once an hour to stay within the free quota |
| Outcome dashboard (HQ), with filters, groups only | Built (15B). Chapters reaching strong are worked out for up to 300 students and labelled as a sample above that |
| Early warning to mentors and lecturers | Built (15B). Email needs the mail service set up at deployment; the check-in list on their pages works without it |
| Pilot kit: pilots, locked criteria (decision 2), fixed baseline and endline checks, optional comparison group (decision 3), feedback from students, parents and lecturers | Built (15C). Comparison students are not blocked from MVA. The report counts those who used it anyway, so HQ should give comparison batches access only after the endline |
| Pilot analysis report with PDF | Built (15D) |
| Gate 3 (decision 1: rehearse now, pass on the first real pilot) | Rehearsed on the demo pilot (15D): **not passed**, as expected before deployment. Waiting for the real pilot |
| Time on task per day | Built (15B). Practice answers synced from offline count on the day they reach the server, not the day they were answered |

### Where MVA stands against the leaders
| Leaders | MVA after Sprint 15 |
| --- | --- |
| PW reports daily learners and minutes; Allen and Aakash give per-test analysis and national comparison | HQ sees time on task, mastery movement, ladder health, readiness and comeback for any college, sponsor or month joined, and whether learning followed time |
| Dropouts found through refunds (PW's rose 58% in FY25) | Mentors and lecturers hear on the same day that a student has gone quiet or slowed down, alongside Gargi's own kind messages |
| Outcomes judged after the fact | Criteria locked before the start, the same two checks for everyone, a comparison group, and a report that marks each criterion met, not met or not measured |
| Rural network and phone failures unseen | Crashes, slow screens and refused offline items reach HQ with personal details removed; nightly backups are proven by a weekly restore drill |

### Learning lens
- **Learning is now measured, not assumed:** the baseline and endline checks follow the real exam's blueprint, so the gain covers every question type in the paper at a balanced mix of levels.
- **Time on task first:** the dashboard and the report check whether more time went with more learning, as the Mindspark evaluations found.
- **Drifting students reach a human early,** before they are lost.
- **Still open:** item calibration and predicted scores (Sprint 17); explain-it-back and 3D problem scenes (Sprint 18); JEE Advanced formats (Sprint 21).

### Learner promises
- **Adaptive toughness:** ladder health shows accuracy at each level, flagging levels that are too easy or too hard, so HQ can see the promise holding.
- **Cheering:** a quiet or slower week now adds a human check-in to Gargi's message. The student never sees an alert or a comparison, and the alert closes on its own when they come back.
- **Tips:** the dashboard compares how many days a week students who read their tips study with those who don't, so tips can be tuned with evidence.

### Still open (not blocking)
- At deployment: set up the mail service (for early-warning emails); set `BACKUP_DISK` to the S3 bucket in an Indian region; optionally add the Sentry DSN.
- A full manual restore into a scratch database before the pilot (`docs/setup/backup-and-restore.md`).
- The real Gate 3: on the first real pilot, after Gate 1 and deployment.
