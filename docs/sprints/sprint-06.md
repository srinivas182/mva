# Sprint 6 — Tests, mocks, analysis, mastery, coverage gate

Approved by Srini on 13 Dec 2026 ("Yes").

## Start-of-sprint review

### The exams (checked 13 Dec 2026)
- **NEET UG 2026:** 180 compulsory single-answer questions (Physics 45, Chemistry 45, Biology 90), 720 marks, 180 minutes, +4 / −1. Pen and paper (OMR). Sources: pw.live, adda247, careers360.
- **NEET 2027:** the Education Minister announced on 15 May 2026 that NEET UG moves to a computer-based test from 2027. As of 28 Oct 2026 NTA had not notified the mode. Sources: unacademy, collegedunia, careers360.
- **JEE Main 2026 Paper 1:** 75 questions, 25 per subject (20 single-answer + 5 numerical), 300 marks, +4 / −1 for both kinds. Source: careers360.
- **NTA computer-based screen:** a question palette with five states (not visited, not answered, answered, marked for review, answered and marked, which is still evaluated). Sources: pw.live, careers360.

### What the leaders offer
- **Allen:** 25 full-syllabus online tests plus All India tests; results and analysis within 48 hours.
- **Aakash AIATS:** subject- and topic-level analysis; built around the All India Rank.
- **PW:** Test Pass with 200+ mocks, unlimited re-attempts, comparison with toppers.
- **SATHEE:** a free All India test series for JEE Main.

### Their gaps
- Rank and topper comparison at the centre: pressure.
- Analysis up to 48 hours later.
- Analysis names weak topics but does not change the student's next days.
- Fixed schedules.
- Practice for the new computer-based NEET mostly at test centres.

### What makes MVA unique in this sprint
| For | What we build |
| --- | --- |
| Students | Chapter test, weekly test, mini mock and full mock, all from one exam blueprint (a new exam is one new blueprint, no new screens) |
| Students | The NTA computer-based screen on the phone and the web: palette with all five states, mark for review, sections, timer, exact +4 / −1 |
| Students | Analysis the moment they submit: marks and where they went, marks lost to wrong answers, easy marks left behind, time sinks, by subject, chapter and question type; the chapters to fix go straight into the plan |
| Students | Mastery for every chapter: Not started → Learning → Practising → Strong → Mastered, plus "Needs a refresh" |
| HQ | Coverage gate: a paper is built only when the live question bank covers it, otherwise HQ sees what is short. Blueprints and test settings in HQ |

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Tests train the exam scenario itself: the NTA computer-based screen with all five palette states, mark for review, sections, timer and exact +4 / −1, so exam day holds no surprises.
- Instant analysis turns a test into learning: marks lost to wrong answers, easy marks left behind, time sinks, by subject, chapter and question type, straight into the plan.
- Not covered here: pen-and-paper OMR practice (Sprint 14) and JEE Advanced paper layouts (Sprint 21).

### Learner promises
- **Adaptive:** chapter tests centre on the student's level; weekly tests follow the week's chapters.
- **Cheering:** Gargi after a low test ("this shows exactly what to fix next"), with the new plan.
- **Tips:** the night before a mock, and the traps from the last test.

## Decisions (13 Dec 2026)
1. The computer-based screen for both NEET and JEE now. The OMR mode stays in Sprint 13.
2. Full mocks are timed straight through. Answers are saved as the student goes, and a paper sent late (offline) is still marked.
3. Marks out of 720 or 300, compared only with the student's own past. No rank.
4. Weekly test on Sunday, about 45 minutes; HQ can change both.

## Parts
- **6A:** test engine.
- **6B:** exam screen and analysis in the app.
- **6C:** mastery, weekly test in the plan, analysis feeding the plan.
- **6D:** HQ blueprints, test settings and coverage; end review.

## Progress — Sprint 6A (14 Dec 2026)

**Blueprints** (`config/tests.php`, HQ-overridable):
- NEET UG 45 / 45 / 90 single-answer, 180 minutes;
- JEE Main 20 + 5 per subject, 180 minutes;
- marking +4 / −1 / 0.

**Kinds of test:**

| Kind | Questions | Time |
| --- | --- | --- |
| Chapter test | 15, in the exam's ratio (JEE: 12 + 3) | 20 minutes |
| Weekly test | 30, from the week's chapters plus two older ones | 45 minutes |
| Mini mock | a quarter of the paper | 45 minutes |
| Full mock | the full paper | full time |

**Building a paper** (`Services/Learning/Tests.php`):
- **Coverage gate:** a paper is built only when live questions cover every part. Questions that failed a check never count. Otherwise the app gets "being prepared" with the shortfall per part.
- **Picking questions:**
  - questions never seen in a test first, then ones not practised in the last 30 days;
  - a level mix for mocks (5 / 25 / 40 / 25 / 5 %), or around the student's level for chapter tests;
  - spread over chapters and question types;
  - easier first within a section.
- **The paper is frozen at the start.** An open test resumes on any device.

**Answering and marking:**
- **Saving:** answers, marked for review, visited and seconds are saved as the student goes.
- **Submit:** marks +4 / −1 / 0; a paper sent after the time (offline) is still marked and noted as late.
- **After submitting:** wrong answers go into the mistake notebook, right answers progress open mistakes, and the plan task is ticked off.

**Instant analysis:**
- totals and accuracy;
- marks lost to wrong answers;
- by subject, chapter and question type;
- the chapters to fix;
- time sinks and easy marks missed;
- a "guessing" signal;
- the student's own trend and the change since the last test of the same kind.

There is no rank. **Review** shows every question with the student's answer, the right one, the marks, the worked solution and "why not".

**API:**
- `GET tests` (what can be taken for each exam, the test in progress, history with change);
- `POST tests` (start or resume);
- `GET tests/{id}`;
- `PUT tests/{id}/responses`;
- `POST tests/{id}/submit`;
- `GET tests/{id}/review`.

**Plan tasks:** can now have no chapter (a weekly test) and a reason.

**Tests:** `TestsTest` adds 7 tests covering:
- the NEET pattern, with no answers sent;
- save, resume, submit, +4 / −1 and analysis;
- the coverage gate;
- JEE numerical marking and the chapter ratio;
- unseen questions first and the trend;
- late papers and privacy;
- the weekly test.

Backend: 161 passed.

**Fix found by the tests:** blank answers were counted as wrong (a loose comparison); the comparison is now strict.

## Progress — Sprint 6B (14 Dec 2026)
**Practise tab:**
- a "Tests and mocks" banner;
- a Chapter test button on every chapter (the buttons now wrap so nothing is cut off).

**Tests and mocks screen** (`app/tests.tsx`):
- the test in progress, with time left and Continue;
- mini mock, full mock and weekly test for each exam path, each with questions and minutes, or "Being prepared by our teachers" (coverage gate) or "Opens after your first week";
- past tests with marks and the change since last time (no rank).

**Exam screen** (`app/exam.tsx`), the NTA computer-based test on the phone and the web:
- **Header:** the timer stays on screen and turns red in the last 5 minutes, with subject tabs.
- **Each question:** "single correct" or "numerical", the marking line (+4 / −1 / 0), "Demo question" when it applies, and "Report a problem".
- **Buttons:**
  - Clear;
  - Mark for review & next;
  - Save & next. An answer counts only once saved, as in the real exam.
- **Question palette:** the five states (not visited grey, not answered orange, answered green, marked iris, answered and marked iris with a green dot) with counts, by section.
- **Submit:** a summary with time left before submitting. "Leave for now (the clock keeps running)".
- **Saving:** answers and time per question are kept on the phone (a file on Android and iOS, browser storage on the web) and sent as the student goes.
- **No signal:** a note appears and nothing is lost.
- **Time up:** the paper submits itself and keeps retrying while offline.

**Result screen:**
- marks out of the maximum, and the change since last time;
- right, wrong and left;
- Gargi's words (first test, up, or down: "a lower test is information, not a verdict");
- marks lost to wrong answers, with the guessing note;
- each subject as a right / wrong / left bar;
- chapters to fix;
- where time went and easy marks missed;
- the student's own trend.

**Review screen:** every question with marks, the right answer and the student's, "why not", the worked solution and "Report a problem".

**`lib/examState.ts`:** the five palette states, counts, merging the phone's copy with the server's, and the clock. Tested; the app has 25 tests.

**Checked on the web build:** Practise → Tests and mocks → chapter test → answer, mark and save → palette → submit → result → review.

## Progress — Sprint 6C (14 Dec 2026)
**Mastery** (`Services/Learning/Mastery.php`). Every chapter has a state, never a score:
- **Not started.**
- **Learning:** a lesson done or begun.
- **Practising:** practice or test answers in the chapter.
- **Strong:** level 4 reached in practice, or one qualifying sitting, or strong on the starting map.
- **Mastered**, using the existing rule (BR-04, `isMastered`):
  - every question type of the chapter met;
  - two qualifying sittings at least 3 days apart;
  - a qualifying sitting is practice or a chapter test with at least 5 answers, ≥ 80% right overall and ≥ 60% right at levels 4–5.
- **Needs a refresh:** strong or mastered, but not practised for 21 days, or the latest test on the chapter went under 50%.
- HQ can change the numbers (`mastery.rules`).

**Where students see it:** Learn shows each chapter's state as a coloured label. The Practise chapter rows show the state and the level.

**Weekly test in the plan:**
- once the student has studied in the last two weeks, the next weekly test day (Sunday by default) gets a "Weekly test" task, with no chapter, 45 minutes;
- Today opens it straight in the exam screen and ticks it off when it is submitted.

**Results feed the plan:**
- after any test, up to three chapters that need work (2 or more wrong or left, or under 60%) get practice in the next three days, on the lightest days first;
- a chapter practised earlier comes back;
- the task shows why: "From your chapter test on 14 Dec";
- the result screen lists the chapters to fix and says practice for them is now in the plan.

**Today:** practice tasks open the practice sitting straight away.

**Demo content:** 6 more demo single-answer questions, so a NEET chapter test (single answers only) can be built from the demo chapter. The demo chapter now has 24 questions.

**Shared:** the Sprint 0 placeholder mastery states are replaced by these six.

**Tests:** `MasteryTest` adds 4 tests (not started → mastered → needs a refresh; level 4 counts as strong; the weekly test on Sunday; test → plan with the reason). Backend: 165 passed; app: 25 passed.

**Checked on the web build:** Today with the weekly test, Learn with mastery labels, and a chapter test result with the chapters planned.

## Progress — Sprint 6D (14 Dec 2026)
**HQ → Tests and mastery** (`/hq/tests`):
- **Coverage:** for each exam, whether a mini mock and a full mock can be built from live questions, with "have of need" for each section in red when short. Chapter tests ready in N of M chapters, and the list of chapters that are short. Live means passed the checks and not hidden by reports.
- **Test settings:**
  - chapter test questions and minutes;
  - weekly test questions, minutes and day (Sunday);
  - mini mock share of the paper;
  - level mix (must total 100%);
  - grace for late papers.
- **Exam patterns:** minutes, marks if right or wrong, and questions per section, for each exam. Tests already started keep their paper.
- **Mastery rules:** right overall, right at levels 4–5, days between sittings, answers needed, and days before "Needs a refresh".

**Parent's week** (`Tests::parentWeek`): whether the weekly test was done and which chapters became strong or mastered this week, never marks or rank. The Sunday WhatsApp message to parents uses it from Sprint 7.

**Mastery "as of" a date:** the week's change is measured against how things stood 7 days ago, without touching data.

**Tests:** 2 new (HQ coverage, settings, patterns and mastery; the parent's week). Backend: 167 passed.

## End-of-sprint review — Sprint 6 (14 Dec 2026)

### Status of every requirement and agreed addition
| Requirement | Status |
| --- | --- |
| Topic (chapter), unit and weekly tests | Done: chapter test (a chapter is a syllabus unit, so it covers both "topic" and "unit" tests) and weekly test, in the exam's ratio and marking |
| Mock engine v1 | Done: mini mock and full mock from one blueprint per exam (NEET 45 / 45 / 90; JEE Main 20 + 5 per subject); no exam-specific screens |
| Computer-based exam screen (decision 1) | Done: NTA layout with the five palette states, sections, timer, Clear, Mark for review & next, Save & next, submit summary |
| Timed straight through, nothing lost offline (decision 2) | Done: answers saved on the phone and on the server as the student goes; auto-submit at time up, retried offline; a late paper is still marked |
| Marks without rank (decision 3) | Done: marks out of the maximum, the change since the student's own last test, trend. No rank anywhere |
| Weekly test on Sunday, about 45 minutes, HQ can change both (decision 4) | Done: plan task on the weekly day once active; HQ setting |
| Analysis | Done, the moment the student submits: marks lost to wrong answers, guessing signal, by subject, chapter and question type, chapters to fix, time sinks, easy marks missed, review with solutions and "why not" |
| Analysis feeds the plan | Done: up to 3 chapters get practice in the next 3 days with the reason shown |
| Mastery states | Done: six states, BR-04 rule for Mastered, Needs a refresh; on Learn and Practise; HQ thresholds |
| Coverage gate | Done: papers built only from a covering live bank; students see "being prepared"; HQ sees the shortfall per section and chapter |
| Parents: weekly test done, chapters strong | Data ready (`parentWeek`); the WhatsApp message itself comes with the parent bot in Sprint 7 |

### Learner promises
- **Adaptive:** chapter tests centre on the student's level in the chapter; weekly tests follow the week's chapters; mocks use a fair fixed level mix; unseen questions first.
- **Cheering:** Gargi on every result: first test ("measured against you, never anyone else"), up, or down ("a lower test is information, not a verdict … your plan already has it").
- **Tips:** the traps from the latest test and the night-before-mock note are ready as tip material for the morning and night tips (sending starts in Sprint 7).

### What leaders do and where MVA now stands
- **Allen and Aakash:** analysis can take up to 48 hours and centres on the All India Rank. MVA analyses in seconds, compares the student only with their own past, and changes the next three days of the plan.
- **PW:** offers many mocks, mostly with the same rank and topper comparison. MVA gives the real NTA computer-based screen on the student's own phone, ahead of NEET's expected move to computer-based testing, and works through a dropped signal.
- **Coverage gate:** students never get a half-empty paper.

### Still open (not blocking)
- **Content:** full mocks need the full question bank, produced after deployment; the coverage page shows exactly what is short.
- **Real Android check:** the exam screen's file storage, plus the items carried over from Sprints 4 and 5.
- **Paper OMR mode:** Sprint 13, as planned.

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Built: chapter, weekly, mini and full mocks from one blueprint; NTA screen; instant analysis by question type; mastery states.
- Open: OMR mode (Sprint 14); Advanced paper layouts and partial marking (Sprint 21); predicted score (Sprint 17).
