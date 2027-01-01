# Sprint 28 — Content Studio: one organised place to build, fix and publish every subject

Approved by Srini on 1 Jan 2027 ("proceed and complete one after other automatically").

## Start-of-sprint review

### Requirement
HQ and subject staff must be able to click a subject (for example Physics) and find everything in one organised place: classes, units, chapters and topics, with every asset of a topic (script, videos in English and Kannada, notes, mind map, flashcards, questions L1–L7, examiner card, tips and traps) on one screen. Any feedback on a topic must lead to a redraft, and everything that depends on the changed part must update. Staff must see the cost before running a chapter, run it within a budget, and publish it. Every topic and chapter needs professional notes, a mind map and an exam cheat sheet that students can print or read on a desktop or phone.

### What the leaders do (checked 1 Jan 2027)
- Allen, Aakash, Physics Wallah and Unacademy run large in-house content teams. Students see the result as printed modules, formula sheets, mind maps and daily practice sheets, plus recorded lectures grouped by subject and chapter.
- Their printed modules and mind maps are well loved, but they are the same for every student, mostly English or Hindi, and not linked to the videos or practice.

### Their gaps
- Study material is not personalised and not available in Kannada.
- Mind maps and notes are separate from videos and practice: a student cannot tap a branch and jump to that part of the lesson or to questions at the right level.
- A mistake found in a printed module stays until the next edition.

### Our recommendations
- **Content Studio (28A):** subject → class → unit → chapter cards → topic workspace. Each topic shows a status for every asset. The sidebar is grouped into a few sections instead of about 50 links.
- **Feedback to redraft (28B):** feedback from experts, HQ and student reports is pinned to the exact spot. "Redraft with this feedback" makes a new version to compare side by side. Dependent assets are marked "needs update" and only changed parts are rebuilt. Full version history and "My work" queues per person.
- **Estimate, run and publish (28C):** minutes and rupees before anything runs; a budget cap; actual spend against the estimate; publish a chapter once its checks pass. Question levels L1–L7.
- **Study material (28D):** a mind map per topic and per chapter (tap a branch to open the lesson part or practice), richer notes with diagrams and worked examples, a one-page exam cheat sheet per chapter, and a chapter booklet PDF. Print-friendly (light ink) and phone-friendly, in English and Kannada.
- **28E:** walkthrough as an HQ admin and as a Physics expert; anything below 9 is fixed.

### Learning lens
- Students get the big picture from the mind map, the details from notes and video, and the exam view from the cheat sheet, in the format they like (phone, desktop or paper). Every branch leads to practice at the right level, so every question type stays one tap away.
- Fast fixes mean a mistake reported by one student is corrected for everyone within a day, not the next edition.

### Learner promises
- Adaptive toughness, cheering, and morning and night tips stay unchanged. Notes and cheat sheets name the same traps the tips warn about.

### Proposed sub-sprints
- **28A** Content Studio structure and grouped sidebar
- **28B** Feedback, redraft, needs update, versions, My work
- **28C** Estimate, run with a budget cap, publish per chapter; L1–L7
- **28D** Mind maps, notes, cheat sheets, chapter booklets
- **28E** Walkthrough and end review

## Sources
- Leader study material as described on allen.in, aakash.ac.in, pw.live and unacademy.com (modules, mind maps, formula sheets), checked 1 Jan 2027.

## Progress

### 28A — Content Studio structure (done)
- **Studio home** (`/studio`): a card per subject with chapters, topics, progress and what needs attention; filter by exam.
- **Subject page**: chapters grouped by Class 11, Class 12 or "not set"; search and filters (needs attention, has feedback, Kannada video missing, visual score below 9, complete). The same chapter in NEET and JEE shows once, tagged with both exams.
- **Chapter page**: tabs for overview (progress by asset), topics (a status dot for each of 12 assets per topic), chapter material and open feedback. HQ can set the class; otherwise it is read from the NCERT book tagged on the chapter's questions.
- **Topic workspace**: every asset on one screen, with status, version, a preview (notes now render headings, lists and bold), questions per level L1–L7 against the target, its feedback and a button to its editor.
- **Sidebar**: seven named groups instead of about 50 links; the group holding the current page opens by itself.
- Subject experts see only their subjects; only HQ changes the class. Tests: `Studio/ContentStudioTest`.

### 28B — Feedback, redraft, needs update, history, My work (done)
- **Feedback** on any asset of a topic (optionally one question), with "where" (scene, card, paragraph), who it is for and a due date. Student reports and expert video notes show in the same list.
- **Redraft with AI**: uses the open feedback and student reports for that asset; the new worker endpoint `/v1/generate/redraft` returns the whole content in the same shape with a short summary. The compare page shows now and redraft side by side; **Accept and approve**, **Accept, send for review** or **Discard**. Accepting saves a new version through the review service, closes the feedback and marks the student reports fixed. Nothing changes before a person accepts.
- **Needs update**: a change to the lesson script marks its 3D scenes and videos; a changed scene marks the videos; notes mark flashcards (and the mind map in 28D); formulas mark notes and flashcards; traps mark tips. Works for edits made anywhere (review pages, scene builder, Studio). The mark clears when the part is changed or rebuilt, or staff click "Still right". A video rebuild reuses every unchanged scene.
- **History**: every version per topic and per chapter; "Bring back" saves an earlier version as a new one.
- **My work**: feedback for me (HQ also sees unassigned), redrafts to decide, parts that need an update, and what waits for review.
- Tests: `Studio/StudioFeedbackTest`; ai-media `test_redraft.py`.

### 28C — Estimate, run with a budget cap, publish chapter; L1–L7 (done)
- **Make what is missing** (chapter overview, HQ): per topic, whether the topic pack, video-set parts and questions (per level up to L5 for NEET, L7 for JEE) are still needed, with the text cost now and the video cost later (voice minutes at the active voice's price, rendering once HQ enters a rate). Tick topics; totals update.
- **Run with a budget**: refused if the budget is below the estimate; usage made by the run's jobs is tagged with the run (`studio:<id>`), so "spent" is exact; question jobs stop once the budget is reached. Runs list shows spent against budget and estimate.
- **Publish chapter**: approves every topic item and question that passed its automatic checks (reading level is advice only); failed checks, flagged, paused or "changes requested" wait for a person. Records when and by whom.
- Generation screens now offer all seven levels (L6 JEE Main, L7 JEE Advanced).
- Tests: `Studio/StudioProductionTest`.

### 28D — Mind maps, notes, cheat sheets and chapter booklets (done)
- **Mind map per topic** (new asset, `mind_map`): built from the topic's own pack (notes headings with their key points, formulas, what gets asked, traps with how to avoid them, tips and time savers), so it always matches the notes and costs nothing. Made automatically with every new topic pack; "Remake from pack" saves a new version; editable in the review page; can be redrafted with AI. Changes to notes, formulas, traps, tips or the examiner card mark it "needs update".
- **In the app**: the topic pack shows the mind map as coloured branch cards; branches open the matching lesson part or practice. "Read or print the notes" opens the study notes in English or Kannada.
- **Study notes to print or read on a phone** (HTML, light on ink, large type on phones; the browser prints Kannada correctly): mind map, notes, key formulas, two worked examples from approved questions, the examiner's view, common mistakes and tips. Signed one-day links per language; watermarked with the student's masked phone and ID.
- **Chapter booklet**: contents, chapter mind map (topics and their key ideas), one-page cheat sheet, then every topic's notes. **Cheat sheet**: every formula, what gets asked, top traps with the fix, time savers and how often each topic came in past papers. Also in the branded PDFs.
- **Kannada**: "Make Kannada copy" drafts a Kannada copy of the study items with AI (kept inside each item, English untouched, nothing marked for update); it shows "not checked by an expert yet" until an expert presses "Kannada checked".
- HQ and experts preview every print view from the Studio (topic and chapter material).
- Tests: `Studio/StudyMaterialTest`.
