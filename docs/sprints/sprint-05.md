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
