# Sprint 15 — Pilot hardening, outcome dashboards, pilot analysis, Gate 3

Status: **start review posted 15 Dec 2026, waiting for Srini's approval.**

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
