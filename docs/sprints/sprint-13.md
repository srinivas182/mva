# Sprint 13 — Contributors, AI quality report, approval and automatic production; sync; feedback loops

Status: **complete, 15 Dec 2026** (PRs #56 13A–C, #57 13D, and this end review). Approved 15 Dec 2026 ("continue one after other to finish sprint 13"): all four recommendations taken — contributors are MVA subject experts and partner college lecturers; credit plus an optional honorarium set in HQ; questions go live after the checks (lesson and video builds wait for Build); likely-copied items go back to the contributor to confirm before HQ decides.

## Start-of-sprint review

### Requirement
From the sprint plan (S13):
1. **Contributor uploads:** teachers and experts send questions, notes, past papers with keys, diagrams and 3D models.
2. **AI quality report** on every upload.
3. **HQ approval, then automatic production:** an approved upload flows into the bank, lessons and scenes without hand work.
4. **Sync:** fixes and new content reach students' phones, including offline packs.
5. **Feedback loops, including 3D reports:** what students report and do flows back to whoever can fix it.

Already in place: student "Report a problem" with auto-pause after 3 reports (Sprint 5E); automatic checks and open publishing (Sprint 5E); generation per pattern and level (Sprint 1); model checks and scene builder (Sprint 2); offline practice packs with a version and an expiry (Sprint 5).

### What the leaders do (checked 15 Dec 2026)
- **Unacademy:** educators apply, upload documents and a demo class, and are reviewed before they teach; content is licensed to Unacademy. After a 2021 controversy over an affiliate's video it promised an open reporting process for complaints about educators or content. Sources: Unacademy educator pages and guidelines; Inc42.
- **Physics Wallah:** PW Pi's "AI Quiz" turns any lecture link into auto-generated questions; PW's AI Guru reports more than 100 million questions solved; PW is building its own small language models for Physics, Chemistry, Maths and Biology; PW Books adds AI explanations and past-year questions. Sources: pw.live; Business Today (1 June 2026); Hindustan Times.
- **Allen, Aakash:** content made in-house by their faculty; no public route for outside teachers to contribute.
- **The exam body itself gets keys wrong:** the Coaching Federation of India flagged 17 errors in the JEE Main 2026 session 1 answer key; NEET and JEE keys are challenged every year at ₹200 a question. Sources: Careers360; ThePrint.

### Their gaps
- **Contribution is a hiring funnel, not a content pipeline.** A good rural lecturer with 200 strong questions has no way in unless they become a full-time "educator".
- **AI generates, but quality is not shown.** Auto-generated quizzes appear with no visible check of the answer, the syllabus fit or whether a question is copied from another institute's module.
- **Reports go nowhere visible.** Students who report an error rarely hear back, and contributors never learn which of their items confused students.
- **3D and visuals are judged by eye, from a still.** A report like "looks wrong" doesn't say from which angle or at which moment.
- **Offline copies go stale.** A fixed or withdrawn item can stay on a phone until the next full download.

### Our recommendations
| For | What we build |
| --- | --- |
| Contributors (lecturers, subject experts, invited teachers) | A contributor portal: upload questions one by one or in bulk (Word, PDF, photo of a handwritten sheet, CSV), notes, past papers with keys, diagrams and 3D models. Each upload is split into items and tagged to unit, topic, pattern and level automatically; the contributor confirms |
| Contributors | A **"wanted" board** built from the coverage gaps: "Thermodynamics, assertion–reason, level 4: 6 needed". Uploads that fill a gap jump the queue |
| HQ and experts | An **AI quality report** per item: two independent solves agree with the key; syllabus fit; near-duplicate of our bank and past papers; "looks copied" from known coaching material; every wrong option has a reason; diagram readable; reading level (advice only, never a failed check) |
| HQ | One approval screen: report, item, fix in place, approve or send back with a note. Approved items go straight into **automatic production**: hints, worked solution, "why not B?", level, flashcard and examiner-card lines, all through the same checks as generated content. Lesson and video builds that cost money wait for an HQ "Build" button |
| Contributors | Credit on every approved item (name shown to HQ and experts; optional public credit), a contributor page with what was approved, how students did, and what was reported and fixed. Honorarium per approved item, set in HQ (optional) |
| Students | **Sync:** on every connection the app asks "what changed since my pack version?" and swaps fixed items, removes hidden ones and adds new ones in the offline pack, without a full re-download |
| Students, HQ | **3D reports with the view:** "3D looks wrong" sends the camera angle, the moment in the scene and a small snapshot, so the expert sees exactly what the student saw |
| Contributors, HQ | **Feedback loops:** reports and simple answer signals (almost everyone picks the same wrong option; nobody needs a hint at level 5) go to the item's contributor and the expert queue; full item calibration stays in Sprint 17 |
| Students | "A problem you reported is fixed" (Sprint 5E) now also says how many students the fix reached |

### Learning lens
- **More of every question type, from people who know the exam:** the wanted board steers contributors to the patterns and levels that are thin, so students meet every kind of question (assertion–reason, statement I/II, numerical, multiple correct) at every level, not only what the AI found easy to write.
- **Real classroom traps:** lecturers' questions carry the mistakes they see every year; their "why not B?" notes go into practice, flashcards and night tips.
- **Visuals that teach correctly:** 3D reports with the exact view mean wrong anatomy or a wrong ray diagram is fixed quickly, so students don't learn a wrong picture.
- **Offline students are not left behind:** sync means a fixed question is fixed on the phone too.
- **Not covered here:** paragraph and matrix-match formats (Sprint 21); full item calibration and predicted score (Sprint 17).

### Learner promises
- **Adaptive toughness:** contributed questions enter the L1–L5 ladder at the level the quality report estimates, and the level is corrected as students answer.
- **Cheering:** a student whose report led to a fix hears that it helped others too; nothing about another student's marks.
- **Tips:** contributors' traps (approved) feed the morning and night tips for that chapter.

### Proposed sub-sprints
- **13A** Contributor role and portal; uploads and splitting into items; wanted board.
- **13B** AI quality report (AI service) and the HQ approval screen.
- **13C** Automatic production after approval; credits and optional honorarium; contributor page.
- **13D** Sync of changes into offline packs; 3D reports with the view; feedback loops to contributors.
- **13E** End review.

### Questions for Srini
1. **Who can contribute at launch:** partner college lecturers and MVA subject experts only (recommended), or any teacher who applies and is checked?
2. **Reward:** credit plus an optional per-item honorarium set in HQ (recommended), or credit only?
3. **Automatic production:** questions go live after the checks, as with open publishing; lesson and video builds wait for an HQ "Build" button because they cost money (recommended). Agree?
4. **Copied material:** reject anything that the AI flags as likely copied from a coaching institute's module unless the contributor confirms it is their own (recommended)?

## Progress — Sprint 13A–C (15 Dec 2026)

| Item | Where | Verified by |
| --- | --- | --- |
| Contributor portal for subject experts and partner college lecturers (lecturers can be switched off in HQ); paused contributors cannot upload | `/contribute` | `ContributionsTest::test_past_paper_and_rules_and_pausing` |
| Uploads: paste, Word, PDF, CSV, photo (questions); notes; past papers with key; 3D models (.glb). Sheets split exactly as written; the AI never invents an answer (rule-based reader for typed sheets, AI for messy sheets and photos) | AI service `/v1/contrib/parse`; `SheetParser` (CSV) | `test_contrib.py` (4 tests); `test_a_sheet_is_split_…` |
| Each item tagged to chapter, topic, question type and level; the contributor checks and corrects every item; sending needs "this is my own work" | `/contribute/{id}` | `test_a_sheet_is_split_…` |
| Wanted board from coverage gaps (live questions per type and level, items on the way count); "Send for this" pre-tags the upload | `/contribute` | `test_wanted_board_…` |
| AI quality report: fills hints, worked solution and "why not B?" without changing the contributor's stem, options or answer; level estimate; copy check; then independent solve, duplicate, syllabus; reading level advice only | AI service `/v1/contrib/assess`; `QualityReport` | `test_quality_report_then_hq_approval_…`, `test_failed_checks_…` |
| Likely copied → back to the contributor to confirm it is their own; then HQ decides (never live without HQ) | same | `test_failed_checks_and_copied_material_never_go_live` |
| First 10 approved items (HQ setting) always wait for HQ; after that, items that pass every check go live at once while HQ still approves; sending back takes them off | `Contributing`, `Production::goLive` | `test_trusted_contributors_go_live_…` |
| HQ approval screen: report, corrections saved as a new version, approve / send back / reject (a note is required), check again; subject experts decide only their subjects and never their own items | `/hq/contributions` | `test_quality_report_then_hq_approval_…` |
| Automatic production: questions join the bank with their type (matched or created) and level; notes add credited traps (night tips, examiner card), flashcards and notes; past papers are read and tagged; models go through the 3D library checks (AI-made ones keep the label). Lesson and video builds wait for Build | `Production` | `test_notes_add_…`, `test_past_paper_…` |
| Credit and honorarium: credit name, optional public credit under the solution, honorarium per approved item by kind (0 = credit only), HQ records payments with a reference | `/contribute/me`, HQ contributors table | `test_quality_report_then_hq_approval_…` |
| Contributor page: approved, waiting, sent back, students who answered, % right, reports open and fixed, honorarium | `/contribute/me` | same |
| Figures sent with a question show in practice (signed link; offline shows "connect to see it") | app practice screen | `npx tsc`, app tests |

Tests: backend 282 passed; AI service 64 passed, 1 skipped; app 28 passed.

## Progress — Sprint 13D (15 Dec 2026)

| Item | Where | Verified by |
| --- | --- | --- |
| Sync: every practice pack on the phone asks what changed since it was saved; fixed questions are replaced, hidden or removed ones go, new live ones are added, without a full download | `POST /api/v1/units/{unit}/practice-pack/changes`; app `refreshPracticePacks`, `applyPackChanges` | `SyncAndSignalsTest::test_a_pack_on_the_phone_…`; app test "a pack on the phone takes fixes …" |
| 3D reports with the view: "3D looks wrong" or "unclear" on a 3D scene sends the camera position and target, the moment in the scene and a small JPEG; HQ sees the picture and view with the report | scene engine `view()` / `snapshot()`, player `view` message; `Reports::attachSnapshot`; HQ → Student reports | `test_a_3d_report_keeps_the_students_view_…` |
| Answer signals every night (at least 30 answers, HQ setting): most wrong answers pick one option; a level 4–5 question almost all get right without a hint; a level 1–2 question few get right. Shown on the contributor's page and in HQ → Student reports | `AnswerSignals`, `mva:question-signals` (02:40 IST) | `test_answer_signals_and_how_many_students_a_fix_reached` |
| A student whose report led to a fix sees how many students the fix has reached | app Me → your reports | same |

Tests: backend 285 passed; app 29 passed; scene engine 15 passed.

## End-of-sprint review (15 Dec 2026)

### Requirements status
| Requirement and agreed addition | Status |
| --- | --- |
| Contributor uploads: questions (paste, Word, PDF, CSV, photo), notes, past papers with key, 3D models | Built (13A). Photos and messy sheets need the AI key; typed sheets and CSV are read by rules without it |
| Who contributes: MVA subject experts and partner college lecturers; HQ can switch lecturers off and pause anyone (decision 1) | Built |
| Wanted board from coverage gaps, with "Send for this" | Built |
| AI quality report: fills hints, solution and "why not B?" without changing the contributor's question; level; copy check; independent solve, duplicate, syllabus; reading level advice only | Built (13B). Real completions need the AI key; offline it marks clearly what is missing |
| Likely copied → back to the contributor to confirm before HQ decides (decision 4) | Built |
| HQ approval screen with corrections as a new version; send back; reject; experts only in their subjects, never their own items | Built |
| Questions go live after the checks; a contributor's first 10 approved items wait for HQ; lesson and video builds wait for Build (decision 3) | Built |
| Automatic production into the bank, traps (night tips, examiner card), flashcards, notes, past papers, the 3D library | Built (13C) |
| Credit and optional honorarium per approved item set in HQ (decision 2); HQ records payments | Built. TDS on honorarium payments: to confirm with the accountant before the first payment |
| Contributor page: students reached, % right, reports, signals, honorarium | Built |
| Sync: fixes reach offline packs | Built (13D) |
| Feedback loops incl. 3D reports: view and picture with the report; answer signals to contributors and HQ; fix reach for reporters | Built (13D). HQ sees the picture and the camera numbers; opening the scene builder at that exact view is not built (Partly) |
| Figures with questions | Partly: a figure is attached per question and shown in practice online; diagrams inside a PDF are not cut out automatically |

### Where MVA stands against the leaders
| Leaders | MVA after Sprint 13 |
| --- | --- |
| Unacademy: teachers join through applications and a demo class; content goes into a fixed course | Any partner college lecturer or MVA expert can send one good question; the wanted board points them at exactly what students lack |
| PW Pi "AI Quiz" generates questions from a lecture with no visible check | Every contributed or generated question shows its checks: a second solve of the answer, duplicate, syllabus, copying, and what the AI added |
| Coaching institutes' content is written in-house; outside teachers' classroom traps never reach students | A lecturer's traps become credited night tips and examiner-card lines for every student in that chapter |
| Error reports (even NTA's keys) go into a form and students rarely hear back | Reports go to whoever can fix them; offline copies are fixed too; the student who reported hears how many students the fix reached |
| 3D or visual errors judged from a still image | The expert sees the student's own angle and moment |

### Learning lens
- **Every question type, steered:** the wanted board asks for the types and levels that are thin, so practice fills out assertion–reason, statement, numerical and multiple-correct questions at every level instead of what was easiest to write.
- **Real classroom traps:** lecturers' "why students fall for it" notes now reach practice, flashcards and night tips.
- **Right answers stay right:** answer signals and fast fixes catch keys and levels that mislead students; offline students get the fix too.
- **Still open:** JEE Advanced paragraph and matrix-match formats (Sprint 21); full item calibration and predicted scores (Sprint 17); explain-it-back and 3D problem scenes (Sprint 18).

### Learner promises
- **Adaptive toughness:** contributed questions enter the L1–L5 ladder at a checked level, and signals flag a level that is wrong so the ladder stays honest.
- **Cheering:** reporters are thanked and told how many students their fix helped; no student's marks are shown to anyone.
- **Tips:** credited classroom traps feed the morning and night tips of that chapter.

### Still open (not blocking)
- The AI key in HQ → Integrations, for photos, messy sheets and real completions.
- TDS on contributor honorarium: confirm the section and threshold with the accountant before the first payment.
- Opening the scene builder at a reported view; cutting figures out of PDF sheets.
