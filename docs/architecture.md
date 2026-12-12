# Architecture

## Overview
One core platform serves every channel. AI and media work runs in background workers.

```mermaid
flowchart TB
  SA[Student app<br/>Expo: Android, iOS, web] --> API
  WA[Parents<br/>WhatsApp bot] --> API
  PO[Portals<br/>HQ, partner, faculty, counsellor, contributor, reviewer] --> API
  API[Laravel core<br/>/api/v1 + React portals] --> PG[(PostgreSQL + pgvector)]
  API --> RD[(Redis: cache, queues)]
  API --> Q[Queue workers]
  Q --> AI[AI & media workers<br/>Python FastAPI]
  AI --> ST[(Object storage)]
  API --> ST
  ST --> CDN[CDN / video service]
  CDN --> SA
```

## Repository layout
| Path | Contents |
| --- | --- |
| `backend/` | Laravel API, React (Inertia) portals, queue jobs |
| `apps/student/` | Expo app (Android, iOS, web from one codebase) |
| `packages/shared/` | Types, tokens, budgets, domain rules, API client |
| `services/ai-media/` | Python workers: generation, checks, video assembly |
| `.github/workflows/` | CI (path-filtered) |
| `apps/student/.eas/` | Expo EAS build and store-submit workflow |

## Principles
- Modular monolith first; split services only where load demands.
- API-first, versioned (`/api/v1`).
- Configuration over code: exams, regions, languages, prices, GST, thresholds and providers live in HQ settings.
- Offline-first student app; content as versioned data with approval history.
- Privacy by design: consent records, role-based visibility, personal data in India.

## Hosting
Application, database and storage are separate.
- Stateless Docker containers: API and portals, queue workers, AI/media workers (GPU only while rendering).
- Managed PostgreSQL (daily backups, point-in-time recovery) and Redis.
- Files never on app servers:
  - Video: Bunny Stream (pilot) — final choice after the Sprint 0 comparison.
  - 3D models, syllabus PDFs, past papers, notes, offline packs: Cloudflare R2.
  - Student personal uploads (OMR scans, photos) and backups: AWS S3 Mumbai (or Indian-region equivalent).
- All providers are connected from **HQ → Integrations**; features that need them stay locked until healthy.

## Video delivery
- HLS ladder: audio-only ~48 kbps, 240p ~250 kbps (phone default), 360p, 480p, 720p, optional 1080p; H.264; 2–4 s segments.
- Player starts low and steps up, prefetches, preloads the next part during checkpoints, resumes, falls back to audio-only.
- Overnight Wi-Fi downloads of tomorrow's lessons by default.
- Targets: start < 2 s on 4G, < 3 s on 3G at 240p; rebuffering < 1% of watch time.

## Offline
- Mobile: plan, encrypted lessons, 3D models, practice from pre-downloaded unseen question pools, tests and mocks for up to 7 days; answers sync automatically.
- Needs internet: Ask Mayura, Saathi (queued), payments, groups, parent reports. Tele-MANAS 14416 always shown.
- Web: online-first with light offline (plan, notes); no offline video.
