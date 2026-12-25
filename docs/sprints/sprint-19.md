# Sprint 19 — Topic, chapter and revision packs, past-paper library, NCERT line-by-line, glossary, repeater track

Status: **done** (25 Dec 2026). Start review posted 25 Dec 2026. Srini's standing instruction ("Complete all sprints in order", 25 Dec 2026) covers building on these recommendations. Anything that costs money still needs a yes.

## Start-of-sprint review

### Requirement
From the sprint plan (S19, Scale), with the agreements of 25 Dec 2026:
- **Packs (agreed 25 Dec 2026):**
  - Every topic has notes (in the app and as a branded PDF), key formulas, flashcards, common mistakes, an examiner card, tips, practice L1–L5 and a topic test.
  - Every chapter has a one-page cheat sheet, a concept map, a past-paper analysis, a recap video and a chapter test.
  - Every unit has a revision pack and a unit test.
- **Past-paper library with video solutions.**
- **NCERT page-and-line tagging**, with "NCERT lines asked before" practice. NCERT text is never shown, only the page and line reference (copyright).
- **English–Kannada science glossary** (agreed 25 Dec 2026). Tap-any-term comes in S24.
- **Repeater track.** The board-exam track was dropped on 25 Dec 2026.
- **Carried from S18:**
  - the bigger demo bank (Chemistry and Biology demo chapters) and Asha's mock walkthrough
  - the night tip that links the day's biggest miss to its recap and traps chunks

### What the leaders do (checked 25 Dec 2026)
- **Physics Wallah:** free chapter-wise mind maps for Physics, Chemistry and Biology as PDFs: flowcharts, formulas and short notes for quick revision. PW's own FAQs say they are for revising after NCERT and detailed notes, not instead of them. The paid "NCERT Punch" books turn NCERT lines into MCQs.
- **Allen:** modules follow the NCERT syllabus, chapter by subtopic. Exercise 1 has chapter questions and Exercise 2 has NEET PYQs. Add-ons include RACE (chapter-wise questions), NCR (chapter-wise questions covering NCERT) and Extra Edge (questions that mix concepts).
- **Aakash:** "20 Years NEET Previous Year Questions" (₹2,999) with 10-year chapter-wise trend analysis and a formula bank. Aakash's own advice is to pair Biology PYQs with line-by-line NCERT revision and to record which NCERT statement each question came from.
- **SATHEE (IIT Kanpur, free):** chapter-wise NEET PYQs for 2009–2024, with year-wise distribution and topic frequency.
- **What the papers show:** Aakash reports that 85–90% of NEET Biology questions come directly or indirectly from NCERT.

### Their gaps
- **Static PDFs and books:** a mind map does not know what this student keeps getting wrong, and it never asks a question.
- **NCERT line-by-line is a separate paid book:** the student cannot jump from a missed question to the exact NCERT page and line, or practise the lines that were asked before.
- **Past-paper analysis is a printed table:** it does not say which question types in the student's own weak chapters are asked most.
- **Revision material assumes English:** a Kannada-medium student has to translate every term alone.
- **Repeaters get the same course again,** not a plan built from last year's gaps.

### Our recommendations
| For whom | What we build |
| --- | --- |
| Students | **Topic pack screen and branded notes PDF (19A).** One screen per topic showing: the video set, notes, key formulas, flashcards, common mistakes (traps), the examiner card, tips, practice L1–L5 with the student's level, and a topic test (10 fresh questions, never a repeat). Notes download as a branded PDF (MVA logo, Sora and Manrope, AI note, "Report a problem" link), small enough for 2G. Every item shows whether the student has done it |
| Students | **Chapter pack (19B).** A one-page cheat sheet (screen and PDF, made from the chapter's topic packs and checked like other content). A concept map: the topics as linked nodes coloured by the student's own skill score, so the weak link is visible. Past-paper analysis worked out from the tagged past questions, not typed by hand: questions per year, the question types asked most, and how they map to this student's skill score. The chapter recap video (a recap chunk at chapter level). The chapter test (exists; now linked from the pack) |
| Students | **Revision pack and part test (19C).** A unit of the syllabus (a group of chapters, as NTA groups them; in MVA's data each chapter belongs to one subject part) gets a revision pack: the cheat sheets in one PDF, the student's own notebook items, the most-asked question types, and a part test. The night tip names the day's biggest miss and links its 60-second recap and traps chunk. Bigger demo bank: Chemistry and Biology demo chapters in the full pack shape, so Asha's mock can be walked |
| Students | **NCERT line-by-line (19D).** NCERT references (class, book, chapter, page, line range), never the text. They are attached to questions and past questions by AI with reviewer approval, once the NCERT PDFs arrive from Srini. "NCERT lines asked before" practice uses past questions tagged to a line plus fresh questions on the same line. After a wrong answer, "Read NCERT page 214, lines 8–14" opens the student's own book. The data model, review screen and practice flow are built now; the tagging runs when the PDFs arrive |
| Students, HQ | **English–Kannada glossary (19D).** Terms per chapter, with the Kannada term, a one-line meaning in simple Kannada and English, and an example. AI-drafted, expert-approved in HQ, shown in the topic pack and in the app's glossary search. Tap-any-term inside lessons comes in S24 |
| Repeaters | **Repeater track (19E).** Repeaters ("Finished Class 12") get a starting plan built from their starting check and last year's score, if they share it. It covers the whole syllabus in a compressed cycle with more mocks, weak chapters first and revision packs every three weeks. Their gap list is never shown to anyone but them |

### Learning lens
- **Packs are active.** Every pack item ends in a question or a check (flashcards, practice, topic test). The concept map shows the weak link in the student's own colours.
- **NCERT line practice** trains statement, assertion–reason and diagram-label questions the way NEET asks them, sourced from the exact NCERT line.
- **Past-paper analysis** tells the student which question types to master first in their own weak chapters.
- **Kannada-medium students** read the science terms in both languages from day one.
- **Not covered yet:** tap-any-term inside lessons (S24); JEE Advanced formats (S21); the exact NTA computer-based test screen (S20).

### Learner promises
- **Adaptive toughness:** topic tests and part tests use the readiness-based level mix and never repeat a question. NCERT line practice climbs from recall to statement and assertion–reason questions.
- **Cheering:** a finished pack item ticks off with Gargi's line. A completed chapter pack is celebrated, and repeaters see their gap list shrink week by week.
- **Morning and night tips:** the night tip links the day's biggest miss to its recap and traps chunk. The morning tip can point to an NCERT line to read before practice.

### Proposed sub-sprints
- **19A** Topic pack screen, branded notes PDF, topic test
- **19B** Chapter pack: cheat sheet, concept map, past-paper analysis, recap video, chapter test link
- **19C** Revision pack and part test, night-tip links, bigger demo bank, Asha's mock walk
- **19D** NCERT references (model, review, practice; tagging waits for the PDFs) and the English–Kannada glossary
- **19E** Repeater track, end review with learner walkthrough and gap scorecard

### Waiting for Srini
- NCERT Class 11 and 12 PDFs (Physics, Chemistry, Biology, Maths) from ncert.nic.in/textbook.php, for 19D tagging. Everything else goes ahead without them.

## Progress — Sprint 19A (topic pack screen, branded notes PDF, topic test)

- **Topic pack screen.** Learn → a chapter → its topics, each with "n of m done". The pack holds:
  - videos (the topic's video set)
  - notes, read in the app through a safe Markdown reader (no HTML, links or images)
  - key formulas
  - flashcards
  - common mistakes
  - the examiner card
  - tips
  - practice L1–L5 with the student's level and the question count at each level
  - the topic test

  Read items are ticked off with "I have read this". Videos, practice and the test tick themselves off.
- **Branded notes PDF.** It has the MVA logo, Sora headings and Manrope text (OFL fonts bundled in `backend/resources/fonts`), the topic's notes, formulas and common mistakes, the AI note, and the student's watermark.
  - Fonts are subset, so a page is about 50 KB.
  - The link is signed for a day, so the phone can download it without the app's token.
  - Raw HTML in notes is stripped, and remote images are never fetched.
- **Topic test.** A new test kind, `topic`: 10 fresh questions from that topic only, at the student's chapter level (fresh-papers rule, variants when short), 15 minutes. Asking again resumes an open topic test.
- Checks: `TopicPackTest`; PHP suite and app tests (34) pass; lint and types clean.

## Progress — Sprint 19B (chapter pack)

- **Chapter screen = chapter pack.** Learn → a chapter now shows the concept map, the cheat sheet, past papers, the chapter recap and the chapter test, with the topics below.
- **Concept map.** The topics form a ring of nodes, coloured by the student's own answers in each topic over the last 60 days: not started, building, good, strong. The weakest link is ringed in gold ("Start there"); tap a node to open its topic pack.
  - Links come from AI (HQ → topic → "Make the chapter's concept map"). Only links between this chapter's topics are kept; until a map is made, topics link in syllabus order.
  - A plain list of the links follows, for screen readers.
- **One-page cheat sheet.** Compiled from the chapter's checked topic packs (up to 4 formulas, what gets asked, the top trap with its fix, one tip per topic), so it never says anything the packs do not. On screen and as a branded PDF (two columns, Sora/Manrope, watermark, signed link).
- **Past-paper analysis.** Worked out from tagged past questions: questions per year (bars), the most-asked question types with the years they appeared, and the student's standing on each type (not met yet / practising / strong).
- **Chapter recap.** The topics' 60-second recaps, in order, ticked when watched. **Chapter test** linked, with the last score.
- Checks: `ChapterPackTest`; AI service concept-map tests; PHP, app and AI suites pass; lint and types clean.

## Progress — Sprint 19C (revision pack and part test, night-tip links, demo chapters)

- **Revision pack.** From any chapter pack: "Revision pack for this part". A part is the chapters of one subject that share the syllabus section (for example "Optics"), or the whole subject when the syllabus has no sections. It shows:
  - the chapters, each with whether its cheat sheet is ready and how many notebook items are open
  - a "Fix them now" link to the notebook
  - the most-asked question types across the part, with the student's standing on each
  - all the cheat sheets in one branded PDF, one page per chapter
  - the part test
- **Part test.** A new test kind, `part`: 30 fresh questions across all the part's chapters in 40 minutes. Asking again from any chapter of the same part resumes the open test.
- **Night tip link.** The night tip names the day's biggest slip (the topic with the most wrong answers that has a recap or traps chunk) and adds "Watch the 60-second recap" and "Watch the traps part" buttons.
- **Demo chapters.** `DemoChaptersSeeder` adds full-pack demo content, all marked as demo:
  - Chemistry, mole concept: 12 questions
  - Biology, cell organelles and membrane: 24 questions

  Every wrong option has its tempting reason, the right option is rotated across A–D, and each topic has a pack. With the Physics demo, a NEET mini mock can now be built, so Asha's mock is walked in the S19 end review.
- Checks: `RevisionTest`; PHP suite and app tests pass; lint and types clean.

## Progress — Sprint 19D (NCERT line-by-line, English–Kannada glossary)

- **NCERT references, never text.** A question or past question can carry its NCERT reference: book (the 13 Class 11–12 books, `config/ncert.php`), chapter, page and lines. Reviewers set and approve it on the question's review page; AI suggestions appear as "Suggested by AI" with an Approve button. Feedback after an answer shows "Read it in your NCERT: Class 12 Physics Part I, chapter 9, page 214, lines 8–14".
- **NCERT lines asked before.** A chapter pack card and a practice kind, `ncert`, that serves questions whose NCERT lines overlap lines past papers already asked: most-asked lines first, easier levels first within a line, questions already answered right skipped. Until the lines are tagged, the card says so and the practice answers kindly (`ncert_not_ready`).
- **Tagging waits for the NCERT PDFs.** When the zip arrives, the books stay in the workspace only (never committed). Page and line numbers are worked out there, and AI suggestions go to reviewers.
- **English–Kannada glossary.** HQ → Glossary: AI drafts 20 terms per chapter, giving:
  - the Kannada term as in Karnataka textbooks
  - a meaning in simple English and in simple Kannada
  - an example

  An expert edits and approves each term, and drafting again skips terms already there. Students see approved terms only: in the chapter pack ("Science words: English and Kannada") and on a glossary screen with search in either language. Tap-any-term inside lessons comes in S24.
- Checks: `NcertGlossaryTest`; AI glossary tests; PHP, AI and app suites pass; lint and types clean.

## Progress — Sprint 19E (repeater track)

- **Repeater track.** For students who chose "Finished Class 12":
  - lessons are planned only for chapters where the starting check found gaps (building or new); other chapters go straight to practice
  - a mini mock every Wednesday
  - every three weeks (once they have practised that long), a part test for the part of the syllabus they practised most
  - weak chapters first, as for everyone
  - Home opens the mini mock and the part test directly
- **Last year's score (optional, private).** On My skills, repeaters can add last year's NEET score (0–720). Only they see it, beside this year's range. Other students cannot set it.
- Checks: `RepeaterTest`; PHP 392 passed; app tests pass; lint and types clean.

## Sprint 19F — Depth ladder (added 25 Dec 2026 at Srini's request)

**Requirement (Srini, 25 Dec 2026):** every topic, chapter and unit should expose students to every kind of question, from basic to the deepest and toughest. Show a score out of 10 that says "you are good to Level 3; to move up, try Levels 4, 5, 6, 7". This should encourage practice, never demotivate.

**Decisions (Srini, 25 Dec 2026):**
- Seven levels.
- L6–L7 are "beyond NEET" stretch for NEET-only students.
- The topic and chapter scores students see are out of 10 (readiness and predicted score unchanged).

**Leaders:** Allen and Aakash grade module exercises (Exercise 1/2, "Extra Edge" for multi-concept), and PW tags DPPs by difficulty. None of them shows a student where they stand on a ladder, or invites them to try the next level with no penalty.

**Built:**
- **Seven levels everywhere.** This covers:
  - AI generation (level guides for L6 and L7; past-paper difficulty tagged 1–7)
  - HQ generation, review, contributions and the patterns coverage grid (L1–L7)
  - the question supply refill (cells per level 1–7)
  - Gate 1 readiness (all seven levels)
  - item analytics (expected share right for L6 and L7)
  - the practice ladder (max level 7) and the HQ rules page
- **Score out of 10.**
  - **Topic:** a level is cleared with 3+ answers and 70% right. Score = 10 × (highest cleared + progress on the next) ÷ the exam's top level (5 for NEET-only, 7 with JEE).
  - **Chapter:** the skill score ÷ 10. Reach is measured against the exam's top level, and levels above it count as the top, never against.
- **Depth ladder on every topic pack.** A card shows L1–L7 (cleared ✓, next ↑, beyond NEET dashed), the score out of 10 and the next step in words. For example: "You are strong up to Level 3. Next: Level 4 (Tough). Three right there and you clear it." Chapter topics show their score out of 10.
- **Stretch questions.** Every sixth practice question is one or two levels above the student's level, tagged "Stretch: a Level 6 taste". Right: "You just solved a Level 6 question. That is where toppers practise." Wrong: the level stays, nothing goes to the notebook, and it is a side step in the count.
- Checks: `DepthLadderTest`; generation, Gate 1 and practice tests updated; PHP 394 passed; AI and app suites pass.

## End-of-sprint review (25 Dec 2026)

### Requirements status
| Requirement and agreed addition | Status |
| --- | --- |
| Topic pack: notes (app and branded PDF), formulas, flashcards, common mistakes, examiner card, tips, practice L1–L5, topic test | Built: 19A (#90). `TopicPackTest` |
| Chapter pack: cheat sheet, concept map, past-paper analysis, recap video, chapter test | Built: 19B (#91). `ChapterPackTest`. The recap is the topics' 60-second recaps in order |
| Unit revision pack and unit test | Built: 19C (#92), as a revision pack and part test per syllabus part. `RevisionTest` |
| Past-paper library with video solutions | Partly: the library and the analysis are built; video solutions for past questions come with the S20 exam-rehearsal work |
| NCERT page-and-line tagging, "NCERT lines asked before" | Built: 19D (#93), the model, review screen, practice and feedback line. `NcertGlossaryTest`. Tagging: the NCERT books arrived on 25 Dec and are in the workspace only (never committed); page/line tagging runs next |
| English–Kannada glossary (agreed 25 Dec) | Built: 19D. AI draft, expert approval, student screen with search |
| Repeater track | Built: 19E (#94). `RepeaterTest` |
| Bigger demo bank and Asha's mock walk (from S18) | Done: 19C demo chapters; mini mock walked (below) |
| Night tip linking the day's miss to its recap and traps (from S18) | Built: 19C |

### Where MVA stands against the leaders
- **Mind maps and modules (PW, Allen):** these are static PDFs. MVA's packs end in questions, tick off as the student goes, and colour the concept map with the student's own answers. The cheat sheet is built only from checked content.
- **NCERT line-by-line (Allen NCR, PW NCERT Punch):** these are separate books. In MVA, a missed question points to the exact page and lines, and practice targets the lines past papers asked.
- **Past-year trends (Aakash, SATHEE):** printed tables. MVA ties trends to the student's own standing on each question type.
- **Language:** the leaders' revision material is English-only. MVA has a teacher-approved English–Kannada glossary per chapter.
- **Repeaters:** the leaders repeat the course. MVA gives a compressed cycle, more papers, and last year's score kept private.

### Learning lens
- Every pack item ends in practice: flashcards, L1–L5 practice, the topic test, part tests and NCERT line practice (recall up to statement and assertion–reason).
- Students can see which question types past papers ask most and where they stand on each.
- Still open:
  - deeper levels beyond L5, asked by Srini on 25 Dec, planned next
  - JEE Advanced formats (S21)
  - the exact NTA CBT screen and rehearsals (S20)
  - tap-any-term (S24)

### Learner promises
- **Adaptive toughness:** topic, chapter and part tests use fresh questions at the student's level. NCERT line practice climbs from L1 upward.
- **Cheering:** notebook prompts say "every one you fix is a mark saved". Repeaters can see last year's score next to this year's range.
- **Morning and night tips:** the night tip now links the day's biggest slip to its recap and traps chunks.

### Gap scorecard
0–10: how well a rural student with no coaching is served.

| Gap | Leaders | MVA now | What MVA added |
| --- | --- | --- | --- |
| Revision material is static and the same for everyone | 4 | 8 | Topic and chapter packs that end in questions; concept map in the student's colours; branded PDFs |
| NCERT line practice is a separate book, not linked to misses | 4 | 6 | References, "Read it in your NCERT", lines-asked-before practice (tagging still to run) |
| Past-paper trends are printed tables | 5 | 8 | Analysis from tagged questions, matched to the student's standing |
| Revision material is English-only | 2 | 7 | Expert-approved English–Kannada glossary per chapter |
| Repeaters get the same course again | 4 | 7 | Repeater track: lessons only where there are gaps, weekly mini mock, part tests |
| **Average** | **3.8** | **7.2** | |

### Learner walkthrough
Walked on 25 Dec 2026 in the app's web build (phone size, 390 × 844) against a sandbox with the Physics, Chemistry and Biology demo chapters. Screenshots: `docs/sprints/walkthroughs/sprint-19/`.

| Step | Learner | Before | What was wrong | Fix | After |
| --- | --- | --- | --- | --- | --- |
| Chapter pack: concept map | Ravi | 6 | Topic names cut to "Reflection of…"; an unexplained number in a node; a long list of "leads to" links | Two-line labels; number removed; only links that say something are listed | 9 |
| Cheat sheet and past papers | Ravi | 9 | Years and most-asked types read clearly | – | 9 |
| Chapter recap | Ravi | 8 | "1 sixty-second recaps" | Singular wording | 9 |
| Topic pack (Physics) | Ravi | 8 | The small numbers under L1–L5 were unexplained | Explained in the level line | 9 |
| Topic notes (Chemistry) | Kiran | 9 | Clean headings, bullets and bold; PDF link | – | 9 |
| Revision pack | Kiran | 7 | "18 mistakes … waiting" felt heavy; the part test was offered when there were not enough questions | "18 slips … ready to fix. Every one you fix is a mark saved."; the part test shows only when it can be built | 9 |
| Glossary | Kiran | 9 | English and Kannada side by side, with examples | – | 9 |
| Mini mock across three subjects | Asha | 9 | Instructions, then the NTA-style paper with Physics, Chemistry and Biology tabs | – | 9 |
| **Average** | | **8.1** | | | **9.0** |

Still to improve (all 9): Kannada text uses the phone's own font. A brand Kannada font comes with the Kannada work in S24.

### Tracker
`docs/sprints/leader-tracker.md`: Sprint 19 rows marked Built, plus the running totals row.

## Sources
- PW mind maps: https://www.pw.live/neet/exams/neet-physics-mind-maps, https://www.pw.live/neet/exams/biology-mind-maps, https://www.pw.live/neet/exams/work-energy-and-power-neet-mindmaps
- PW NCERT Punch: https://store.pw.live/blogs/neet-exams/how-ncert-objective-punch-chemistry-book-covers-every-ncert-line-as-an-mcq
- Allen modules and add-ons: https://allen.in/neet/achiever-online-course-for-repeaters-faq, https://allen.in/neet/leader-self-study-course-target-2026-faq
- Aakash PYQ course and advice: https://dlp.aakash.ac.in/neet/course/aakash-20-years-neet-previous-year-questions-set, https://www.aakash.ac.in/blog/neet-previous-year-question-paper-analysis-trends-repeated-concepts-difficulty/, https://www.aakash.ac.in/blog/is-ncert-enough-for-neet
- SATHEE PYQs: https://sathee.iitk.ac.in/pyqs/neet/chapterwise
