# Mayura Virtual Academy — working rules

Exam-mastery platform for NEET UG, JEE Main and JEE Advanced (students choose NEET, JEE or both), built for rural students.

## Stack (do not change without approval)
- `backend/` — Laravel 12 API (`/api/v1`) + React (Inertia) portals. Tests: PHPUnit (`php artisan test`), style: Pint.
- `apps/student/` — one React Native (Expo) codebase for Android, iOS and web. Use `npx expo install` for native packages. Routes in `src/app/`.
- `packages/shared/` — TypeScript types, design tokens, budgets, domain rules, API client (used by app and portals).
- `services/ai-media/` — Python FastAPI workers for AI generation, checks and video assembly.

## Sprint rules
- 26 two-week sprints (Sprint 0–25); see `docs/sprints/sprint-plan.md`. Sprint 26 (security hardening) added by Srini on 27 Dec 2026. Sprint 27 (Sarvam voices, HeyGen removed) and Sprint 28 (Content Studio, study material) added on 1 Jan 2027.
- Start of every sprint: requirement, what market leaders (Allen, Aakash, Physics Wallah, Unacademy …) do, their gaps, and the best recommendations to make learning engaging and interactive so students grasp concepts best and get trained for every scenario/question type. Get approval before building.
- Every sprint keeps these learner promises in view: adaptive exposure to every kind of complex question (toughness rises when answers are correct), cheering and motivation when a day or week goes down, and morning and night tips on what to follow and where students make mistakes or fall into traps.
- End of every sprint: same review plus status of every requirement and agreed addition.
- Reviews follow `docs/sprints/review-template.md`: leaders, their gaps, our recommendations, **learning lens** (engagement and every question type/scenario), learner promises; at the end also requirements status and where MVA stands. Post the start review in chat and wait for Srini's approval before building; post the end review in chat after the last merge. Update `docs/sprints/leader-tracker.md` both times. CI job `sprint-reviews` checks the sections (agreed 15 Dec 2026).
- Every sprint must pass CI and be merged before the next starts.

## CI rules
- Check locally first (lint, types, affected tests).
- Draft PRs run quick checks only; full suite once when the PR is marked ready; no re-run on main.
- Jobs are path-filtered; each job ≤ 12 minutes.

## Experience bar (Srini, 13 Dec 2026)
- Goal: students fall in love with the app and portal; decade-old leaders (Allen, Aakash, Physics Wallah, Unacademy) should look at MVA and ask how it was done.
- Every screen, tip, cheer and chapter carries the Mayura brand: the MVA logo (six circles, four students, open book; `docs/design/brand`), deep ink, peacock teal, lagoon, gold and iris, Sora headings and Manrope text, a warm, encouraging voice. The name "Mayura Virtual Academy" is always one font and one weight; the logo is what stands out, never on a tile.
- Design locked 13 Dec 2026: landing page v4 (`docs/design/website-v4`). Student-first: every section says what the student (or parent, or college) gets, not what the product has.
- AI teachers, one per subject, named after India's first scientists: Kanad (Physics), Nagarjuna (Chemistry), Sushruta (Biology), Bhaskara (Maths) and Gargi (coach: tips and cheers). Always shown as AI teachers named after the scholar, never as the scholar.
- Every public page is editable in HQ (page builder): blocks, AI drafts of text, images and themes, approval before publishing, version history with one-click revert.
- Finish the full portal and app (all sprints) before deployment and content production; build with clearly marked demo content. Reconfirmed 25 Dec 2026: finish to Sprint 25 first, then create expert accounts; experts review the whole journey as learners.
- Goal (Srini, 25 Dec 2026): a student who uses MVA fully should feel confident on exam day, and at least half of such students should clear the exam. HQ → Outcomes and pilots track it.
- Quality gate (25 Dec 2026): videos, lessons, quizzes, cards and tips must be 10/10. Every sprint that touches what students see ends with a learner walkthrough scorecard (`docs/sprints/review-template.md`); anything below 9 is fixed before the last merge.
- Videos (25 Dec 2026): no avatars. 3D animated scenes plus board, slides, equations and graphs, AI voice in Kannada and English with captions; the AI teacher appears as a name badge. About 25–35 minutes per topic in short chunks (concept, examiner view, solve-with-me per question type, tricks, traps, 60-second recap).
- Topic, chapter and unit packs (25 Dec 2026): every topic has notes (in the app and as a branded PDF), key formulas, flashcards, common mistakes, examiner card, tips, practice L1–L5 and a topic test; every chapter has a one-page cheat sheet, concept map, past-paper analysis, recap video and chapter test; every unit has a revision pack and unit test.
- Visual standard (Srini, 25–26 Dec 2026): every video, quiz, Solve with me, flashcard and cheat sheet must look as good as the best leader. Scenes use image-based lighting, soft shadows, ambient occlusion, glass and metal materials, a glow on the focus part, eased motion and kinetic text, with all models restyled into one palette. The quality gate adds a side-by-side score against a named leader sample; below 9 is redone. Blind ratings in the pilot.
- Models (decided 26 Dec 2026): free first. Sources: CC0, public domain, CC BY (credit the author), own or bought on CGTrader, and own AI generations on Srini's CGTrader subscription. Never NC, ND or SA licences, and skip models tagged "NoAI". Every model meets the phone budget: 50k triangles, 1024 px textures, 3 MB GLB. AI is used for organs and whole objects. MVA builds cross-sections, cells, apparatus and anything that moves in the scene engine. HQ sees a visual score out of 10 and "model needs" per topic. Purchases only for weak, high-traffic lessons after go-live.
- Access plan (Srini, 25 Dec 2026): year 1 free for target colleges and their students, year 2 a minimal fee, year 3 an increase. Spend no money on content in the first two years.
- Every new exam course added later must give the same experience: no exam-specific one-off screens; everything comes from shared components and content rules.

## Product guardrails
- Fresh papers (25 Dec 2026): a scored topic test or mock never repeats a question the student met in an earlier test, nor its family within the window; short pools are filled with fresh template variants made on the spot.
- AI note (25 Dec 2026): every lesson, question and flashcard carries a small line saying it was made with AI, checked automatically, can still make mistakes, and how to report one (mocks: once, on the results page).
- Publishing (decided 13 Dec 2026): content reaches students once it passes the automatic checks; HQ can switch on expert approval before publishing (HQ → Student reports). Content that fails a check always waits for HQ. Every question, lesson scene, flashcard and examiner card has "Report a problem"; repeated reports hide the item until it is fixed.
- Languages (decided 25 Dec 2026): Kannada and English at launch; HQ can add more languages later and generate content in them. All strings externalised. Exam papers stay bilingual as NTA prints them (English is final); JEE Advanced practice stays in English.
- Competitive exams only (25 Dec 2026): no board-exam track.
- Wellbeing/counselling data never visible to lecturers, partners or parents (safety emergencies excepted).
- No rank leaderboards or pressure messages. Effort shout-outs are fine (decided 25 Dec 2026): only the top 3–5 by effort (questions solved, fastest correct), only students who opted in, never anyone shown at the bottom; batch-vs-batch challenges and badges; lecturers see full scores privately.
- Improvement promise (agreed 25 Dec 2026): a student who follows the plan at least 5 days a week for 6 weeks and whose readiness does not rise gets a free month and a mentor review of their plan.
- Skill score (decided 25 Dec 2026, updated 25 Dec 2026 evening): students see a score out of 10 per topic and per chapter, plus an exam readiness score (0–100), always shown with what to focus on next; never compared with other students. Mastery states stay alongside it.
- Depth ladder (agreed 25 Dec 2026): seven levels for every topic: L1 recall, L2 apply, L3 exam standard, L4 tough, L5 toughest NEET / hard JEE Main, L6 toughest JEE Main / single-idea JEE Advanced, L7 multi-concept JEE Advanced. Every topic needs questions at all seven. NEET tops out at L5: for NEET-only students L6–L7 are "beyond NEET" stretch and never lower NEET readiness. Every sixth practice question is a stretch one or two levels up; it never lowers the level or adds to the notebook. The topic score out of 10 rises as levels clear and always names the next step.
- Coach first (Srini, 25 Dec 2026): when a student asks the AI teacher for the answer to a problem, the teacher first asks what they tried and which answer they think and why, then guides the next step, and gives the full worked solution only after the student has tried. Concept questions are answered directly. No AI help on a scored test in progress. Ask Mayura sits at the top of every tab, never over content.
- Reading level is advice only; it is never marked or counted as a failed check.
- AI-generated 3D models are always labelled "AI-generated 3D illustration".
