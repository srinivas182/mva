# Sprint review template

Every sprint doc (`sprint-NN.md`) uses these headings. `scripts/check_sprint_reviews.py` fails CI if one is missing. The start review is posted in chat and approved by Srini **before** any building starts; the end review is posted in chat after the last merge.

## Start-of-sprint review

### Requirement
What the sprint plan says, plus anything Srini added.

### What the leaders do
Allen, Aakash, Physics Wallah, Unacademy, Vedantu, SATHEE (and others where relevant). Facts checked on the date shown, with sources.

### Their gaps
Where they fall short for rural NEET and JEE students.

### Our recommendations
What MVA builds to do better, as a table: for whom, what we build.

### Learning lens
How this sprint makes learning engaging and interactive, so students grasp concepts and are trained for every scenario and question type. Name the question types and scenarios touched, and any that this sprint cannot cover yet (with the sprint that will).

### Learner promises
- Adaptive toughness: rises when answers are right.
- Cheering when a day or week goes down.
- Morning and night tips: what to follow, where students make mistakes or fall into traps.

## End-of-sprint review

### Requirements status
Every requirement and agreed addition: built / partly / moved / waiting, with where and how it was verified.

### Where MVA stands against the leaders
Leader by leader, or gap by gap: what they do, what MVA now does.

### Learning lens
What students can now do that they could not before; question types and scenarios now trained; what is still open.

### Learner promises
How each of the three promises shows up in what was built.

### Gap scorecard
From Sprint 16 (agreed 25 Dec 2026). Every gap the sprint targeted: the leaders' score and MVA's score now (0–10, where 10 means a rural student with no coaching is fully served), and what MVA added to close it. Give the averages, and add them to the running totals in `leader-tracker.md`.

### Learner walkthrough
From Sprint 17 (agreed 25 Dec 2026). Use the app as three learners: Ravi (rural Class 12, low-cost Android, patchy 3G, Kannada first, weak in Physics), Asha (strong, aiming high in NEET) and Kiran (JEE, just failed a topic test). Walk the journey this sprint touches: lesson, checkpoint, practice, a wrong answer, "why not B?", notebook, flashcards, tips, test, results. Score each step 1–10 on: easy to start, clear in 10 seconds, really explains, makes me want to continue, encouraging after a mistake, quick to answer a doubt, works offline and slow, readable in Kannada, looks like Mayura, no dead ends. Anything below 9 is fixed before the last merge. Include the scorecard (before and after fixes, with the average) and screenshots in `docs/sprints/walkthroughs/sprint-NN/`.

### Tracker
Update `docs/sprints/leader-tracker.md` (rows for this sprint, statuses, the learning-lens table).
