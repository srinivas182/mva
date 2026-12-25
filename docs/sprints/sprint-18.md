# Sprint 18 — Topic videos without avatars, board and slide scenes, solve-with-me, explain-it-back

Status: **done** (25 Dec 2026). Approved by Srini on 25 Dec 2026 ("Go ahead. Agreed. Complete all sprints in order"), including the improvement promise as worded.

## Start-of-sprint review

### Requirement
From the sprint plan (S18, Scale), with the agreements of 25 Dec 2026:
- **Videos without avatars**: 3D animated scenes plus board, slides, equations and graphs, AI voice in Kannada and English with captions; the AI teacher appears as a name badge. About 25–35 minutes per topic in short chunks: concept, examiner view, solve-with-me per question type, tricks, traps, 60-second recap. **Ask the teacher** on every scene.
- Examiner exercises; explain-it-back; **solve-with-me guided steps after a wrong answer**; improvement promise; 3D problem scenes.
- Carried over from the Sprint 17 walkthrough: show stepping stones as a side step in the progress bar; walk Asha's mock journey with a bigger demo bank.
- Quality gate: every video, lesson, card and tip at 10/10; learner walkthrough and gap scorecard at the end.

### What the leaders do (checked 25 Dec 2026)
- **Physics Wallah:** long recorded or live lectures by faculty, two or three a day, six days a week; hundreds of lectures per subject in a batch (for example 122 Physics lectures in one NEET batch); DPPs with video solutions; doubt support on video, chat and audio.
- **Allen, Aakash, Unacademy:** classroom-style lectures, filmed or live, usually 60–90 minutes; notes and modules alongside.
- **Research on video learning:** splitting long videos into segments improves learning gains, and students see segmented videos as better structured; interactive questions inside segmented videos are studied as a further step; students are unlikely to keep watching videos much longer than about six minutes.

### Their gaps
- One long lecture per topic: hard to finish on a phone, on patchy data, after school and farm work.
- Watching is passive: no question until the end, so the student does not know they missed the idea.
- A doubt during a video means leaving it and waiting for an answer.
- A wrong answer gets a written or recorded solution, not a guided walk where the student does each step.
- No check that the student can explain the idea in their own words.
- Faces on video are expensive, heavy on 2G/3G, and the same content cannot be fixed quickly after an expert's report.

### Our recommendations
| For whom | What we build |
| --- | --- |
| Students | **Board, slides, equations and graphs (18A).** New scene kinds in MVA's own scene engine: a board where working appears step by step in sync with the voice, slides, typeset equations, and graphs that move. One idea per scene, motion only to show change, exam hook first. Works offline and costs almost nothing per video |
| Students | **The topic video set (18B).** Six short chunks per topic (concept 8–12 min, examiner view 3, solve-with-me 2–4 per question type, tricks 2–3, traps 3–4, 60-second recap), each scene 60–90 seconds with a "now you try" before moving on. **Ask the teacher** on every scene: pause, ask in Kannada or English (voice or text), and get the answer about that exact scene. Captions always; normal and slower voice. MP4 export for low-end phones |
| Students | **Solve with me and explain it back (18C).** After a wrong answer, "Solve with me": the student does each step of the solution (choose the next step, fill a value), with a hint at any step, and Gargi shows where the thinking went wrong. "Explain it back": the student explains the idea in a sentence or two (voice turned into text on the phone, or typed); the AI teacher checks it against the concept and asks one follow-up if something is missing |
| Students | **Examiner exercises and 3D problem scenes (18D).** "Spot the trap": a worked answer with one planted mistake to find. "Be the examiner": choose which wrong option would tempt most students and why. 3D problem scenes: a question shown as a 3D scene the student can turn and adjust (move the object, watch the image) before answering |
| Students, HQ | **Improvement promise (18D, needs Srini's yes).** Recommended: a student who follows the plan at least 5 days a week for 6 weeks and whose readiness does not rise gets a free month and a mentor review of their plan. It keeps MVA honest about results |

### Learning lens
- Every scene ends with the student doing something: a "now you try", a step of the working, or an explanation in their own words.
- Every question type gets its own solve-with-me video, so the exam's question types are taught as well as practised.
- Traps are shown being made and then fixed, and the student hunts for planted mistakes.
- Not covered yet: JEE Advanced formats (S21); NCERT line tagging and chapter packs (S19).

### Learner promises
- **Adaptive toughness:** after a video, practice starts at the level the "now you try" answers show; solve-with-me rebuilds the idea before the climb continues.
- **Cheering:** Gargi celebrates a finished chunk and a good explanation in the student's own words.
- **Morning and night tips:** the night tip links the day's biggest miss to its 60-second recap and its trap video.

### Proposed sub-sprints
- **18A** Board, slides, equation and graph scenes
- **18B** Topic video set, ask the teacher on every scene, captions and voice speeds, progress side steps
- **18C** Solve with me and explain it back
- **18D** Examiner exercises, 3D problem scenes, improvement promise (if agreed), bigger demo bank for the mock walkthrough
- **18E** End review with learner walkthrough and gap scorecard

## Progress — Sprint 18A (board, slides, equations and graphs)

Done (25 Dec 2026):
- **Four new scene kinds** in MVA's own scene engine, used by the HQ builder, the video renderer and the student app alike:
  - **board**: working that appears step by step at the moment the voice says it; the newest step glows gold for a moment and the answer step stays gold; long lines shrink to fit;
  - **slide**: a title and bullets that appear one by one;
  - **equation**: a typeset formula with powers, subscripts, Greek letters, roots and stacked fractions (\frac{1}{v} − \frac{1}{u} = \frac{1}{f});
  - **graph**: y = f(x) with axes, labels and marked points, and a parameter that a "set" event moves smoothly so the curve changes as the narration explains it.
- **Safe formulas**: graphs use a small evaluator (no code is ever run); a broken formula is refused by the engine's check and by the server (`SceneValidator`, using MVA's safe calculator).
- **AI drafts** now use boards for every calculation (one step per spoken step) and graphs when one quantity changes with another; **HQ builder** has Board, Slide, Equation and Graph buttons and editors, and a "set" event for graphs.
- The student app's embedded scene player was rebuilt, so these scenes play offline too.
- Screenshot: `docs/sprints/walkthroughs/sprint-18/18a-board-graph-equation.jpg`.

## Progress — Sprint 18B (topic video set, ask on every scene, pace, side steps)

- **Video set per topic.** HQ can make the six short chunks for a topic in one go (exam page: "Video set (6 short chunks)", on by default; topic page: "Make the video set"). Concept, examiner's view, one solve-with-me per active question type (most-asked first), tricks, traps and a 60-second recap. Each chunk is a lesson script with board working, checked like every other lesson; only missing chunks are made.
- **Plays in order.** The chapter's lessons are sorted by topic, then chunk. Inside a lesson, a row of chips shows the parts of the topic so the student can move between them.
- **Board scenes from working.** A chunk scene with board steps and no hand-made scene plays as a board that writes the working line by line in time with the voice.
- **Ask about this scene.** The existing "Ask Kanad" box already sends the lesson and scene, so no second button was added (one way to ask, not two).
- **Slower pace.** "Slower" plays the scene at 0.8× (back to normal with one tap); the choice carries to the next scene.
- **Side steps.** Stepping stones after a wrong answer no longer grow the question count: progress shows the planned questions only.
- Checks: PHP 371 passed; app 32, scene engine 19, AI 74 passed; lint and types clean.

## Progress — Sprint 18C (solve with me after a wrong answer, explain it back)

- **Solve with me.** After a wrong answer, the worked solution opens one step at a time. Before each step the student is asked to guess what comes next ("Show the next step", or "Show all steps" to skip ahead). Right answers and skips keep the plain worked solution.
- **Explain it back.** Once every step is shown, the student writes in their own words why it is the answer (Kannada, English or both). The AI teacher replies with a verdict (got it / almost / not yet), one warm line on what they did well, the one missing idea, and a next step, plus a Gargi cheer and the AI note. Never a mark, never compared with anyone.
- **Safe and bounded.** The student's text is fenced in the prompt and never read as instructions. 20 checks per student per day (HQ setting `explain.rules`) and 10 per minute; past the cap, or if the AI is down, the student still gets a warm reply and the steps to compare with. Each explanation is kept (`explain_backs`) for item quality work. It is not shown to lecturers in this sprint.
- Checks: PHP 373 passed; AI 77 passed; app 32 passed; lint and types clean.

## Progress — Sprint 18D (spot the trap, be the examiner, problem scenes, improvement promise)

- **Spot the trap.** "A student chose B (…). What trap did they fall into?" The choices are the tempting reasons behind each wrong option, so one card teaches every trap in the question.
- **Be the examiner.** "Which question type is this?" The choices are real question types from the same chapters. Naming the type in ten seconds is half the solve.
- **Drills screen.** A new Practise tile, "Spot the trap", opens eight quick cards from the chapters practised in the last 30 days (one card per question, both kinds mixed). Feedback is instant and nothing is scored or ranked.
- **Problem scenes ("See it").** A question can carry a short scene to watch before solving: rays through a lens, the givens on a board, a graph or an equation. These scenes use no model files, so they play offline from the practice pack. Reviewers paste or clear the scene on the review page; it is checked by the scene validator, and model objects are refused. The demo lens question has one.
- **Improvement promise.** My skills shows "Our promise to you": weeks on plan (5 kept days in each 7-day block, counted back from yesterday) and this week's days. After 6 weeks on plan, if readiness for an exam on the student's path has not risen since the start, the student taps "Claim my free month". The free month is added straight away (after any access they already have), and the claim goes to HQ → Improvement promise for a mentor review. The student sees when the review is done.
  - It works even when access has run out.
  - One claim per 90 days.
  - The rules can be changed in HQ.
  - Everything is audit-logged.
- **Moved to Sprint 19 (topic, chapter and unit packs):** the bigger demo bank. Chemistry and Biology demo chapters come with the pack work, so the walkthrough uses the full pack shape.
- Checks: PHP 378 passed; app 32 passed; lint and types clean.

## End-of-sprint review (25 Dec 2026)

### Requirements status
| Requirement and agreed addition | Status |
| --- | --- |
| Board, slides, equation and graph scenes | Built: 18A (#84). `TeachingScenesTest`, scene engine tests |
| Topic video set: six short chunks, solve-with-me per question type | Built: 18B (#85). `VideoSetTest`; chips to move between chunks |
| Ask the teacher on every scene | Built: the "Ask Kanad" box on every scene sends the lesson and scene |
| Captions; normal and slower voice | Built: captions on every scene; "Slower" plays at 0.8× |
| AI voice in Kannada; MP4 export for low-end phones | Moved to Sprint 24 (languages), with the Kannada voice |
| Solve with me after a wrong answer | Built in a simpler form: 18C (#86). Steps open one at a time and the student guesses each one first. Choose-the-step and fill-a-value move to Sprint 21 |
| Explain it back | Built: 18C. `ExplainBackTest`; kind verdict, one missing idea, daily cap |
| Spot the trap, be the examiner | Built: 18D (#87). `DrillsTest`. Spot the trap uses the real tempting reasons behind each wrong option; be the examiner names the question type |
| 3D problem scenes | Built as watch-only scenes: 18D. `ProblemSceneTest`. Drag-the-object scenes move to Sprint 21 |
| Improvement promise (agreed 25 Dec) | Built: 18D. `PromiseTest`; HQ → Improvement promise |
| Stepping stones as a side step in progress | Built: 18B. `SteppingTest`; walked through: "Question 2 of 15" with "One step back" |
| Night tip links the day's miss to its recap and trap video | Moved to Sprint 19, with the topic packs |
| Bigger demo bank; walk Asha's mock journey | Moved to Sprint 19 (packs bring Chemistry and Biology demo chapters) |
| Learner walkthrough and gap scorecard | Done: below |

### Where MVA stands against the leaders
- **Lectures:** the leaders film 60–90 minute lectures with a teacher's face. MVA teaches each topic in six short chunks on a board and 3D scenes, with no face. The chunks are light on data, quick to fix after an expert's report, and the student can jump between them.
- **Doubts:** with the leaders the student leaves the video to ask. In MVA the student asks the AI teacher about the exact scene they are watching.
- **After a wrong answer:** the leaders show a written or recorded solution. MVA opens the solution one step at a time and asks the student to guess each step first. The student then explains it back and gets a kind check.
- **Traps:** the leaders list traps in notes. MVA has students name the trap behind a wrong option, and the question type, in quick drills.
- **Results:** none of the leaders promises results for following the plan. MVA does: a free month and a mentor review if readiness does not rise.

### Learning lens
- Every chunk scene ends with a "now you try". Every wrong answer leads into "solve with me" and then "explain it back", so the student acts instead of only reading.
- Every question type gets its own solve-with-me chunk.
- Drills train students to read a question like an examiner: name its type and see its trap within seconds.
- Still open: choose-the-step and drag-the-object scenes (S21); NCERT line tagging and chapter packs (S19); JEE Advanced formats (S21).

### Learner promises
- **Adaptive toughness:** stepping stones are a side step, so the climb resumes at the same count. Mocks still raise the level mix as readiness grows.
- **Cheering:** Gargi cheers every explanation in a way that fits the verdict and never marks it. The promise card shows the weeks on plan.
- **Morning and night tips:** unchanged in S18. The night-tip link to the recap and trap chunks comes with the S19 packs.

### Gap scorecard
0–10: how well a rural student with no coaching is served.

| Gap | Leaders | MVA now | What MVA added |
| --- | --- | --- | --- |
| One long lecture per topic | 4 | 8 | Six short chunks; board, slides, equations and graphs; chips to move between parts |
| Passive watching | 4 | 7 | A "now you try" after every scene; the board writes the working as the voice speaks |
| Doubts mean leaving the video | 5 | 8 | Ask the AI teacher about the exact scene |
| A wrong answer gets a solution to read | 4 | 7 | Solve with me, step by step with a guess first; side-step stepping stones |
| No check of understanding in the student's own words | 2 | 7 | Explain it back: verdict, one missing idea, next step |
| Faces on video: costly, heavy on data, slow to fix | 4 | 8 | No avatar; scenes are data, so fixes are quick and work offline |
| **Average** | **3.8** | **7.5** | |

MVA's scores stay below 10 until real students and real content prove them.

### Learner walkthrough
Walked on 25 Dec 2026 in the app's web build (phone size, 390 × 844) against a sandbox with demo content. Screenshots are in `docs/sprints/walkthroughs/sprint-18/`.

| Step | Learner | Before | What was wrong | Fix | After |
| --- | --- | --- | --- | --- | --- |
| Practise tab with the new drills tile | Ravi | 9 | Clear; two tiles a row | – | 9 |
| Drills: be the examiner | Ravi | 7 | "Be the examiner" said twice; a type card said "Here is the trap"; the screen was titled "Spot the trap" for both kinds | Prompt is now "Which question type is this?"; type cards say "Not quite. It is:"; the tile and screen are "Think like a topper"; the key idea is labelled | 9 |
| "See it" problem scene | Ravi | 4 | The scene drew the image and the rays beyond the lens, giving away the answer | Problem scenes stop the rays at the lens and hide the image (`hideImage`); the givens are on the board | 9 |
| Wrong answer, then a stepping stone | Ravi | 9 | "Question 2 of 15" with "One step back": the count no longer grows | – | 9 |
| Wrong-answer heading and cheer | Ravi | 8 | "Not this time" in the heading and again in Gargi's line | Gargi's line no longer repeats it | 9 |
| Solve it with me | Ravi | 9 | Steps open one by one with "What would you do for step 2?" | – | 9 |
| Explain it back | Ravi | 8 | Gargi repeated the check's first line; two AI notes on one screen | New Gargi line; one AI note per screen | 9 |
| Lesson: chips for the parts of the topic | Kiran | 7 | The current chip was cut off ("Solve with me: w…") | Short labels; several solve chunks are numbered | 9 |
| My skills: our promise | Kiran | 7 | "This week: 6 of 5 days"; the weeks bar was in ink, not peacock teal | "This week: 6 days. You are on plan."; teal bar | 9 |
| A sitting that ended with no answers | Kiran | 5 | "You climbed from level 1 to level 2" when nothing was answered (questions were replaced under an open sitting) | No climb claimed and no plan task ticked; a calm line instead (test added) | 9 |
| Mock with rising level mix | Asha | – | Not walked: the sandbox still has 24 demo questions | Moved to Sprint 19 with the bigger demo bank | – |
| **Average (walked steps)** | | **7.3** | | | **9.0** |

Still to improve (all 9, none below):
- The F and 2F labels in problem scenes are small on a phone.
- "Touch and drag to turn the scene" shows on flat board scenes.

Both are planned for Sprint 21, with the drag-the-object scenes.

### Tracker
`docs/sprints/leader-tracker.md`: Sprint 18 rows marked Built (with what moved), plus the running totals row.

## Sources
- Physics Wallah, Yakeen NEET English 2026 batch page: https://www.pw.live/neet/dropper/batches/yakeen-neet-english-2026-319303
- Physics Wallah, Arjuna NEET 4.0 2026 batch page: https://www.pw.live/neet/class-11/batches/arjuna-neet-4-0-2026-687868
- Springer, segmented videos and learning gains (2024): https://link.springer.com/article/10.1007/s10758-024-09745-2
- Research in Learning Technology, interactive mini-lessons (2023): https://doaj.org/article/dc79a9aa89c04cb1a6c899d6d83788b0
- Oregon State Ecampus, video segmentation and active learning (2023): https://ecampus.oregonstate.edu/research/wp-content/uploads/Dalton-Jager-Rose-Smyth-2023.-White-paper_260310.pdf
