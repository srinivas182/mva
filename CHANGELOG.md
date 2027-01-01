# Changelog

All notable changes to Mayura Virtual Academy. Each sprint's full review is in `docs/sprints/`.

## Unreleased — Sprint 28, Content Studio (1 January 2027)
- 28E: walkthrough fixes (wording, class hint, all exams in a chapter, Markdown notes, "In progress", due chips, single titles, mind map links) and the end review.
- 28A: Content Studio (`/studio`): subject → class → chapter → topic, a status for every asset, topic workspace, grouped sidebar.
- 28B: feedback pinned to an asset, AI redraft with side-by-side compare, "needs update" ripple, version history with bring-back, My work.
- 28D: mind map per topic (from the pack, links into lessons and practice) and per chapter; study notes, chapter booklet and cheat sheet to print or read on a phone in English and Kannada; Kannada copies drafted with AI and checked by experts.
- 28C: cost estimate per chapter, run with a budget cap (exact spend per run), publish chapter; L1–L7 on generation screens.

## Unreleased — Sprint 27, Sarvam voices (1 January 2027)
- Sarvam (Bulbul v3 or v4 Flash) is the first-choice voice for English and Kannada; Azure and Google stay as alternatives. HQ → Voice picks the model, an English and a Kannada voice, and plays both.
- Each AI teacher can have its own English and Kannada voice (HQ → Teachers).
- HeyGen removed completely: presenter settings, routes, worker endpoints, costs and the stored key (migration). Opening and closing cards show the AI teacher's name badge.
- Costs use Sarvam's list price per model unless HQ sets a rate.

## Unreleased — Sprint 26, security hardening (27 December 2026)
- OTP pumping limits, Cloudflare Turnstile and Google Play Integrity; staff lockout and new-browser alerts; HQ → Security.
- Passkeys for staff; anti-phishing (code wording, Stay safe card, screen, page and tip, email-domain guide, look-alike domain watch).
- ClamAV scan of every upload; 48-hour payout safety wait, re-checked at paying time.
- Non-root read-only production image with `pg_dump` 17; encrypted off-site immutable backups; gitleaks and Semgrep in CI; AI guardrails.

## 1.0.0 — 27 December 2026

First complete release: student app (Android, iOS, web), HQ, college, partner, mentor, counsellor and parent portals, the AI media service and the scene engine, built over 26 sprints. Content in the app is clearly marked demo content until experts review the whole journey (see `docs/release/runbook.md`).

### Release (Sprint 25E)
- Production image `backend/Dockerfile.prod` (FrankenPHP, PHP 8.3, OPcache) for web, workers and scheduler; `docker-compose.prod.yml`.
- `GET /api/v1/health` reports the version; `APP_VERSION` config.
- Release runbook: first deployment, every release, rollback, monitoring, expert accounts.
- CI builds the production image whenever its recipe changes.

### By sprint
- **Sprint 0:** Set-up.
- **Sprint 1:** Content pipeline v1.
- **Sprint 2:** Video, 3D and lesson media.
- **Sprint 3:** Sign-in, consent, HQ Integrations, onboarding and diagnostic.
- **Sprint 4:** Planner, lessons, offline, 3D viewer, web app, teachers, website.
- **Sprint 5:** Practice ladder, mistake notebook, flashcards, examiner card.
- **Sprint 6:** Tests, mocks, analysis, mastery, coverage gate.
- **Sprint 7:** Tips, Ask Mayura, payments and GST, package editor, codes, parent WhatsApp bot.
- **Sprint 8:** Referrals and partners, page builder, security, low-end phones, Play Store beta, Gate 2.
- **Sprint 9:** Partners: portal, seats, payouts and KYC, misuse alerts (plus website-only payments).
- **Sprint 10:** Colleges: faculty portal, batches, study groups, mentor dashboard.
- **Sprint 11:** Sponsors first: organisations and CSR, whole-college sponsorship, yearly pricing.
- **Sprint 12:** Wellbeing: check-ins, encouragement, Saathi, counsellors and booking.
- **Sprint 13:** Contributors, AI quality report, approval and automatic production; sync; feedback loops.
- **Sprint 14:** OMR mode, laptop and web mocks, Mayura Exam Day, exam-day checklist.
- **Sprint 15:** Pilot hardening, outcome dashboards, pilot analysis, Gate 3.
- **Sprint 16:** Parametric templates, background question refresh, freshness buffer, dedupe at scale.
- **Sprint 17:** Item analytics, skill score and readiness, stepping stones, daily habit.
- **Sprint 18:** Topic videos without avatars, board and slide scenes, solve-with-me, explain-it-back.
- **Sprint 19:** Topic, chapter and revision packs, past-paper library, NCERT line-by-line, glossary, repeater track.
- **Sprint 20:** Exact exam screens, five exam-day rehearsals, calm routine, JEE Main track, doubts to lecturers.
- **Sprint 21:** JEE Advanced formats and mocks, interactive Solve with me, the MVA premium look.
- **Sprint 22:** From exam to college seat: certificates, counselling, predictor, scholarships, talent search.
- **Sprint 23:** Colleges, community and access: question of the day, college sessions, shout-outs and badges, principal's report, alumni mentors, WhatsApp practice, shared tablets.
- **Sprint 24:** Kannada throughout: app screens, tap-any-term meanings, lessons that switch language, bilingual CBT, HQ-added languages, Kannada AI voice and MP4, iOS readiness, accessibility.
- **Sprint 25:** Ready for launch: load testing, security audit, DPDP review, running costs and clean import files, release v1.0.
