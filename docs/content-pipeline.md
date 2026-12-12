# Content pipeline — HQ and expert guide (Sprint 1)

## Roles
| Role | Can do | Create with |
| --- | --- | --- |
| HQ admin | Exams, syllabus, past papers, linking, generation, review everything | `php artisan mva:portal-user you@org hq_admin` |
| Subject expert | Review and edit content in their subjects only (across all exams) | `php artisan mva:portal-user expert@org subject_expert --subjects=Physics` |

The command prints a temporary password for new users. Full roles and permissions arrive in Sprint 3.

## Flow
1. **Exams** (`/hq/exams`) — NEET UG, JEE Main and JEE Advanced are seeded (`php artisan db:seed`). Answer types and marking are settings.
2. **Syllabus** — upload the official PDF on the exam page. It is read automatically (stamps and page headers removed). Check every unit, correct topics (one per line), then **Confirm**. Re-uploading next year's syllabus adds new units/topics, updates changed unit text and deletes nothing; the message lists changed units so only those are regenerated.
3. **Linking** — topics that teach the same thing in different exams are linked automatically when similar enough; link or unlink by hand on the topic page. Linked topics share one lesson pack; each exam keeps its own questions.
4. **Past papers** (`Past papers` on the exam page) — upload the official paper with its final answer key. Questions are split out, answers matched from the key, and each question is tagged to a unit, topic, pattern and difficulty. Questions with diagrams or equations as pictures are marked *needs checking* for HQ to complete by hand.
5. **Generate** — tick topics on the exam page (or use the topic page). For each topic MVA creates:
   - the examiner's **question patterns** (seen in past papers or not yet asked),
   - the **lesson pack** once per topic group: notes, key formulas, flashcards, tips, traps, examiner card, lesson script with scene plan and the 3D models each scene needs,
   - **questions for every pattern at L1–L5**, every wrong option with the misconception behind it, graded hints and a step-by-step solution.
6. **Automatic checks** on every question: independent second solve, duplicate (against the topic's questions and official past questions), inside syllabus, readability. A failed solve, duplicate or syllabus check **flags** the question; readability is advice.
7. **Review** (`/review`) — experts approve, ask for changes, reject (with a reason) or edit. Edits create a new version and re-run the checks. Approving a question whose solve or duplicate check failed needs a note saying what was verified. Every decision is kept with the version it applied to. Nothing reaches students unless approved.
8. **Pattern catalogue** (`/hq/exams/{id}/patterns`) — every pattern, how often it was asked, and question counts per level; red cells show gaps.

## AI provider
The AI service (`services/ai-media`) uses `ANTHROPIC_API_KEY` and `AI_MODEL`. Without a key it runs in **offline mode**: everything works end to end but produces clearly labelled sample content, and the portal shows a banner. In Sprint 3 keys move to HQ → Integrations.

## Running locally
See `setup/local-development.md`. The queue worker must run (`php artisan queue:work --timeout=900`) for reading PDFs and generation.
