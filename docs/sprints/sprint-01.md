# Sprint 1 — Content pipeline v1

## Requirement
Turn an uploaded syllabus and past papers into expert-approved learning content for two pilot chapters:
1. **Exam setup** in HQ: NEET UG 2026 (later JEE Main, JEE Advanced) with subjects, marking scheme and paper layout as settings.
2. **Curriculum tree from the syllabus PDF:** subject → unit → topic → learning objective, editable by HQ.
3. **Pattern catalogue from past papers:** every past question tagged to topic, question type, difficulty, concept and trap; shows which patterns appear most and which never yet appeared.
4. **Generation:** per topic — notes, flashcards, tips and traps, examiner card, lesson script and scene plan, and a question set covering every pattern at levels L1–L5 with hints, step-by-step solutions and a reason for every wrong option.
5. **Automatic checks:** an independent second solve of every question; answer mismatch, duplicate, out-of-syllabus and readability checks.
6. **Review queue:** subject experts approve, edit or reject each item; nothing reaches students without approval; every decision recorded.

## Inputs received
- **NEET UG 2026 syllabus** — official NMC (UGMEB) notice dated 22 Dec 2025, 18 pages: Physics 20 units, Chemistry 20 units, Biology 10 units.
  Finding: the PDF has government office footers mixed into the text mid-page. The parser must strip these, and HQ must confirm the tree before it is used.
- **JEE Main 2027 syllabus** — official, 17 pages. Paper 1 (B.E./B.Tech.): Mathematics 14 units, Physics 20 units, Chemistry 20 units. The file also covers Paper 2A (B.Arch.) and 2B (B.Planning), which are outside MVA's scope and will be skipped. Physics and Chemistry units match NEET unit by unit, so shared topics can reuse content with exam-specific questions.
- **JEE Advanced 2026 syllabus** — official, 16 pages (same as 2025): Chemistry, Mathematics, Physics. It uses topic headings, not numbered units, so the importer must handle both styles. It includes topics that are not in the current NEET and JEE Main syllabi, such as solid state, surface chemistry, hydrogen, isolation of metals, qualitative analysis, polymers, environmental chemistry and X-rays (Moseley's law); these are tagged *Advanced only*. The 2027 syllabus must be checked when it is published.
- **Past papers, last 10 years** — Srini to download: NEET and JEE Main from NTA, JEE Advanced from the official JEE Advanced website, each with the final official answer key.

The syllabus importer will load all three — NEET 2026, JEE Main 2027 Paper 1 and JEE Advanced 2026 — into one linked topic map: shared topics carry one set of lessons, each exam gets its own questions, and Advanced-only topics are flagged. Generation stays limited to the two NEET pilot chapters; JEE content production starts in Sprints 19–20.

## Proposed pilot chapters
| Subject | Unit | Why |
| --- | --- | --- |
| Physics | Unit 16 Optics — ray optics part (mirrors, refraction, lenses, prism, TIR, instruments) | Numerical-heavy, many question patterns, strong 3D value (ray paths) |
| Biology | Unit 3 Cell Structure and Function — cell and organelles part | High-weightage, diagram-heavy, good 3D value, low anatomy risk |

## What the market leaders do
- Allen and Aakash: faculty-written modules and daily practice sheets; large test series with all-India ranks.
- Physics Wallah: recorded lectures plus chapter-wise practice sheets at low price.
- Unacademy: educator-led courses and practice; content quality varies by educator.

## Their gaps
- Fixed, finite question sets: strong students run out, others repeat the same questions.
- Questions are rarely tagged by pattern, trap or misconception, so practice is not targeted.
- Updating content after a syllabus change is slow and manual.
- Wrong answers get a solution, but rarely an explanation of *why that option was tempting*.

## How MVA does better in this sprint
- **Coverage by pattern, not by count:** each topic lists every pattern the examiner can ask; generation fills gaps until every pattern has questions at all five levels.
- **Every wrong option has a reason**, tied to a misconception, so practice repairs the thinking behind mistakes.
- **Examiner card per topic:** what gets asked, common traps and time-saving tricks — students learn to think like the paper setter.
- **Syllabus change = regenerate the affected topics only**, with expert review.
- **Two independent solves plus an expert** before any question is live.

## Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Every question type the examiner uses is listed per topic as a pattern (single answer, assertion–reason and statement types, numerical, more than one correct), and generation fills each pattern at all five levels, so students meet every kind of question, not only the common ones.
- Every wrong option carries the misconception behind it, so a mistake teaches something.
- The examiner card per topic (what gets asked, traps, time savers) lets students think like the paper setter.
- Not yet: nothing for students to touch; the content waits for Sprint 5's practice screens.

## Learner promises in this sprint
- **Adaptive toughness:** five levels per pattern make the ladder in Sprint 5 possible.
- **Cheering:** none for students yet.
- **Tips:** traps and time savers on the examiner card feed the morning and night tips (Sprint 7).

## Deliverables and done-criteria
| Item | Done when |
| --- | --- |
| Exam, subject, curriculum and content tables, versioning, approval records | Migrations and tests pass |
| Syllabus upload → curriculum tree (with footer clean-up) → HQ edit and confirm | NEET 2026 produces 50 units, JEE Main 2027 Paper 1 produces 54, JEE Advanced 2026 loads all its topic headings; HQ can correct any line; shared topics linked and Advanced-only topics flagged |
| Past-paper import → questions tagged by topic and pattern | Pilot chapters' past questions all tagged; pattern frequency view |
| Generation worker (notes, flashcards, tips/traps, examiner card, script, scene plan, questions L1–L5) | Pilot chapters fully generated |
| Automatic checks | Independent-solve mismatch, duplicate and out-of-syllabus flags shown in queue |
| Expert review portal | Approve / edit / reject with comments; approved items locked and versioned |
| Leader review at sprint end | Status of every item above |

## Not in Sprint 1
Videos, 3D scenes and HeyGen clips (Sprint 2); student app content screens (Sprint 4); integrations page (Sprint 3 — Sprint 1 uses local storage and a config key for the AI model).

## Needs from Srini
1. Approve the two pilot chapters (or name others).
2. Past papers (last 10 years, with final official answer keys).
3. One Physics and one Biology subject expert for review in week 2.
4. AI model API account (key goes in local config for now).

---

# End of sprint

## End-of-sprint review — Sprint 1

## What was built
| Requirement | Status | Where |
| --- | --- | --- |
| Exam setup with answer types and marking as settings; NEET UG, JEE Main, JEE Advanced seeded | Done | `/hq/exams`, `ExamSeeder` |
| Syllabus PDF → curriculum tree with stamp/header removal; HQ edits and confirms | Done — tested on the three official PDFs: NEET 2026 = 50 units, JEE Main 2027 Paper 1 = 54 units (Papers 2A/2B skipped), JEE Advanced 2026 = 53 topic headings incl. Advanced-only topics | `services/ai-media/app/syllabus.py`, `/hq/syllabus-imports/{id}` |
| Re-import merges without deleting; reports changed units | Done | `SyllabusImporter` |
| One topic map across exams: shared topics share one lesson pack, own questions per exam | Done — automatic linking plus manual link/unlink with suggested matches | `TopicLinker`, topic page |
| Past-paper import → questions, answers from the official key, two-stage tagging (unit, then topic) with pattern and difficulty; HQ completes unreadable questions | Done — splitter tested on standard NTA layouts; to be tuned on the real papers when uploaded | `/hq/exams/{id}/papers` |
| Pattern catalogue: frequency in past papers, never-asked patterns, coverage per level | Done | `/hq/exams/{id}/patterns`, topic page grid |
| Generation: patterns, lesson pack (notes, key formulas, flashcards, tips, traps, examiner card, lesson script + scene plan + 3D models needed), questions for every pattern × L1–L5 with misconception per wrong option, hints, solutions | Done | `ContentGenerator`, `services/ai-media/app/ai/` |
| Automatic checks: independent solve, duplicate (incl. against past papers), in-syllabus, readability | Done | `QuestionChecker`, `DuplicateDetector` |
| Expert review: approve / ask for changes / reject with reason / edit (new version, checks re-run); subject-scoped experts; full decision and version history | Done | `/review` |
| Roles: HQ admin, subject expert | Done (Sprint 3 adds full roles) | `mva:portal-user` |
| Two pilot chapters generated | **Waiting** for the AI provider key — pipeline verified end to end in offline mode on the real NEET syllabus (Optics topic: 6 patterns × 5 levels × 2 = 60 questions + lesson pack) | — |

Tests: 57 backend tests (301 assertions), 24 AI-service tests including the three official syllabi.

## Leaders vs MVA after this sprint
| | Allen / Aakash / PW / Unacademy | MVA now |
| --- | --- | --- |
| Question supply | Fixed printed/online banks; repeat for strong students | Generated on demand per pattern and level; duplicate check against own bank and past papers |
| Coverage | By chapter and count | By examiner pattern × five levels, gaps shown in red |
| Wrong answers | Solution only | Every wrong option carries the misconception behind it |
| Exam-setter view | Faculty know-how, not visible to students | Examiner card per topic and pattern catalogue with past-paper frequency |
| Syllabus change | Manual rewrite | Re-import shows changed units; regenerate only those |
| Quality gate | Faculty review, varies | Two independent solves + automatic checks + subject expert, with full history |

## Recommendations for next steps
1. **Connect the AI provider** (Anthropic key in the AI service) and run the two pilot chapters; measure expert review minutes per question and cost per chapter.
2. **Upload past papers** so pattern frequencies come from evidence; tune the splitter on real NTA and JEE Advanced layouts (diagram questions will need HQ completion).
3. Sprint 2 (media pipeline, 3D library, scene builder, video provider choice) uses the approved lesson scripts' scene plans and 3D model lists.

### Learning lens (end)
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Built: pattern catalogue, five levels per pattern, misconception per wrong option, examiner card, duplicate check against past papers.
- Open: real questions need the AI key; pattern frequencies need past papers uploaded; diagram questions from past papers need HQ completion.

### Learner promises (end)
Content is tagged so toughness can rise level by level (live in Sprint 5) and traps can feed tips (live in Sprint 7).
