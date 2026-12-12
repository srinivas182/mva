# Sprint 0 — Set-up

## Start of sprint

**Requirement:** a foundation that lets every later sprint ship fast and safely: one repository, one student codebase for Android, iOS and web, automated checks and builds, and agreed architecture, data model, design tokens and budgets.

**What the market leaders do (Allen, Aakash, Physics Wallah, Unacademy):**
- Native Android/iOS apps with lecture video, downloads for offline viewing and test series; separate web experiences.
- Large lecture libraries delivered to every student in the same order.

**Where they fall short for our students:**
- Heavy apps and high-bitrate video that struggle on low-cost phones and weak rural networks.
- Same lecture for everyone; little interactivity or concept visualisation.
- App and web often behave differently.

**MVA approach in Sprint 0:**
- One Expo codebase for Android, iOS and web from day one.
- Performance budgets defined in code (`packages/shared/src/budgets.ts`) and enforced at 3D model import; app size and start-time budgets added to CI as the app grows.
- Offline-first data design (ADR 0003): adaptive practice and the no-repeat rule work offline.
- Every provider switchable from HQ Integrations (ADR 0004, 0005).
- Domain rules shared across app, portals and API (`isMastered`, track choice NEET / JEE / both).

## Deliverables and status

| Item | Status |
| --- | --- |
| Monorepo: `backend/`, `apps/student/`, `packages/shared/`, `services/ai-media/` | Done |
| Laravel 12 + React (Inertia) portals; versioned API `/api/v1` with health endpoint; tests and Pint | Done |
| Expo app (Expo Router) running on Android, iOS and web; web build verified; API health check screen | Done |
| Shared package: design tokens, performance budgets, model budget check, mastery rule, track choice, API client, tests | Done |
| Python AI/media service: health, 3D model budget check, tests, Dockerfile | Done |
| Docker compose: PostgreSQL, Redis, backend, worker, AI/media | Done |
| CI: path-filtered jobs, draft = quick checks, ready = full suite once, 12-minute limits | Done |
| Expo EAS: build profiles and release workflow (AAB + iOS, Play internal track + TestFlight) | Done — activates when Expo account is linked |
| Docs: architecture, 6 ADRs, data model, design system, local setup, accounts checklist, video provider test plan, 26-sprint plan | Done |

## Needs the founders
See `docs/setup/accounts-checklist.md`. Start WhatsApp Business verification and SMS DLT registration now — both take weeks.

## Next: Sprint 1 — Content pipeline v1
Exam setup, curriculum tree from the syllabus, pattern catalogue from past papers, generation of notes/questions/scripts, independent solve check, review queue, two pilot chapters. Sprint 1 starts with its leader review and detailed spec for approval.
