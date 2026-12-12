# Mayura Virtual Academy — working rules

Exam-mastery platform for NEET UG, JEE Main and JEE Advanced (students choose NEET, JEE or both), built for rural students.

## Stack (do not change without approval)
- `backend/` — Laravel 12 API (`/api/v1`) + React (Inertia) portals. Tests: PHPUnit (`php artisan test`), style: Pint.
- `apps/student/` — one React Native (Expo) codebase for Android, iOS and web. Use `npx expo install` for native packages. Routes in `src/app/`.
- `packages/shared/` — TypeScript types, design tokens, budgets, domain rules, API client (used by app and portals).
- `services/ai-media/` — Python FastAPI workers for AI generation, checks and video assembly.

## Sprint rules
- 26 two-week sprints (Sprint 0–25); see `docs/sprints/sprint-plan.md`.
- Start of every sprint: requirement, what market leaders (Allen, Aakash, Physics Wallah, Unacademy …) do, their gaps, and how MVA helps learners understand concepts better and get trained for every scenario/question type. Get approval before building.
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
