# Mayura Virtual Academy — working rules

Exam-mastery platform for NEET UG, JEE Main and JEE Advanced (students choose NEET, JEE or both), built for rural students.

## Stack (do not change without approval)
- `backend/` — Laravel 12 API (`/api/v1`) + React (Inertia) portals. Tests: PHPUnit (`php artisan test`), style: Pint.
- `apps/student/` — one React Native (Expo) codebase for Android, iOS and web. Use `npx expo install` for native packages. Routes in `src/app/`.
- `packages/shared/` — TypeScript types, design tokens, budgets, domain rules, API client (used by app and portals).
- `services/ai-media/` — Python FastAPI workers for AI generation, checks and video assembly.

## Sprint rules
- 26 two-week sprints (Sprint 0–25); see `docs/sprints/sprint-plan.md`.
- Start of every sprint: requirement, what market leaders (Allen, Aakash, Physics Wallah, Unacademy …) do, their gaps, and the best recommendations to make learning engaging and interactive so students grasp concepts best and get trained for every scenario/question type. Get approval before building.
- Every sprint keeps these learner promises in view: adaptive exposure to every kind of complex question (toughness rises when answers are correct), cheering and motivation when a day or week goes down, and morning and night tips on what to follow and where students make mistakes or fall into traps.
- End of every sprint: same review plus status of every requirement and agreed addition.
- Every sprint must pass CI and be merged before the next starts.

## CI rules
- Check locally first (lint, types, affected tests).
- Draft PRs run quick checks only; full suite once when the PR is marked ready; no re-run on main.
- Jobs are path-filtered; each job ≤ 12 minutes.

## Product guardrails
- No content reaches students without subject-expert approval.
- English only at launch; all strings externalised.
- Wellbeing/counselling data never visible to lecturers, partners or parents (safety emergencies excepted).
- No rank leaderboards or pressure messages.
- Reading level is advice only; it is never marked or counted as a failed check.
- AI-generated 3D models are always labelled "AI-generated 3D illustration".
