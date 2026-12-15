# Sprint 5 — Practice ladder, mistake notebook, flashcards, examiner card

Approved by Srini on 13 Dec 2026 ("I agree to all your recommendations").

## Start-of-sprint review

### What the leaders offer for practice (checked 13 Dec 2026)
- **Allen:** adaptive quizzes, an Improvement Book for re-attempting mistakes, flashcards; tests end with an All India Rank.
- **Physics Wallah (PW Pi):** quizzes after lectures, downloadable notes, "Ask AI" for doubts.
- **Aakash Digital 2.0:** AI performance analysis after tests, progress tracking.
- **SATHEE (free):** mocks and practice with AI tutors.

Sources: as listed in the Sprint 4 review (allen.in, pw.live, aakash.ac.in, the SATHEE Google Play listing).

### Their gaps
- Practice sets are fixed by batch, not by the student's answers.
- The solution is shown only for the right option, so the student never learns why the wrong option was tempting.
- Students re-attempt mistakes when they remember to; nothing brings a mistake back on a schedule.
- No signal of how sure the student was, so lucky guesses look like learning.
- Ranks after every test.
- Practice needs a connection.

### What makes MVA unique in this sprint
| For | What we build |
| --- | --- |
| Students | A ladder L1 (basics) to L5 (beyond the exam): a right answer, without a hint and not a guess, moves up a level; two wrong in a row move one level down, so the student builds back up |
| Students | Every question type the examiner uses on the chapter, in turn, and every answer format (one answer, more than one, numerical, integer) |
| Students | Two-step hints, a worked solution, and "why not B?" for every wrong option |
| Students | "How sure are you?" (Sure / Think so / Guessing), optional. Sure-but-wrong answers are misconceptions and come first in the notebook |
| Students | A mistake notebook that fixes itself: every wrong answer comes back after 1, 3, 7 and 14 days until it is right twice in a row; sorted by why it went wrong |
| Students | Flashcards with spaced repetition, offline; the examiner card for every chapter (what gets asked, traps, time savers, every question type with how often it appeared in past papers) |
| Students | Offline practice packs, with answers encrypted on the phone; answers sync when back online |
| Subject experts | Nothing changes for them: only approved questions, hints, solutions and "why not" notes reach students |
| HQ | Practice rules: questions per sitting, levels, step-down rule, how many mistakes mix in, return days |

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- This is the sprint where every question type is trained: each chapter cycles through every pattern the examiner uses and every answer format (one answer, more than one, numerical, integer) on the L1–L5 ladder.
- Learning from mistakes is built in: two-step hints, worked solution, "why not B?", sure-but-wrong first, and mistakes returning until right twice.
- Flashcards and the examiner card keep traps and time savers in front of the student.
- Not covered here: JEE Advanced paragraph and matrix-match formats and partial marking (Sprint 21).

### Learner promises
- **Adaptive toughness:** the level rises with every confident right answer.
- **Cheering:** Gargi's words after every answer ("Two tricky ones in a row. The next one is a step easier…"); a kind summary with the level climbed, never a score or rank.
- **Tips:** the examiner card's traps and time savers feed the morning and night tips (sending starts in Sprint 7).

## Decisions (13 Dec 2026)
1. Offline practice packs with answers encrypted on the phone.
2. Confidence tap on every practice question, with skip.
3. 15 questions per practice sitting by default, changeable by HQ.

## Parts
- **5A:** practice engine, mistake notebook, flashcards and examiner card (API), HQ practice rules, demo questions.
- **5B:** practice screens in the app.
- **5C:** mistake notebook and flashcard screens.
- **5D:** offline practice packs; end-of-sprint review.

## Progress — Sprint 5A (13 Dec 2026)

**Practice engine** (`Services/Learning/Practice.php`):
- **Questions:** only expert-approved ones.
- **Picking the next question:**
  - the level wanted, or the nearest;
  - the question type met least;
  - a varied answer format;
  - new questions before repeats;
  - a question answered right stays away for 21 days while others remain.
- **Level rule:** `Practice::nextLevel`, shared with the app for offline practice.
- **Hints:** given one at a time, and counted on the server.
- **Feedback after each answer:**
  - the answer and the worked solution;
  - "why not" for every wrong option;
  - the level change and Gargi's words.
- **Starting level:**
  - the plan task's level for a first sitting;
  - where the last sitting finished, after that;
  - one step lower for a revision.
- **Mistakes in practice:** due mistakes from the chapter are mixed in every fourth question.
- **End of a sitting:** a finished sitting ticks off the plan task. The summary has no score, percentage or rank.

**Mistake notebook** (`Mistakes.php`):
- returns after 1, 3, 7 and 14 days;
- fixed after two right answers in a row;
- sure-but-wrong mistakes first;
- the student tags the cause (idea, formula, calculation, misread, trap, rushed, guessed), and the notebook is grouped by cause;
- a separate "mistake round" works through everything due.

**Flashcards** (`Flashcards.php`):
- unlock when a chapter is started;
- Leitner boxes, coming back after 1, 1, 3, 7, 14 and 30 days;
- 20 cards a day.

**Examiner card:** approved card and traps, plus every question type of the chapter, with how often it appeared in past papers and whether the student has met it.

**API:**
- `GET practice`;
- `POST practice/sessions` (practice, revise, mistakes);
- `GET practice/sessions/{id}`;
- `POST practice/sessions/{id}/hint`, `/answers`, `/stop`;
- `POST practice/attempts/{id}/cause`;
- `GET mistakes`;
- `GET units/{id}/examiner`;
- `GET flashcards`, `POST flashcards/review`.

Each student action has its own rate limit.

**HQ:** "Planner and practice" page, with the practice rules and the mistake return days.

**Demo content:** `php artisan db:seed --class=DemoPracticeSeeder`. It adds, on the convex lens chapter, all marked demo:
- 18 questions across L1–L5 and six question types, including one never seen in past papers;
- single, multiple, numerical and integer answers;
- 8 flashcards, 3 traps and an examiner card.

**Tests:** `PracticeTest` has 13 tests covering:
- no answer before checking;
- the ladder up and down;
- hints;
- "why not";
- the 1/3/7/14 return days;
- plan tick and summary;
- stopping early;
- flashcards;
- the examiner card;
- privacy;
- every type in one sitting;
- mixing in mistakes;
- HQ rules.

Full backend suite: 146 passed.

## Progress — Sprint 5B (13 Dec 2026)
- **Practise tab:**
  - today's practice and revision from the plan, each with Start;
  - every chapter with approved questions, showing:
    - the level reached on a small ladder;
    - a bar of question types met (for example, "3 of 6 question types met");
    - Practise and Examiner card buttons.
- **Practice sitting** (`app/practice.tsx`):
  - **Band:** the chapter, "Question 4 of 15", a progress bar, and the ladder of five rising steps lit to the level (the new step lifts when the level goes up; still with reduced motion).
  - **Tags** on the question: Demo, Back from your notebook, and the examiner's question type.
  - **Before checking:**
    - two-step hints ("Need a hint?", then "One more hint");
    - an optional "How sure are you?" (Sure / Think so / Guessing);
    - "Not learnt yet" and Check.
  - **After checking:**
    - Right! or Not this time, with Gargi's words;
    - the right option ticked and the student's choice marked;
    - "Why not B?" under every wrong option;
    - the worked solution steps and the idea;
    - for a new mistake, "Why did this one go wrong?" chips and the date it comes back.
  - **Summary:** the climb (Level 2 → 4), question types met, mistakes in the notebook and mistakes fixed, then how many were answered right. No percentage or rank.
- **Examiner card screen:** what gets asked, every question type (past-paper count or "Not asked yet: be ready for it", met or not met), traps with why students fall and how to avoid them, and time savers.
- **`lib/ladder.ts`:** the level rule and answer check, the same as the server's (used offline in 5D), with tests.
- **Checked on the web build:** sign-in, starting check, Practise tab, examiner card, hints, confidence, right and wrong feedback, cause tag, stop and summary.

## Progress — Sprint 5C (13 Dec 2026)
- **Practise tab:** two tiles at the top:
  - **Mistake notebook:** mistakes to fix today, or how many are in the notebook;
  - **Flashcards:** cards due today.

  A tile has a gold edge when something is due.
- **Mistake notebook screen:**
  - **Header:** to fix today, in the notebook, and fixed.
  - **Mistakes grouped by why they went wrong:** "Not sorted yet" for untagged ones.
  - **Each mistake shows:**
    - the question;
    - "You were sure" (a misconception: these come first);
    - "Right once: one more";
    - "Due today" or the day it comes back;
    - the chapter.
  - **Fixed recently:** a list of mistakes that have left the notebook.
  - **"Fix 3 now":** starts a mistake round.
- **Flashcards screen:**
  - one card at a time, counted "1 of 8";
  - tap to turn the card;
  - Knew it (comes back later) or Not yet (comes back tomorrow);
  - five small bars show how well the card is known;
  - an end screen with how many cards are well known.

  The turn animation is skipped when reduced motion is on, and there is no score.
- **Fix:** the Practise tab now counts new flashcards from a newly started chapter before the deck is opened (it showed 0). A test covers it.
- **Checked on the web build:** Practise tiles, the notebook with due mistakes, a mistake round, a flashcard front and back, and "Knew it".

## Progress — Sprint 5D (13 Dec 2026)
- **Offline practice pack** (`GET units/{id}/practice-pack`):
  - up to 80 approved questions for a chapter, with answers, two-step hints, solutions, "why not" notes, question types and the practice rules;
  - the level the student had reached.
- **Saving packs on the phone:**
  - packs are downloaded with the overnight lesson downloads (same Wi-Fi and mobile-data rule) for every practice and revision task in the next 3 days;
  - each pack is kept encrypted (AES-256-GCM, key in secure storage), works for 7 days, and is wiped on sign-out;
  - the web app never stores packs.
- **Practising offline** (`lib/offlinePractice.ts`): when there is no signal and the pack is on the phone, the same practice screen runs from the pack:
  - the same question choice and ladder rule as the server;
  - hints, the confidence tap, the worked solution and "why not";
  - cause tags;
  - a note that answers are sent when back online.
- **Sync** (`POST practice/sync`):
  - offline answers wait in the outbox and are sent when the phone is back online;
  - the server checks every answer again (the phone's check is never trusted) and applies the same ladder and mistake notebook;
  - each answer is saved only once, even if sent twice;
  - questions from another chapter are ignored;
  - a sitting stopped early leaves its plan task in the plan.
- **Tests:**
  - backend: 3 new tests (pack contents, approved only, sync once, server re-check, notebook, plan task); full suite 149 passed;
  - app: offline engine and pack-choice rules; 22 tests pass;
  - a live round trip against the local API: 30-question pack, 6 answers given offline, level 1 → 5, sync saved 6, a repeat sync saved 0.

## End-of-sprint review — Sprint 5 (13 Dec 2026)

### Status of every requirement and agreed addition
| Requirement | Status |
| --- | --- |
| Adaptive practice ladder L1–L5, toughness rising with right answers | Done (5A server, 5B app, 5D offline: same rule everywhere) |
| Every question type and answer format | Done: question types taken in turn; one answer, more than one, numerical and integer answers |
| Two-step hints | Done; counted on the server, and a right answer after a hint does not move the level up |
| Worked solutions and "why not B?" (reason for each wrong option) | Done for every wrong option; generation already requires a reason for each |
| Confidence tap, with skip (decision 2) | Done: Sure / Think so / Guessing, optional; sure-but-wrong first in the notebook |
| 15 questions per sitting, HQ can change it (decision 3) | Done: HQ → Planner and practice |
| Mistake notebook that fixes itself | Done: returns after 1/3/7/14 days, fixed after 2 right in a row, grouped by cause, mixed into practice, mistake rounds |
| Spaced revision | Done: revision tasks start a level lower; mistakes and flashcards on spaced schedules |
| Flashcards | Done: Leitner boxes, 20 a day, unlock with the chapter |
| Examiner card | Done: what gets asked, every question type with past-paper counts and met / not met, traps, time savers |
| Offline practice with answers encrypted on the phone (decision 1) | Done (5D); checked again by the server on sync |
| Kind consistency: no streak resets, no score or rank | Done: summaries show the climb and what to fix; no percentage, rank or streak |
| Only expert-approved content reaches students | Kept: only approved questions, cards, traps and examiner cards are served or packed |

### Learner promises
- **Adaptive toughness:** rises with every confident right answer; two misses in a row step down one level so the student builds back up.
- **Cheering:** Gargi's words after every answer and in every summary; nothing about a lost streak.
- **Morning and night tips:** the examiner card's traps and time savers are ready as tip material (sending starts in Sprint 7).

### What leaders do and where MVA now stands
- **Allen:** has an Improvement Book and flashcards. MVA brings mistakes back on a schedule until fixed, and adds the reason for each wrong option and the confidence signal.
- **PW and Aakash:** analyse after tests. MVA changes the very next question as the student answers.
- **No leader shows the student:**
  - every question type of a chapter with how often it appeared in past papers, and which ones they have met;
  - practice that works without a signal, with the answers kept encrypted on the phone.

### Still open (not blocking)
- **Check on a real Android phone:** offline packs, the outbox and the overnight background task (carried over from Sprint 4).
- **Content:** real questions are generated and expert-approved after deployment. The demo questions stay clearly marked.
- **Reviewer view:** the "why not" reasons already show in question review (Sprint 1). A side-by-side view of what students chose most is planned with analytics (Sprint 9).
- **Price decision and the AI key in HQ** after deployment (carried over).

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Built: ladder L1–L5 over every pattern; four answer formats; hints, solutions, "why not"; confidence; self-fixing notebook; flashcards; examiner card; offline packs.
- Open: paragraph and matrix-match formats (Sprint 21); explain-it-back and examiner exercises (Sprint 18).

## Sprint 5E — Open publishing with student reports (13 Dec 2026)

**Decision (Srini, 13 Dec 2026):** there are not enough experts to review everything before launch. Content goes live, and students and experts using the app report problems, which we fix. This replaces the rule "no content reaches students without subject-expert approval" (CLAUDE.md updated).

**The switch:**
- HQ → Student reports → Publishing has "Expert approval before students see content", **off** by default.
- **Off:**
  - content goes live once it passes the automatic checks;
  - questions that failed a check (independent solve disagreed, near-duplicate, outside the syllabus) and 3D models that failed their model check still wait for HQ;
  - rejected content never shows.
- **On:** only expert-approved content reaches students, the original rule.
- One rule (`Services/Content/Publishing.php`) is used by every place that shows content: practice, offline packs, the starting check, lessons, 3D scenes and models, videos, flashcards and examiner cards.

**Report a problem:**
- **Where it appears:** after checking a question, on every lesson scene, on a turned flashcard, and on the examiner card.
- **Quick reasons:** wrong answer, not clear, spelling, 3D looks wrong, something else, plus an optional note.
- **Repeats:** one open report per student per item.

**Auto-pause:**
- when 3 different students report the same item (HQ can change the number), it is hidden from everyone until it is fixed;
- a hidden lesson scene plays as captions.

**HQ → Student reports** (HQ and subject experts):
- open reports grouped by item, most-reported first, with reasons, notes, "Hidden from students", and Open and fix;
- each item can be closed as Mark fixed, Nothing wrong, or Remove from students;
- experts can fix reports but cannot change the switch.

**After a fix:**
- the students who reported the item see "A problem you reported is fixed. Thank you!" on the Me tab, with all their reports and what happened to each;
- when a question's answer key is fixed, earlier practice and starting-check answers are checked again, and mistakes from answers that were right after all leave the notebook.

**Tests:**
- `ReportsTest`: 4 tests;
- open mode in `LessonApiTest`;
- strict-mode tests now turn the switch on;
- backend: 154 passed; app: 22 passed.

**Checked on the web build:** report from a question, the HQ queue, Mark fixed, and the thank-you on the Me tab.
