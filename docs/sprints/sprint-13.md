# Sprint 13 — Contributors, AI quality report, approval and automatic production; sync; feedback loops

Status: **start review, waiting for Srini's approval (15 Dec 2026).** Nothing is built until it is approved.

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
