# Sprint 20 — Exact exam screens, five exam-day rehearsals, calm routine, JEE Main track, doubts to lecturers

Status: **start review posted 25 Dec 2026**. Srini's standing instruction ("continue with sprint 20, proceed one after other automatically", 25 Dec 2026) covers building on these recommendations. Anything that costs money still needs a yes.

## Start-of-sprint review

### Requirement
From the sprint plan (S20, Scale), with the agreements of 25 Dec 2026:
- **The exact NTA computer-test screen for mocks**, five exam-day rehearsals, and a breathing routine with a first-10-minutes plan.
- **JEE Main track:** Maths pipeline, numerical answers, JEE Main mock layout.
- **Doubt escalation to lecturers.**
- **Carried from S19:** video solutions for past-paper questions.

### What the leaders do (checked 25 Dec 2026)
- **NTA itself:**
  - **NEET UG is not a computer test.** It is pen-and-paper with an OMR sheet, in one shift from 2:00 to 5:00 PM (the June 2026 re-exam ran to 5:15 PM). The gate closes at 1:30 PM.
  - **JEE Main is a computer-based test (CBT).** The timer runs on the server, top right. Clicking a palette number does not save the answer; Save & Next saves it; Mark for Review flags it. NTA publishes a sample mock on nta.ac.in. The keyboard is disabled and answers are given with the mouse.
- **PW and the test-series sites** publish CBT tips (palette colours, Save & Next versus Mark for Review). Vedantu's JEE Main mocks copy NTA's general instructions and palette legend (Answered, Not Answered, Not Visited, To be reviewed, Answered & Marked for Review).
- **Allen and Aakash** run All-India test series at fixed times, mostly at their own centres or online.

### Their gaps
- **Copies of the CBT are close but not exact:** buttons, palette shapes and the language view differ, so the first real screen still surprises the student. Most "NEET mocks" are on a screen, although NEET is pen-and-paper.
- **Rehearsals are just more mocks:** nothing practises the whole day (reporting time, gate closing, the 2 PM start, a water and food plan, what to do in the first 10 minutes).
- **Exam nerves are left to the student:** no breathing routine and no plan for the opening minutes.
- **A doubt that the app cannot settle goes to an anonymous expert,** never to the student's own college lecturer.
- **Past-paper solutions are PDFs or long recorded videos.**

### Our recommendations
| For whom | What we build |
| --- | --- |
| JEE students | **The exact NTA CBT screen (20A).** All seven NTA buttons: Save & Next, Save & Mark for Review, Clear Response, Mark for Review & Next, Back, Next, Submit. The palette on the right with NTA's shapes and colours, the countdown timer top right, the candidate name and roll-number strip, and the question-paper language view (English / Hindi for JEE Main, as NTA offers). The general instructions page, then the paper-specific page. "Practise with the mouse": on a laptop the keyboard is ignored, as in the hall. One shared exam component, driven by the exam's blueprint, so every exam gets it without one-off screens |
| NEET students | **NEET stays pen-and-paper (20A).** NEET mocks and rehearsals use MVA's OMR mode (printed paper and OMR sheet, scored with the phone camera; built in S14), with NEET's timing. The CBT screen is offered for NEET only as "practise on screen" |
| Students | **Five exam-day rehearsals (20B).** Planned in the last eight weeks before the student's exam:<br>- at the real time (NEET 2:00–5:00 PM; JEE Main in its shift)<br>- each a full paper in the real format (OMR for NEET, CBT for JEE)<br>- the whole day practised: wake time, meals, reporting and gate times, the kit list<br>- a short debrief after each one: time per section, the first 10 minutes, where marks leaked<br><br>Each rehearsal builds on the last one's debrief |
| Students | **Calm routine and first-10-minutes plan (20B).** A two-minute guided breathing screen (box breathing, animated in brand colours, with a voice) before every mock and rehearsal and on exam morning. The first-10-minutes plan is the student's own: which section first, the skip rule (more than 2 minutes means mark and move on), and a quick scan for easy marks. It is practised in every rehearsal and printed on the exam-day checklist |
| JEE students | **JEE Main track (20C).** A demo Maths chapter in the full pack shape with Bhaskara. Numerical-answer questions with the on-screen keypad and tolerance. The JEE Main mock checked against NTA's layout (Physics, Chemistry, Maths; MCQ plus numerical sections). Template variants for numerical questions |
| Students | **Past-paper video solutions (20C).** Every tagged past question can get a short solve-with-me board video (made with the 18B chunk engine), shown from the past-paper library and after a mock |
| Students, lecturers | **Doubts to the student's own lecturer (20D).** When the AI teacher is unsure, or the student is not satisfied, a student in a college batch can send the doubt to that batch's subject lecturer. The lecturer answers in the portal, and the student sees the lecturer's name on the answer. Unanswered doubts go to MVA experts after 24 hours. Wellbeing data is never shared |

### Learning lens
- Rehearsals train the hardest scenario of all, the real day, including nerves, timing and the paper's toughest questions under pressure.
- JEE students learn numerical-answer questions and the Save versus Mark-for-Review habits that cost marks.
- Past-paper video solutions show exactly how real exam questions are solved, question type by question type.
- Still to come: JEE Advanced formats (S21); counselling and certificates (S22).

### Learner promises
- **Adaptive toughness:** rehearsal papers follow the readiness-based level mix up to L5 for NEET and L7 for JEE. Each debrief sets the focus for the next rehearsal.
- **Cheering:** after every rehearsal Gargi names what went better than last time, and a tough rehearsal gets a calm plan, never blame.
- **Morning and night tips:** the night before a rehearsal there is a kit and sleep reminder. On rehearsal morning, the breathing routine and the first-10-minutes plan.

### Proposed sub-sprints
- **20A** The exact NTA CBT screen (JEE) and NEET's pen-and-paper path
- **20B** Five exam-day rehearsals, breathing routine, first-10-minutes plan
- **20C** JEE Main track (Maths demo chapter, numerical answers, layout check) and past-paper video solutions
- **20D** Doubt escalation to the student's own lecturer
- **20E** End review with learner walkthrough and gap scorecard

## Progress — Sprint 20A (the exact NTA CBT screen)

- **NTA's seven buttons, in NTA's order and colours:**
  - Save & Next (green)
  - Save & Mark for Review (orange)
  - Clear Response
  - Mark for Review & Next (blue)
  - « Back and Next »
  - Submit
- **NTA's rules:**
  - Back, Next and the palette move without saving.
  - Mark for Review & Next only marks; an answer that was not saved is not kept.
  - Save & Mark for Review saves and marks, and the answer is still evaluated.
  - Clear Response removes the saved answer.
- **Candidate strip and instructions.** The strip under the paper title shows the question number, the candidate's name, the MVA roll number and the paper language. The instructions page now explains each button exactly as NTA does.
- **Unchanged:** the palette (NTA's five states), the timer top right and the on-screen keypad for numerical answers (S14).
- **NEET stays pen-and-paper.** NEET rehearsals use OMR mode (20B). The screen is shared by every exam, driven by its blueprint.
- **Not yet:**
  - NTA's separate second instructions page (paper-specific marking), because the paper is built only when the clock starts. The marking line shows on every question instead.
  - Hindi question view: it waits for Hindi or Kannada question text (S24).
- Checks: app types, lint and tests pass.

## Progress — Sprint 20A follow-up (Srini, 25 Dec 2026: Ask at the top, coach first, video on a phone)

- **Ask at the top.** The floating Ask Mayura button is gone (it covered content). Every tab now shows "Ask" at the top right, Today beside the logo. Lessons have "Ask" at the top that opens a sheet to ask that lesson's AI teacher about the scene on screen.
- **Coach first (new guardrail, in CLAUDE.md).** When a student asks for the answer to a problem, Mayura and the lesson teachers coach in stages:
  - first, ask what they tried and which answer they think and why, with a small hint for the first step
  - then confirm what is right, point to the wrong step and give only the next step
  - the full worked solution and the trap come only after the student has tried
  - concept questions are answered directly, and scored test questions in progress are declined

  The response carries the stage (ask, guide, solution, direct). The last four turns are sent so the teacher remembers the attempt. Tests: `test_coaching.py`.
- **A phone-first lesson player.** Under the scene:
  - a big play/pause button
  - a progress bar you can tap to jump, with the time
  - 0.8× pace
  - captions (CC) shown on the scene

  The stage is shorter, so the controls sit above the fold. "Touch and drag to turn" shows only on scenes with 3D models or rays (carried from S18).
- Checks: PHP, AI (83) and app suites pass; lint and types clean.

## Sources
- NEET UG 2026 mode and timing: https://cdnbbsr.s3waas.gov.in/s37bc1ec1d9c3426357e69acd5bf320061/uploads/2026/05/20260502723960769.pdf, https://www.pw.live/neet/exams/neet-2026-exam-date-and-shift-timing-details, https://www.pw.live/news/neet-ug-re-exam-2026-timing, https://www.shiksha.com/news/medicine-health-sciences-neet-ug-2026-live-updates-exam-timings-dress-code-permissible-prohibited-items-guidelines-by-nta-blogId-228849
- NTA CBT instructions: https://assets.collegedunia.com/public/image/CUET_UG_2025_CBT_Guidelines_d56f5fd7786f3ac86475a8e3da67c03b.pdf, https://www.collegedekho.com/amp/articles/jee-main-online-test-instructions-cbt-process-guidelines/, https://careers360.com/question-if-i-click-on-an-option-in-jee-main-but-donot-click-on-save-and-next-is-the-answer-still-counted-in-the-final-score-in-jee-mains
- CBT tips and copies: https://www.pw.live/iit-jee/exams/jee-main-2026-online-exam-tips, https://www.vedantu.com/test/PUBLIC/5dbd807c59ea005224cca97e

## Progress — Sprint 20B (rehearsals, breathing, first-10-minutes plan)

- **Five rehearsals** (`Rehearsals` service, `rehearsals` table): planned from HQ's approved exam date at 8, 6, 4, 2 and 1 weeks before, on the exam's weekday. Slots already past are left out; a moved date re-plans the ones not yet taken. NEET rehearsals are on paper with the OMR sheet; JEE ones on screen (JEE Main: the student's shift).
- **The whole day:** wake, breathing, meal, leave, reach (gates close at the reporting time), paper start and end, timed from the approved exam and reporting times.
- **Debrief after each paper:** marks by section (and minutes on screen), marks lost to wrong answers, blanks, questions over the skip rule, the student's own word on the first 10 minutes. One focus for next time; Gargi names what improved (marks or fewer wrong answers), a tough one gets a calm plan, never blame.
- **First-10-minutes plan** (saved on the profile): section order, skip rule (1–4 min, default 2), quick scan for easy marks, JEE shift. Printed on the exam-day sheet (signed PDF with the day plan and HQ's approved kit list).
- **Box breathing** (in 4, hold 4, out 4, hold 4; two minutes, gold dot round a teal box, voice on or off, reduce-motion respected): before every rehearsal and from the mock instructions page; `/calm` screen.
- **Tips:** the night before a rehearsal, kit and sleep; the morning of it, breathing and the plan.
- Screens: `walkthroughs/sprint-20/b-rehearsals.png`, `b-calm.png`. Checks: backend 397 tests, app types, lint and tests pass.

## Progress — colourful scenes (Srini, 25 Dec 2026, #102)

- Deep-ink to teal stage instead of pale grey (older scenes mapped automatically). Thick coloured ray lines, bold white labels, graphs on dark panels, slides with a teal header, boards and equations framed in gold. Every colour passes WCAG AA on the stage (unit test). Each lesson chunk has its own accent. Before and after: `docs/design/lesson-colour-before-after.png`.

## Progress — Sprint 20C (JEE Main track and past-paper video solutions)

- **JEE Main layout checked against NTA's current pattern:** 75 questions, Physics, Chemistry and Mathematics each with 20 MCQs (Section A) and 5 numerical-value questions (Section B), all compulsory, +4 / −1 in both sections, 3 hours. The blueprint already matched; no change needed.
- **Demo Maths chapter with Bhaskara** (Quadratic equations: roots and coefficients): 11 choice questions with the tempting reason behind every wrong option, and 6 numerical-answer questions, across all seven levels (L7: discriminant, f(k) and the vertex together), plus the full topic pack. Numerical answers use the on-screen keypad and the question's tolerance (checked in the test).
- **Template variants for numerical questions** already come from the question templates (Sprint 17, fresh papers); the Maths chapter's numerical patterns are ready to be made into templates in HQ.
- **Past-paper video solutions:**
  - HQ → past paper → "Write MVA solutions": MVA writes its own worked solution for every tagged question with NTA's key (never a coaching solution). A solution whose last line does not match the key waits for HQ, who can fix and approve it.
  - Students: each chapter lists its real past questions (exam, year, number). They try a question, reveal NTA's key, and watch it solved: the question, the working line by line on the board, then the trap. Each video carries the AI note.
  - After any test: "Watch it solved" on every reviewed question. The trap shown is the reason the student's own wrong choice looked right.
  - No AI cost to play: the board video is built from the solution steps.
- Screens: `walkthroughs/sprint-20/c-past-questions.png`, `c-solve-video-question.png`, `c-solve-video-board.png`. Checks: backend 399 tests, AI service, app types, lint and tests pass.

## Progress — Sprint 20D (doubts to the student's own lecturer)

- When the AI teacher is unsure, or the student says its answer did not help, a student in a college batch reaches that batch's lecturer for the subject first (Botany and Zoology count as Biology).
- The lecturer sees the doubt in the faculty portal (Student doubts, with a banner on the batch page), with the student's first name and the AI's answer, and replies. The student sees "Your lecturer, <name>" on the answer.
- Not answered in 24 hours, or no lecturer for the subject, or no batch: MVA's subject experts answer (experts never see names). A lecturer can still answer after the 24 hours.
- The student sees where the doubt is: with their lecturer, or with an expert.
- Only study doubts are routed. Wellbeing messages stay private and never reach lecturers, partners or experts (tested).
- Checks: backend 401 tests, portal types and lint, app types, lint and tests pass.
