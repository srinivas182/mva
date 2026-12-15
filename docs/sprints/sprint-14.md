# Sprint 14 — OMR mode, laptop and web mocks, Mayura Exam Day, exam-day checklist

Status: **complete 15 Dec 2026** (14A–14D merged; end review below). Start review **approved 15 Dec 2026** ("proceed with ur recommendations"): the computer screen and lab mode are the main work and OMR stays for college paper tests and in case NTA stays on paper; OMR sheets are read on the server from a phone photo; Mayura Exam Day once a month at the real exam time, no rank; the checklist is drafted from NTA bulletins and approved by HQ each year.

## Start-of-sprint review

### Requirement
From the sprint plan (S14, Pilot):
1. OMR mode with camera scoring.
2. Laptop and web mocks.
3. Mayura Exam Day.
4. Exam-day checklist.

Already in place: the NTA computer-based screen on phone and web with all five palette states, timer and exact marking (Sprint 6); chapter, weekly, mini and full mocks from one blueprint, with instant analysis (Sprint 6); batch tests in a time window set by lecturers (Sprint 10); morning and night tips (Sprint 7); light days and wind-down tips before tests (Sprint 12).

### The exams now (checked 15 Dec 2026)
- **NEET UG 2027 is expected to be computer-based.** The Education Minister announced it on 15 May 2026 and NTA told the Supreme Court on 29 May 2026; reports say it may run over at least six days at 1,000+ centres. But as of 28 Oct 2026 NTA had not notified the mode in an information bulletin. Sources: Unacademy, Dinamalar, Daily Pioneer, Collegedunia.
- **JEE Main** numerical answers are entered with the mouse on an on-screen numeric keypad; the physical keyboard is not used. NTA clarified that no calculator, virtual or physical, is allowed in JEE Main 2026. Sources: NTA instructions (via Careers360), CollegeDekho.
- **NTA's free practice:** the NTA Abhyas / ExamPrepKaro app offers CBT-style mocks. Source: PW, Medical Dialogues.

### What the leaders do
- **Allen:** posts pen-and-paper test papers home with practice OMR sheets that the student marks themself; embeds computer-based tests with pen-and-paper tests for JEE. Source: Allen DLP pages.
- **PW:** runs offline CBT "Real Test" series at centres and posts 10–15 papers with OMR sheets home (Rankers Kit); centre tests are read with OMR software; sends NEET 2027 students to Vidyapeeth centres for CBT-style mocks. Sources: pw.live, PW process documents.
- **Aakash:** AIATS NEET 2027 series with "real CBT exam practice"; ANTHE offered offline with OMR. Source: aakash.ac.in.
- **Unacademy:** NEET UG 2027 offline CBT series (11 offline tests at centres plus 13 online proctored). Source: unacademy.com.
- **Everyone** publishes advice that rural students with little computer exposure need CBT practice early; PW lists reading long Biology passages on screen and staying calm during technical delays as the hard parts. Sources: Allen, PW.

### Their gaps
- **Real exam practice happens at city centres.** A rural student without a nearby centre gets either a phone mock (touch, not mouse) or home OMR sheets they mark by hand.
- **Home OMR sheets are marked by hand,** so bubbling mistakes (wrong row, two marks, faint marks) are never caught.
- **Phone mocks are not the real screen:** typing numbers on a phone keyboard is not the NTA mouse-and-keypad routine, and a phone shows less of a long passage than a monitor.
- **Exam day itself is left to a PDF of rules:** documents, reporting time, dress code, travel and the last week's routine are not part of the preparation.
- **Mocks end in a rank,** which our guardrails rule out.

### Our recommendations
| For | What we build |
| --- | --- |
| Students on a laptop or college computer | **The NTA screen, faithful on a computer:** the instructions screen and candidate-details screen before the start, mouse and keyboard navigation, the on-screen numeric keypad for numerical answers (typing turned off, as in the hall), the timer where NTA puts it, Save & Next and Mark for Review exactly as NTA defines them, and a short "first time on a computer?" practice round (mouse, scrolling a long passage, the keypad) |
| Colleges with a computer lab | **Lab mode:** a lecturer starts a mock for the whole batch in the lab with one code; everyone starts together; results go into each student's analysis and the faculty portal |
| Students and colleges with paper tests | **OMR mode:** a printable MVA answer sheet (NEET 180, JEE Main 75, and chapter tests) with corner marks and a QR code; the student, or the lecturer for a whole class, photographs it with the phone; the AI service reads the bubbles; doubtful bubbles (two marks, faint marks, stray marks) are shown for a yes/no; the result joins the same analysis as an online test, plus "bubbling mistakes" |
| Every student | **Mayura Exam Day:** a full mock once a month at the real exam's time (NEET 2:00–5:00 pm IST; JEE Main by shift), on phone, computer or paper, with the real paper's balance of levels. No rank: a personal readiness report (marks, time by section, questions left, accuracy late in the paper, palette or bubbling mistakes) and, for colleges, group totals |
| Every student | **Exam-day checklist and the last seven days:** documents, reporting time, dress code, what to carry, travel to the centre, sleep and food; Gargi's last-week plan (revision only, no new chapters) with reminders; HQ edits the checklist from NTA's bulletin each year |

### Learning lens
- **The exam itself is a skill to train:** time per section, when to leave a question, using Mark for Review well (PW notes that marking too many is a common mistake), typing a numerical answer on the keypad, reading long Biology passages on screen, and bubbling cleanly on paper.
- **Every question type in the exam's own setting:** mocks carry every format the paper has (single answer, numerical, and the NEET statement and assertion types), at the real paper's mix of levels.
- **Mistakes that are not about knowledge get caught:** wrong-row bubbling, double marks, unsaved answers and running out of time show up in the readiness report as their own kind of lost marks, with one fix each.
- **Not covered here:** JEE Advanced paper layouts and partial marking (Sprint 21); predicted score and readiness from item calibration (Sprint 17).

### Learner promises
- **Adaptive toughness:** chapter-level OMR and lab tests use the student's ladder level; Exam Day uses the real paper's mix, so the student sees where they stand without the paper bending to them.
- **Cheering:** after a hard Exam Day, Gargi says it is a practice day, not a verdict, and names one thing that went well; a missed Exam Day gets a kind reminder of the next one, never a warning.
- **Tips:** the week before an Exam Day and the real exam, night tips cover exam technique: the palette, bubbling, time checkpoints and the traps of that student's weakest chapters.

### Proposed sub-sprints
- **14A** The NTA screen on a computer (instructions and candidate screens, keypad, keyboard and mouse, first-time practice round); lab mode.
- **14B** OMR mode: printable sheets, camera scoring in the AI service, doubtful bubbles, bulk scanning for lecturers, analysis with bubbling mistakes.
- **14C** Mayura Exam Day: monthly schedule at real exam times, start window, readiness report, college totals.
- **14D** Exam-day checklist and the last seven days with Gargi; HQ-editable from NTA's bulletin.
- **14E** End review.

### Questions for Srini
1. **Weight between CBT and OMR:** NEET 2027 is expected to be computer-based but not yet notified. Make the computer screen and lab mode the main work, and keep OMR for college paper tests and in case NTA stays on paper (recommended)?
2. **OMR scoring:** our own printable sheet, read on the server from a phone photo (works for a student alone and a lecturer scanning a class; needs a connection, and photos wait on the phone until there is one) (recommended), or reading on the phone itself (works offline, much heavier app)?
3. **Mayura Exam Day:** once a month at the real exam time, no rank, readiness report and college totals (recommended), or every fortnight?
4. **Checklist content:** we draft it from the current NTA bulletins and HQ approves it each year (recommended)?

## Sources
- Unacademy, NEET 2027 CBT mode: https://unacademy.com/content/neet-ug/neet-2027-cbt-mode-exam-pattern/
- Dinamalar, NTA tells Supreme Court: https://www.dinamalar.com/news/kalvimalar-news-en/neet-ug-to-shift-to-computer-based-format-from-2027-nta-tells-sc/60038
- Daily Pioneer, six days, 1,000+ centres: https://dailypioneer.com/news/neet-ug-2027-to-be-held-as-computer-based-test-over-6-days-across-1000-centres
- Collegedunia, not notified as of 28 Oct 2026: https://collegedunia.com/articles/e-457-neet-2027-cbt-decision-expected-soon
- Careers360, JEE Main numeric keypad instruction: https://news.careers360.com/jee-main-question-paper-2025-nta-solution-pcm-pyq-instructions-attempt-physics-chemistry-maths-btech-shift-1-2-january-exams
- CollegeDekho, no calculator in JEE Main 2026: https://www.collegedekho.com/amp/news/jee-main-2026-virtual-calculator-nta-issues-clarification-73438/
- PW, NTA ExamPrepKaro: https://www.pw.live/neet/exams/nta-neet-mock-test-2027
- Allen DLP test series: https://dlp.allen.ac.in/common/about-test-series.asp
- PW test series: https://pw.live/neet/test-series
- PW, NEET CBT mode: https://www.pw.live/vp-blogs/exams/neet-cbt-mode
- PW, JEE Main online exam tips: https://www.pw.live/iit-jee/exams/jee-main-2026-online-exam-tips
- Aakash, CBT test series: https://www.aakash.ac.in/blog/neet-test-series-with-real-cbt-exam-experience/
- Unacademy offline CBT series: https://unacademy.com/store/test-series/neet-ug-2027-offline-cbt-11-offline-tests-13-online-proctored-tests/RXHHKRAX
- Allen, CBT mode advice: https://allen.in/neet/exam-pattern-revised-to-cbt-mode

## Progress — Sprint 14A (15 Dec 2026)

| Item | Where | Verified by |
| --- | --- | --- |
| Instructions screen before a full or mini mock, as in the hall: the clock starts only after "I am ready to begin" | app `exam.tsx` | `npx tsc`; web build check |
| On-screen numeric keypad for numerical answers (typing off), as in JEE Main | `NumericKeypad`, `lib/keypad.ts` | app test "the on-screen keypad builds numbers like the NTA keypad" |
| On a computer (wide screen) the palette stays on the right, like NTA; on a phone it opens with the grid button | `exam.tsx` | web build check |
| "First time on a computer?": a 10-minute practice round on the real screen (mouse, long passage, palette, Mark for Review, keypad); never saved | `examState.tourPaper`, Tests screen | app test "the practice round …" |
| Lab mode: the lecturer runs a chapter test, mini mock or full mock in the college lab; students join with a 6-letter code, wait, start when the lecturer presses Start and finish together; outsiders cannot join | faculty batch and test pages; app `lab.tsx`; `BatchTests::createLab/startLab/joinLab` | `LabModeTest` (2 tests) |

Tests: backend 287 passed; app 31 passed.

## Progress — Sprint 14B (15 Dec 2026)

| Item | Where | Verified by |
| --- | --- | --- |
| The MVA answer sheet: one A4 layout, up to 180 questions × 4 bubbles like NEET, four corner squares, an orientation mark and a coded strip (20-bit code + check) so a photo finds its student and paper | AI service `app/omr.py`, `/v1/omr/sheets` | `test_omr.py` |
| Reading a phone photo: finds and straightens the sheet (tilt, perspective, shadow, upside down), reads the code and every bubble against the photo's own empty bubbles; two marks and faint marks come back as doubts, never guessed; unusable photos are explained in plain words | `/v1/omr/read` | `test_omr.py` (synthetic photos: tilted, shadowed, JPEG, upside down) |
| A student's own paper test: printable question paper and answer sheet (signed links), photograph, check doubts and type numerical answers, confirm → marked with the same analysis plus bubbling slips | API `/paper-tests`; app `paper.tsx`; result screen | `PaperTestsTest::test_a_student_prints_…` |
| A class paper test: one shared paper, a named answer sheet per student; the lecturer photographs many sheets at once, each matched by its code; checks doubts; each student gets their result; another test's sheet is refused | faculty batch and test pages | `PaperTestsTest::test_a_lecturer_prints_…` |

Tests: backend 289 passed; AI service 69 passed, 1 skipped; app 31 passed.

## Progress — Sprint 14C (15 Dec 2026)

| Item | Where | Verified by |
| --- | --- | --- |
| Mayura Exam Day scheduled automatically: the first Sunday of each month, three months ahead, at the real exam time (NEET 2:00 pm, JEE Main 9:00 am IST); HQ can add, cancel and refill | `ExamDays::schedule`, `mva:exam-days` (03:30 IST), HQ → Exam Day | `ExamDaysTest` |
| Start window (30 minutes by default); everyone finishes at the same time; on screen (phone or computer, with the instructions first) or on paper with the OMR sheet | API `/exam-days`, app `ExamDayCard` on Today (3 days ahead) and Tests | `ExamDaysTest` |
| Readiness report on every mock and mini mock: time by subject, accuracy early vs late, marked-for-review left blank, blanks, bubbling slips, one fix each, and what went well; "a practice day, not a verdict" for Exam Day; never a rank | `Tests::readiness`, result screen | `ExamDaysTest` |
| Gargi's tips: the night before, the morning of, and that night (a kind word if taken, the next date if missed) | `Tips`, `lang/en/exam_day.php` | `ExamDaysTest` |
| Colleges see their batch's totals for the latest Exam Day (how many sat it, score bands, the most common fixes), never names | faculty batch page | `ExamDaysTest` |

Tests: backend 291 passed; app 31 passed.

## Progress — Sprint 14D (15 Dec 2026)

| Item | Where | Verified by |
| --- | --- | --- |
| Real exam date and exam-day checklist per exam. The first draft is a summary of NTA's 2026 bulletins and admit-card instructions (NEET UG, JEE Main): documents, what to wear, what to carry, what to leave at home, reporting and timing, the days before. HQ checks each line against the new bulletin and approves it every year; students see nothing until then. Saving edits only changes the draft; approval and edits are audited | `config/exam_checklist.php`, `ExamChecklist`, HQ → Exam checklist | `ExamChecklistTest` |
| Countdown on Today once the date is approved; checklist screen with ticks that are saved. A changed instruction comes back unticked so it is read again | app `CountdownCard`, `/checklist`; API `/exam-checklist` | `ExamChecklistTest` |
| Final seven days, revision only. Planned lessons and chapters never started are removed. Each day gets 15-minute recaps of chapters already learnt (weakest first), two practice papers (5 and 3 days before) to sit at the real exam time, a light day before with the "Get ready" checklist task, and nothing on the exam day | `Planner::finalWeek` | `ExamChecklistTest` |
| Gargi in the final week: a morning line every day; the eve (lay out admit card, ID, photo; sleep early); the exam morning (eat light, reach before the reporting time, skip and come back); the night after (rest) | `Tips`, `lang/en/final_week.php` | `ExamChecklistTest` |

Sources for the draft: NTA's NEET (UG) 2026 and JEE (Main) 2026 bulletins, as summarised by Careers360, Physics Wallah and Collegedunia (May and March 2026). HQ must confirm them against the official PDFs each year before approving.

Tests: backend 293 passed; app 31 passed.

## End-of-sprint review (15 Dec 2026)

### Requirements status
| Requirement and agreed addition | Status |
| --- | --- |
| The NTA screen on a computer: instructions screen before the clock starts, on-screen numeric keypad (typing off), palette on the right on a wide screen, keyboard and mouse | Built (14A). A separate candidate-details screen is not built; the student's name already shows on the exam screen |
| "First time on a computer?" practice round (mouse, long passage, palette, Mark for Review, keypad), never saved | Built (14A) |
| Lab mode: one code, the lecturer starts it, everyone finishes together; results go to each student and the faculty portal | Built (14A) |
| Computer screen and lab mode as the main work; OMR for college paper tests and in case NTA stays on paper (decision 1) | Followed |
| OMR mode: printable MVA sheet, read on the server from a phone photo (decision 2); doubtful bubbles confirmed, never guessed; bulk class scanning; bubbling slips in the analysis | Built (14B). Tested on synthetic photos only: a field test with real phones and printers is needed before launch. The sheet uses a coded strip instead of a QR code (same job, easier to read from a tilted photo) |
| Mayura Exam Day once a month at the real exam time, no rank (decision 3); on screen or on paper; start window, same finish for everyone; readiness report; college totals | Built (14C). JEE Main days use the 9:00 am shift only |
| Readiness report on every mock: time by subject, accuracy early vs late, marked-but-blank, blanks, bubbling slips, one fix each, what went well | Built (14C) |
| Exam-day checklist drafted from NTA bulletins, approved by HQ each year (decision 4); countdown; saved ticks | Built (14D). The draft comes from coaching-site summaries of the 2026 bulletins; HQ must check it against NTA's PDF before approving. JEE Advanced has no draft yet (Sprint 21) |
| The last seven days: revision only, recaps, practice papers at exam time, light day before, nothing on the day; Gargi's lines | Built (14D). The practice papers are timed like a weekly test, not a full paper; the student is asked to sit them at the exam time |

### Where MVA stands against the leaders
| Leaders | MVA after Sprint 14 |
| --- | --- |
| PW, Unacademy, Aakash: CBT practice at city centres | The same NTA routine (instructions, keypad, palette, mouse) on any laptop or in the student's own college lab, with a first-time practice round |
| Allen, PW: paper tests and OMR sheets at home, marked by hand | A phone photo marks the sheet; double and faint marks are flagged, and bubbling slips are reported as lost marks with a fix |
| All-India mocks end in a rank | Mayura Exam Day: the real time, the real paper's balance, everyone finishing together; a readiness report and a kind word instead of a rank; colleges see totals, never names |
| Exam-day rules sit in a PDF | An approved checklist the student ticks, a countdown on Today, and a final week the plan turns into revision with Gargi's lines each morning and night |

### Learning lens
- **The exam itself is trained:** time per subject, late-paper accuracy, Mark for Review left blank, keypad entry and clean bubbling are each measured and come back with one fix.
- **Every question type in the exam's own setting:** mocks, lab tests, paper tests and Exam Day all use the same blueprint, so every format of the paper shows up in the real layout.
- **Mistakes that are not about knowledge get caught:** bubbling slips, unanswered marked questions and running out of time are their own lines in the report.
- **Still open:** JEE Advanced paper layouts and partial marking (Sprint 21); predicted score from item calibration (Sprint 17); tips on time checkpoints drawn from each student's own Exam Day report (the report has the data; the tips use it from Sprint 17).

### Learner promises
- **Adaptive toughness:** lab and paper chapter tests use the student's ladder level; Exam Day uses the real paper's mix so the student sees where they stand.
- **Cheering:** after Exam Day, "a practice day, not a verdict" with one thing that went well; a missed Exam Day gets the next date, never a warning; the night after the real exam says rest.
- **Tips:** Exam Day eve, morning and night; every morning and night of the final week; the exam morning (eat light, reach before the reporting time, skip and come back).

### Still open (not blocking)
- Field test of OMR reading with real phones and printed sheets.
- HQ to check the checklist against NTA's 2027 bulletins when they come out, set the dates and approve.
- JEE Main afternoon shift for Exam Day; JEE Advanced checklist (Sprint 21).
