# Sprint 17 — Item analytics, skill score and readiness, stepping stones, daily habit

Status: **start review posted 25 Dec 2026.** Srini asked on 25 Dec 2026 to go through the sprints one after another, and on the same day agreed the additions below, so these recommendations are taken as the decisions unless he changes them.

## Start-of-sprint review

### Requirement
From the sprint plan (S17, Scale):
- item analytics and calibration;
- lesson quality scores;
- predicted score with normalisation.

Agreed with Srini on 25 Dec 2026:
- **Personal skill score** per chapter, from 0 to 100. It rises with right answers at higher levels and dips with mistakes, and is never compared with other students. The **exam readiness** score is built from it, always shown with "focus here next".
- **Stepping-stone questions** right after a wrong answer, then back up to the missed idea in fresh numbers.
- **Question-type map** per chapter: met / mastered / still to meet.
- **Gentle daily goal and forgiving streaks**, a **weekly recap test** made from the student's own mistakes, and a **refresh session** button for chapters going stale.

Further agreed on 25 Dec 2026 (after the review was posted):
- **Fresh papers:** a scored topic test or mock never repeats a question the student met in an earlier test, nor its family within the window. Short pools are filled with fresh template variants made on the spot. The level mix rises with readiness, and mocks go slightly above real exam level as readiness grows (17C).
- **Expert learner account** with all chapters unlocked, expert reports first in the queue and kept out of student analytics, plus a "Looks right" tick (17A).
- **AI note** on lessons, questions and flashcards (17D).
- **Learner walkthrough scorecard** in every end review from this sprint on.
- Srini chose to finish to Sprint 25 before deployment.
- **Dream-college goal (17B):** readiness shows the distance to last year's official closing score for the student's chosen seat and category, in plain words, with the chapters worth the most marks. Other agreed moves are placed in S19, S20, S22, S23 and S24.

### What the leaders do (checked 25 Dec 2026)
- **Physics Wallah:** rank predictors that turn marks into an expected All India Rank and percentile, including a printed NEET test series with a rank predictor; JEE Main predictors take shift-wise normalisation into account.
- **Embibe:** All-India rank prediction, cutoff analysis and performance insights; history of "guaranteed score improvement" plans.
- **Allen, Aakash:** marks-vs-percentile and marks-vs-rank tables before results; detailed error analysis after major tests in premium programmes.
- **Independent view (2026):** honest tools predict a score *range*, not an exact score, and point to the chapters where improvement moves marks most.

### Their gaps
- Predictions come after a full mock only, as a single rank number. That is pressure, not a plan.
- No signal of which questions are badly made (too easy for their level, confusing, or with a misleading key).
- Weakness is shown as a chapter name, not as the exact question type and trap.
- After a wrong answer, the next question is just as hard or harder; nobody steps back to rebuild the idea.
- Streaks punish a missed day, which hurts students with patchy access.

### Our recommendations
| For whom | What we build |
| --- | --- |
| Students, HQ | **Item analytics (17A).** For every question: how often it is answered right, at which level, how long it takes, which wrong option draws students, and how well it separates strong from weak students. Questions whose real difficulty differs from their level are re-levelled (with HQ approval above one level). Questions that confuse strong students are held for review. Lesson quality scores come from replays, checkpoint answers and reports |
| Students | **Skill score and readiness (17B).** A personal 0–100 skill score per chapter, weighted by level and recency and adjusted by item difficulty. Exam readiness is the chapter scores weighted by exam blueprint marks. A predicted score **range** comes from mocks and readiness, normalised to the exam's marking. Each score shows "focus here next": the question type and trap that would move it most. No ranks or comparisons |
| Students | **Stepping stones and question-type map (17C).** After a wrong answer: one or two easier questions on the same concept (same pattern, lower level), then the same idea again in fresh numbers (template variant or a sibling). Gargi: "Let's take one step back." A map of every examiner question type per chapter: met, mastered, to meet |
| Students | **Daily habit, kindly (17D).** A daily goal the student chose (minutes or questions); streaks that forgive one missed day a week and never shame; a weekly recap test from the student's own mistakes and near-misses; a "refresh this chapter" session for chapters going stale |

### Learning lens
- Every question type is trained deliberately. The map makes unmet types visible, and the recap test brings back the types the student got wrong.
- A wrong answer becomes a short climb: easier, then the same idea again. The student finishes on a right answer and the concept is actually rebuilt.
- Calibration keeps "level 4" meaning level 4, so toughness rises truly when answers are right.
- Not covered yet: guided solve-with-me steps and explain-it-back (S18); JEE Advanced formats (S21).

### Learner promises
- **Adaptive toughness:** calibrated levels plus stepping stones. Up when right, a step back and a climb when wrong.
- **Cheering:** skill score rises are celebrated; a dip comes with "here is the one thing to fix". Forgiving streaks; a weekly recap that ends on wins.
- **Morning and night tips:** the night tip names the trap behind the day's biggest miss; the morning tip points to "focus here next".

### Proposed sub-sprints
- **17A** Item analytics and calibration, lesson quality scores
- **17B** Skill score, readiness, predicted score range with normalisation, "focus here next"
- **17C** Stepping-stone questions and the question-type map
- **17D** Daily goal, forgiving streaks, weekly recap test, refresh session
- **17E** End review

## Progress — Sprint 17A (item analytics, lesson quality, expert learners)

Done (25 Dec 2026):
- **Item analytics, every night at 2:40 am** (`mva:item-stats`, HQ → Question quality), using practice and test answers from the last 180 days, with expert learners never counted. For each question with at least 30 answers MVA records:
  - share right, median time and the share of answers per option;
  - discrimination: share right among the strongest 27% of students minus the weakest 27%.
- **Calibration**: each question's real difficulty is matched to a level against its own chapter (or standard bands when the chapter has little data). One level off: moved, with "Put back" in HQ. Two or more levels off: waits for HQ. Expert-approved questions are never moved automatically.
- **Holds**: a question that stronger students get wrong more often than weaker ones, or whose wrong option draws stronger students more than the key, is held for HQ (unless an expert approved it, then it is flagged only).
- **Lesson quality score (0–100)** from at least 10 learners: finishing the lesson, "now you try" answers and open reports, with plain notes ("many students leave before the end").
- **Expert learners**: HQ adds an expert by mobile number. In the student app they see every chapter without a plan, get a "Looks right" button next to "Report a problem", and their report hides the item at once and comes first in HQ → Student reports. Their answers never count in item analytics, question supply or outcomes.
- Sprint plan updated with the six agreed moves (S17B, S19, S20, S22, S23, S24) and the quality gate (CLAUDE.md, review template, `check_sprint_reviews.py`).

## Progress — Sprint 17B (skill score, readiness, predicted range, dream-college goal)

Done (25 Dec 2026):
- **Skill score per chapter (0–100)**, the student's own: share right weighted by recency (half-life 30 days), level (L1 1.0 to L5 2.0) and the question's real difficulty (17A), times reach (levels answered right), coverage (question types met) and confidence (few answers never look like mastery). Right answers at higher levels lift it most; a mistake dips it without a collapse.
- **Exam readiness**: chapter scores weighted by the marks each chapter carries (blueprint marks per subject, shared by past-paper frequency, else equally). Change over the last 7 days is shown and celebrated.
- **Likely score range**, never one number: from readiness alone (wide, "rough until your first full mock") or 60% from the last 3 mocks of 60 days (normalised to the exam's maximum) and 40% from readiness; the range narrows with each mock.
- **"Focus here next"** for every chapter: the question type with the most recent misses ("3 of your last 5 were wrong"), else a question type not met yet, else the next level. The **morning tip** now carries it for the day's first chapter.
- **Dream-college goal**: HQ → Dream-college goals holds last year's official closing scores with the official page (required). The student picks one; readiness shows "You are 35–75 marks away from Govt MBBS, Karnataka state quota (closing score 600 in 2026)" and the two chapters worth the most marks.
- **App → Practise → My skills**: readiness ring, likely range, goal, each chapter's score bar, change, question types met, focus and a "Practise this chapter" button. No ranks, no comparisons.

## Progress — Sprint 17C (stepping stones, question-type map, fresh papers)

Done (25 Dec 2026):
- **Stepping stones**: after a wrong answer in practice or revision, one or two easier questions on the same idea (same question type, lower levels), then the idea again: a fresh variant of the same template when there is one, otherwise another unseen question of the same type and level from a different family. Gargi: "Let's take one step back. Two quicker ones on the same idea, then you try it again." A stepping stone answered right never moves the level; a missed one still counts towards stepping down. The sitting grows by the stepping stones (at most six a sitting). The app tags them "One step back" and "Same idea, new numbers".
- **Question-type map**: every examiner question type of a chapter shows "to meet", "met" or "mastered" (three right including one at level 3+, and 4 of the last 5 right), with a count line on the examiner screen.
- **Fresh papers (hard rule)**: a scored topic test, weekly test or mock never repeats a question the student met in an earlier test, nor a question whose family they met within the window. A short pool is filled with fresh template variants made on the spot, then with unseen questions from the subject's other chapters. If it is still short, the paper is shorter (never a repeat) and the chapter goes to the top of that night's refill.
- **Toughness keeps pace**: mocks start at the real exam's level mix and move up to 15 points from L1–L2 to L4–L5 as readiness rises from 50 to 100.
- Very short stems (under six words) no longer form a skeleton family.
- Agreed 25 Dec 2026 and recorded: effort shout-outs (opt-in, top only), batch challenges and badges, Question of the day, college-run sessions and the principal dashboard in Sprint 23; college ID at sign-up in 17D. Guardrail updated in CLAUDE.md.

## Progress — Sprint 17D (daily habit, weekly recap, refresh, AI note, college ID)

Done (25 Dec 2026):
- **Daily goal**, chosen by the student (10–50 questions a day; default from the minutes chosen at sign-up), on the home screen with today's progress and the last seven days.
- **Forgiving streak**: a day counts when the goal is met or the student studied 20 minutes. One missed day in any seven is forgiven automatically, so no signal or a busy day never breaks it; today never breaks it before it ends. The card says plainly whether this week's spare day is still there. No shame, ever.
- **Weekly recap** (Practise → Weekly recap): this week's slips (wrong answers, and right answers given after a hint or as a guess), up to 10, as the same ideas in fresh numbers (a template variant or an unseen question of the same type and level), hardest first so it ends on wins. Nothing to recap: "No slips this week. Brilliant!"
- **Refresh session**: a chapter not practised for three weeks shows "Refresh this chapter" in My skills, which starts a revision sitting a step below where the student finished.
- **AI note** under every lesson scene, practice question and flashcard, and once on test results: "Made with AI and checked automatically. It can still make mistakes. Tap Report a problem if something looks wrong."
- **College ID at sign-up**: HQ can switch on "students enter their college ID" for a college. The class code then asks for the college ID number; one ID links to one account in that college, so HQ knows exactly how many students each college has and seats cannot be shared.

## End-of-sprint review (25 Dec 2026)

### Requirements status
| Requirement and agreed addition | Status |
| --- | --- |
| Item analytics and calibration | Built: 17A (#78). `ItemAnalyticsTest` |
| Lesson quality scores | Built: 17A. 0–100 from 10+ learners |
| Predicted score with normalisation | Built: 17B (#79). A range, normalised to the exam's maximum; shown after about 60 answers or a mock |
| Personal skill score and readiness, "focus here next" | Built: 17B. `SkillsTest`; morning tip carries the focus |
| Dream-college goal (agreed 25 Dec) | Built: 17B. HQ → Dream-college goals; official page required |
| Stepping stones after a wrong answer | Built: 17C (#80). `SteppingTest`; walked through in the app |
| Question-type map | Built: 17C. Examiner screen |
| Fresh papers, no repeats in scored tests (agreed 25 Dec) | Built: 17C. Hard rule; on-the-spot variants; readiness-based level mix |
| Daily goal, forgiving streak, weekly recap, refresh session | Built: 17D (#81). `HabitTest` |
| AI note on content (agreed 25 Dec) | Built: 17D |
| Expert learner account and "Looks right" (agreed 25 Dec) | Built: 17A |
| College ID at sign-up (agreed 25 Dec) | Built: 17D |
| Learner walkthrough and gap scorecards in every review (agreed 25 Dec) | Built: 17E. Template and CI check updated |
| Solve-with-me guided steps | Moved to Sprint 18, as agreed |
| Effort shout-outs, Question of the day, college sessions, principal dashboard | Planned for Sprint 23, as agreed |

### Where MVA stands against the leaders
- **Physics Wallah and Embibe** turn mock marks into a predicted rank. MVA gives a private score range, a skill score per chapter, the exact question type to fix, and the distance to the student's own dream college, with no ranks.
- **Badly made questions:** the leaders don't show any signal. MVA measures every question nightly, moves wrongly levelled ones and holds confusing ones for HQ.
- **After a wrong answer:** the leaders carry on at the same level. MVA steps back with easier questions on the same idea, then returns with fresh numbers.
- **Test series:** the leaders sell fixed papers. MVA never repeats a question in a scored paper and tops up thin pools on the spot.
- **Daily habit:** streaks that punish a missed day are common. MVA forgives one day in seven and never shames.

### Learning lens
- Every wrong answer becomes a short climb that ends on a right answer, and the student sees the idea come back in fresh numbers.
- Students can see which examiner question types they have met, mastered or still have to meet.
- Levels mean what they say, because they are calibrated against real answers.
- Still open: guided solve-with-me and explain-it-back (S18); JEE Advanced formats (S21).

### Learner promises
- **Adaptive toughness:** calibrated levels, stepping stones, and mocks that get harder as readiness grows.
- **Cheering:** weekly rises in skill and readiness are celebrated. Gargi's plan follows a hard test. Streaks forgive.
- **Morning and night tips:** the morning tip now names "focus here next" for the day's first chapter.

### Gap scorecard
0–10: how well a rural student with no coaching is served.

| Gap | Leaders | MVA now | What MVA added |
| --- | --- | --- | --- |
| Prediction is one rank number after a full mock | 6 | 7 | Private score range, skill score per chapter, dream-college distance, focus next |
| Badly made or wrongly levelled questions go unnoticed | 4 | 8 | Nightly item analytics, re-levelling, holds, lesson quality score |
| Weakness shown as a chapter, not the question type and trap | 5 | 8 | "Focus here next" names the question type and recent misses; question-type map |
| No step back after a wrong answer | 3 | 8 | Stepping stones, then the same idea in fresh numbers |
| Streaks and targets punish a missed day | 4 | 8 | Student-chosen goal, one forgiven day in seven, weekly recap |
| Test papers repeat or run out | 5 | 8 | No repeats in scored papers, on-the-spot variants, readiness-based level mix |
| **Average** | **4.5** | **7.8** | |

MVA's scores stay below 10 until real students and real content prove them.

### Learner walkthrough
Walked on 25 Dec 2026 in the app's web build (phone size, 390 × 844) against a sandbox with demo content. Screenshots: `docs/sprints/walkthroughs/sprint-17/`.

| Step | Learner | Before | What was wrong | Fix | After |
| --- | --- | --- | --- | --- | --- |
| Home: today's plan and daily goal | Ravi | 7 | The new goal card pushed today's plan below the fold | Goal card moved below the plan; details open on tap | 9 |
| Practise tab | Ravi | 4 | Four tiles in one row broke words mid-word ("Week ly", "Mista ke") | Two tiles a row; shorter lines | 9 |
| Practice question and feedback | Ravi | 8 | "Right!" said twice (heading and Gargi's line) | Gargi's lines no longer repeat "Right" | 9 |
| Wrong answer → stepping stones | Ravi | 8 | No step back when the question type had no easier question | Falls back to easier questions of the same topic | 9 |
| Stepping stone → same idea again | Ravi | 9 | Clear tags "One step back" and "Same idea, new numbers"; "That idea is yours" lands well | – | 9 |
| My skills | Ravi | 5 | A bare "3" and "Likely score 0–110 of 720" discourage a beginner; "0 of 0 question types"; an empty goal card | "of 100", an early-days line, range shown after about 60 answers or a mock; type count hidden when there are none; "Not started yet"; goal card only when goals exist | 9 |
| Examiner card: question-type map | Ravi | 9 | Clear: "0 mastered · 3 met · 3 still to meet" | – | 9 |
| Weekly recap | Ravi | 7 | Titled "Mistake round" | Titled "Weekly recap" | 9 |
| Topic test result after a bad test | Kiran | 6 | "1/60" with no next step | Gargi's plan card with "Start a 15-minute fix-up" | 9 |
| Mock with rising level mix | Asha | – | Not walked: the sandbox has only 24 demo questions, too few for a mock | Covered by tests; walk again when the demo bank grows (S18) | – |
| **Average (walked steps)** | | **7.0** | | | **9.0** |

Still to improve (all 9, none below): the sitting count grows by the stepping stones ("4 of 17"), which could feel like a moving target. In S18 the progress bar will show stepping stones as a side step instead.

### Tracker
`docs/sprints/leader-tracker.md`: Sprint 17 rows marked Built, plus running totals (gap average and learner experience average per sprint).

## Sources
- Physics Wallah, NEET Rankers Test Series rank predictor (12 Jun 2026): https://store.pw.live/blogs/neet-exams/how-rank-predictor-in-neet-rankers-test-series-works
- Physics Wallah, JEE Main rank predictor 2026: https://www.pw.live/iit-jee/exams/jee-main-rank-predictor-2026
- CollegeChalo, AI tools for entrance exams (Embibe rank prediction): https://collegechalo.com/news/how-to-use-ai-tools-to-score-higher-in-entrance-exams
- Embibe, NEET score improvement (Rank Up): https://embibe.com/exams/neet-2017-guarantee-score-improvement
- Vedantu Eklavya, performance analysis: https://ftp.vedantu.com/jee-advanced/jee-mock-test-mastery-eklavya-scientific-performance-analysis
- EduNext, AI prediction for NEET and JEE (29 Mar 2026): https://www.getedunext.com/blogs/using-ai-to-predict-student-success-in-neet-and-jee-what-actually-works-in-2026
