# Sprint 16 — Parametric templates, background question refresh, freshness buffer, dedupe at scale

Status: **start review posted 25 Dec 2026.** Srini asked on 25 Dec 2026 to "continue from sprint 16, go ahead one after other each sub sprint … till sprint 25", so the recommendations below are taken as the decisions unless he changes them.

## Start-of-sprint review

### Requirement
From the sprint plan (S16, Scale):
- parametric templates
- background question refresh
- freshness buffer
- dedupe at scale

Standing promises this sprint serves:
- no duplicate or repeated question for a student;
- the topic question bank refreshes automatically in the background from the syllabus;
- every kind of question at every level.

Added on 25 Dec 2026:
- **3D model licence check.** The model library records each model's source page, licence and credit, refuses NonCommercial, NoDerivatives and ShareAlike models, and shows CC BY credits in the lesson.
- **Languages.** Kannada and English at launch; HQ can add languages later. This changes the language guardrail in `CLAUDE.md`; the build itself is in Sprint 24.
- **Board-exam track dropped.**

### What the leaders do (checked 25 Dec 2026)
- **Physics Wallah:**
  - sells a fixed, faculty-curated bank, with 28,000+ PW-curated questions for daily practice in its NEET dropper series;
  - pushes "most repeated" previous-year questions before each JEE Main attempt;
  - fixed question counts per series (for example 145 tests, 261 PYQ tests).
- **Allen, Aakash:** printed modules and test series with fixed papers; answers and solutions circulate among students soon after.
- **Research on automatic item generation (AIG):**
  - one template can produce many "isomorphic" items (same skill, different surface);
  - in one large-scale case study, only 9 of 23 templates gave equivalent items straight away, 5 needed minor revisions and the rest major ones;
  - so templates must be checked, and the variants measured.

### Their gaps
- **Fixed banks run out.** A student who practises daily for a year meets the same questions again, or memorises answers shared by friends.
- **Repeats are judged by eye.** Two questions with the same skeleton and different numbers count as "new", even though the student learns nothing new.
- **No sign of a bank getting thin.** Supply is planned per book edition, not per student's unseen questions in each chapter, level and question type.
- **Licences are unclear for 3D and visual assets** taken from the web.

### Our recommendations
| For | What we build |
| --- | --- |
| Students | **Parametric templates**:<br>• a checked question becomes a template with variables (ranges, steps, units);<br>• each wrong option carries the formula of the misconception behind it;<br>• MVA works out the answer exactly with its own safe calculator (no AI, no cost);<br>• each variant is a fresh question with new numbers and the same skill;<br>• the template is reviewed once, then its variants publish through the automatic checks |
| HQ, experts | **Making templates.** In HQ → Templates: "Make a template from this question" (the AI proposes the variables and formulas, the expert confirms), or write one by hand. Preview 10 variants before approving |
| Students | **No repeats, properly.** Every question gets a "skeleton" fingerprint that ignores numbers and names, plus a family (its template). A student never meets two questions from the same family or skeleton within the freshness window (HQ setting, default 60 days), across practice, tests and mocks |
| HQ | **Dedupe at scale.** MinHash signatures with LSH buckets, so a new question is compared only with likely look-alikes. Checks run across every topic, linked topics and other exams, not just the same topic, and stay fast with hundreds of thousands of questions. A backfill command signs the existing bank |
| Students, HQ | **Freshness buffer.** For every chapter, level and question type, MVA counts how many published questions an active student has not seen yet. When the median falls below the buffer (default 20, HQ setting), that cell is queued for refresh |
| HQ | **Background refresh.** Every night (3:10 am) the thinnest cells are refilled: first with template variants (free), then with AI generation within a daily budget HQ sets. New questions go through the same checks and the existing publish rule. HQ → Question supply shows thin cells, refills and spend |
| HQ, students | **Model licences.** Source link, licence and credit are recorded for every 3D model. NC, ND and SA models are refused, and CC BY credits appear in the lesson's "Credits" |

### Learning lens
- **Practice that never runs dry:** a student practising daily for a year keeps meeting new questions at their level for every question type, so effort turns into learning rather than recall of an old answer.
- **Same skill, new surface:**
  - numerical patterns (kinematics, current electricity, mole concept, genetics ratios, sequences and series) get endless fresh numbers;
  - wrong options stay tied to real misconceptions, so the "why not B?" feedback still teaches.
- **Toughness keeps climbing:** refill favours the levels just above where active students are, so the ladder never runs out at L4–L5.
- **Not covered here:**
  - measuring whether variants really are equally hard (Sprint 17 item analytics and calibration);
  - templates for diagrams and graphs (Sprint 18 scenes);
  - JEE Advanced multi-correct and matrix-match templates (Sprint 21).

### Learner promises
- **Adaptive toughness:** refill favours the next level up for active students, so a right answer always has a harder fresh question waiting.
- **Cheering:** when a chapter's questions run thin for a student who has practised a lot, Gargi says so as a win ("you've worked through every question type here: fresh ones are on the way").
- **Tips:** variants keep each pattern's trap, so morning and night tips about traps stay true for every new variant.

### Proposed sub-sprints
- **16A** Parametric templates: model, safe calculator, variants, HQ → Templates (make from a question, preview, approve)
- **16B** Dedupe at scale: skeleton fingerprint and family, MinHash/LSH signatures, cross-topic and cross-exam checks, backfill; no-repeat by family and skeleton for students
- **16C** Freshness buffer and background refresh: supply per cell, nightly refill (templates first, then AI within budget), HQ → Question supply, Gargi's line
- **16D** Model licences and credits
- **16E** End review

## Progress — Sprint 16A (templates)

Done (25 Dec 2026):
- **Safe calculator** (`App\Support\SafeMath`): numbers, + − × ÷ % ^, comparisons, sqrt, logs, trig in radians and degrees, n!, nCr, nPr. No code is ever run; anything unknown is refused.
- **Templates** (`question_templates`, HQ → Templates): variables with ranges or choices, derived values, conditions, the answer formula, up to three wrong-option formulas each with *why it tempts*, hints and solution steps with placeholders.
- **Make a template** on any single-answer or numerical question in the review queue: the AI proposes the variables and formulas; the expert checks them, looks at ten variants and approves once. Experts work only in their own subjects.
- **Checks before approval**: every formula uses known names; at least 20 of 30 draws give a clean variant; no wrong option equals the answer; no placeholder left in the text.
- **Variants**: MVA works out every answer itself, so variants are saved approved with `independent_solve: computed`; each has a unique variant key, and a variant close to an official past question or to a question outside its template is skipped.
- Editing an approved template sends it back to draft; retiring stops new variants.
- CI dependency audit fixed (composer updates; two npm/pip advisories with no usable fix are allow-listed with reasons and review dates in `docs/security/audit-allowlist.json`, checked by `scripts/check_audit.py`).
- Backups test pinned to a fixed Monday so weekly-copy pruning gives the same result on every date.

## Progress — Sprint 16B (duplicates at scale)

Done (25 Dec 2026):
- **Skeleton**: each question is also stored with every number replaced, so "the same question with new numbers" is recognised.
- **Families**: one template, or one skeleton, is one family (`questions.family_key`).
- **Across every topic and exam**: MinHash buckets (64 hashes, 16 bands) for every question and official past question (`question_bands`). The duplicate check compares the question's own topic plus every question or past question that shares a bucket, so it stays fast as the bank grows. Copies of official past questions are found in any topic.
- **No repeats by family**: practice gives a student one question of a family at a time, never two in a sitting, and none within 60 days (HQ → Planner and practice rules, "Same question with new numbers after"), while other questions remain.
- **Backfill**: `php artisan mva:question-index --scan` builds skeletons, families and buckets for the whole bank. It holds the newer copy of any pair for HQ (unless an expert approved it, which is only reported) and always holds copies of past questions. Run it once after deployment and after big imports; it is safe to repeat.

## Progress — Sprint 16C (freshness buffer and nightly refill)

Done (25 Dec 2026):
- **Cells**: every chapter × level × question type. For each cell MVA counts the live questions a typical active student (practised the chapter in the last 30 days) has not seen yet, using the median. With no active student, it counts every live question.
- **Buffer**: 20 fresh questions per cell (HQ setting). Cells below it are thin.
- **Nightly refill at 3:10 am** (`mva:question-supply`): thinnest cells first, and the level just above where active students are, so toughness keeps climbing. Template variants come first (free), then AI generation within the nightly budget (default ₹300, estimated per question). New questions go through the usual checks and publish rule.
- **HQ → Question supply**: thin cells, all cells, the last 14 nights (template variants, AI questions requested, estimate) and the rules, with "Refill now".
- **Gargi's cheer**: when a student has worked through nearly every live question in a chapter, the practice summary says so as a win and promises fresh questions.
- **Family rule in tests and mocks too**: papers avoid two questions of one family, and questions from a family the student met within the window.

## Progress — Sprint 16D (model licences and credits)

Done (25 Dec 2026):
- Every 3D model now records **where it came from** (page link), its **licence** and the **author** to credit.
- **Accepted licences:** CC0, public domain, CC BY 4.0 / 3.0, models bought or generated under our CGTrader account, and models made by MVA. **NonCommercial, NoDerivatives and ShareAlike are refused** at upload and when editing.
- New upload source "Free library (NIH 3D, Smithsonian, NASA, Sketchfab CC0 / CC BY)". It needs the licence and page link, and CC BY also needs the author.
- **Approval waits for the licence:** a model without complete licence information cannot be approved for lessons. The model page has a "Licence and credit" section for adding it later.
- **Credits in lessons:** CC BY models carry a credit line ("3D model “Animal cell” by AnatoCells, CC BY 4.0 (link). Labels and colours changed by MVA.") shown on the lesson's last scene in the app, and offline too.
- Agreed 25 Dec 2026 and added to the sprint plan: personal skill score and readiness, stepping-stone questions, question-type map and gentle daily habit (Sprint 17); solve-with-me guided steps (Sprint 18). Guardrail added to CLAUDE.md.

## End-of-sprint review (25 Dec 2026)

### Requirements status
| Requirement and agreed addition | Status |
| --- | --- |
| Parametric templates: variables, answer formula, misconception distractors, reviewed once | Built: 16A (#72). `TemplatesTest`, `SafeMathTest` |
| Safe calculator: no AI, no code run | Built: 16A. Unsafe input refused (tested) |
| Make a template from a checked question (AI proposes, expert approves) | Built: 16A. Offline mode gives a marked starting point |
| Skeleton fingerprint and family; no repeat within the window | Built: 16B (#73). Practice, tests and mocks (16C). `DedupeTest` |
| Duplicate check across topics, exams and past papers at scale | Built: 16B. MinHash buckets; `mva:question-index --scan` |
| Freshness buffer per chapter, level and question type | Built: 16C (#74). `SupplyTest` |
| Nightly refill 3:10 am: templates first, AI within budget | Built: 16C. HQ → Question supply |
| Gargi's cheer when a chapter is nearly worked through | Built: 16C. Practice summary, app |
| Model licences, credits; NC, ND and SA refused | Built: 16D (#75). `ModelLibraryTest` |
| CI dependency audit failing on #71 | Fixed: 16A. Allow-list with reasons and review dates |
| Agreed 25 Dec: skill score, stepping stones, question-type map, daily habit | Moved to Sprint 17 (in the sprint plan) |
| Agreed 25 Dec: solve-with-me guided steps | Moved to Sprint 18 (in the sprint plan) |
| JEE Advanced keys | Waiting, partly: 2020–2024 both papers and 2025 Paper 1 received; 2025 Paper 2 and 2026 still missing (provisional until then) |
| NEET 2026 re-exam (21 June) paper and key | Waiting for Srini |
| 3D models | Arriving: Biology list sent; Chemistry, Physics and Maths lists next |

### Where MVA stands against the leaders
- **Physics Wallah, Allen and Aakash** sell fixed banks and printed modules, and those run out for students who practise every day. MVA now makes checked fresh variants every night, with answers worked out exactly and the "why it tempts" note kept on every wrong option.
- **Repeats:** the leaders treat "same question, new numbers" as new. MVA treats it as one family, keeps it to one question at a time, and checks for copies across every topic, exam and past paper.
- **Supply:** the leaders plan banks per edition. MVA watches what real students have not yet seen and tops up the thin spots, starting with the level just above where students are.
- **Assets:** MVA records the licence and credit of every 3D model and refuses licences it cannot use.

### Learning lens
- Students who practise daily never run dry. Each refill brings new numbers for the same skill, so they learn the method, not the answer.
- The same misconception can come back in a fresh question, so a trap is truly learned rather than remembered.
- Still open: the personal skill score with "focus here next", stepping-stone questions after a wrong answer (S17), and guided solve-with-me (S18).

### Learner promises
- **Adaptive toughness:** refill favours the next level up for active students, so a right answer always has a harder fresh question waiting.
- **Cheering:** Gargi turns a worked-through chapter into a win and promises fresh questions.
- **Morning and night tips:** unchanged; template variants carry the same "why it tempts" notes that feed the trap tips.

### Gap scorecard
Added 25 Dec 2026 (Srini asked for scores on every sprint). 0–10: how well a rural student with no coaching is served.

| Gap | Leaders | MVA now | What MVA added |
| --- | --- | --- | --- |
| Question banks run out for daily practisers | 5 | 8 | Parametric templates: checked variants with exact answers and "why it tempts" kept |
| "Same question, new numbers" counted as new | 3 | 8 | Skeleton fingerprint and families; one per family at a time; 60-day window |
| No signal when a chapter runs thin for real students | 3 | 8 | Freshness buffer per chapter, level and type; nightly refill, templates first |
| Unclear licences on 3D and visual assets | 6 | 9 | Licence, credit and source recorded; NC, ND and SA refused; CC BY credits in lessons |
| **Average** | **4.3** | **8.3** | |

MVA's scores stay below 10 until content exists at scale and real students have used it.

### Tracker
`docs/sprints/leader-tracker.md` Sprint 16 rows are marked Built, with the end-of-sprint learning-lens note.

## Sources
- PW NEET dropper test series (28,000+ PW-curated questions): https://www.pw.live/neet/dropper/test-series/6954b7aace1b36409b47b25a-online
- PW JEE dropper test series (fixed series counts): https://www.pw.live/iit-jee/dropper/test-series
- PW, JEE Main 2026 repeated questions: https://www.pw.live/iit-jee/exams/jee-main-2026-repeated-questions-april-attempt
- Fu and Choe (2022), An Evaluation of Automatic Item Generation (via NYU IFP): https://ifp.nyu.edu/?p=1647275
- Automated Item Generation and item variants (UK MSC study): https://www.ncbi.nlm.nih.gov/pmc/articles/PMC10496230/
