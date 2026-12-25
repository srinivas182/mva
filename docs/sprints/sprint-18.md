# Sprint 18 — Topic videos without avatars, board and slide scenes, solve-with-me, explain-it-back

Status: **approved by Srini on 25 Dec 2026** ("Go ahead. Agreed. Complete all sprints in order"), including the improvement promise as worded.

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

## Sources
- Physics Wallah, Yakeen NEET English 2026 batch page: https://www.pw.live/neet/dropper/batches/yakeen-neet-english-2026-319303
- Physics Wallah, Arjuna NEET 4.0 2026 batch page: https://www.pw.live/neet/class-11/batches/arjuna-neet-4-0-2026-687868
- Springer, segmented videos and learning gains (2024): https://link.springer.com/article/10.1007/s10758-024-09745-2
- Research in Learning Technology, interactive mini-lessons (2023): https://doaj.org/article/dc79a9aa89c04cb1a6c899d6d83788b0
- Oregon State Ecampus, video segmentation and active learning (2023): https://ecampus.oregonstate.edu/research/wp-content/uploads/Dalton-Jager-Rose-Smyth-2023.-White-paper_260310.pdf
