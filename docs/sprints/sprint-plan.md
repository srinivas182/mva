# Sprint plan — 26 two-week sprints (Sprint 0–25, about 12 months)

Team: product owner/BA, UI/UX, 2 Laravel, 1 React portals, 2 React Native (Expo), 1 AI (Python), 1 media/3D, 1 QA, 0.5 DevOps.
Every sprint starts and ends with the leader review (see `CLAUDE.md`).

| Sprint | Phase | Deliverables |
| --- | --- | --- |
| S0 | Set-up | Monorepo, CI, Expo EAS config, Docker, architecture, ADRs, data model, design tokens and budgets, accounts checklist, video provider test plan |
| S1 | Prove it | Content pipeline v1: exam setup, curriculum tree, generation, automatic checks, review queue; 2 pilot chapters |
| S2 | Prove it | Media pipeline v1 (TTS, Three.js/Manim, HeyGen clips, FFmpeg, HLS); 3D model library and automatic model check; 3D scene builder v1; video provider decision. **Gate 1** |
| S3 | Build MVP | OTP login, roles, consent, device binding; HQ configuration and Integrations page with feature gating; onboarding (NEET / JEE / both) and diagnostic |
| S4 | Build MVP | Planner and replanning (single and dual track); lesson player, offline encrypted downloads, 3D viewer, content protection; student web app; one AI teacher per subject (Kanad, Nagarjuna, Sushruta, Bhaskara; Gargi as coach); public website (locked v4 design) built from shared blocks |
| S5 | Build MVP | Adaptive practice ladder, hints, solutions, distractor rationale, confidence tagging, mistake notebook, spaced revision, flashcards, examiner card |
| S6 | Build MVP | Topic/unit/weekly tests; mock engine v1; analysis; mastery states; coverage gate |
| S7 | Build MVP | Ask Mayura; payments, subscriptions, invoices, GST; package editor showing cost per student and margin; code redemption; parent WhatsApp bot v1; notifications; **morning and night tips** (personalised from the day's plan, mistakes and traps) |
| S8 | Build MVP | Referral programme and commission ledger (commission % checked against the margin floor); **website page builder** (edit any page's blocks and text; AI drafts of sections, images and themes from an idea; review and approval before publishing; version history with revert); security hardening; low-end device performance; Play Store beta. **Gate 2** |
| S9 | Pilot | Partner portal (codes, seats, earnings); payouts and KYC; misuse alerts |
| S10 | Pilot | College faculty portal; batches; college, open and friends study groups; mentor dashboard |
| S11 | Pilot | **Sponsors first (added 15 Dec 2026):** organisation / CSR sponsor role and portal; bulk seats and whole-college sponsorship (every verified student of a sponsored government college gets free access); sponsor impact reports and utilisation certificates; yearly-only pricing per course by default, NEET + JEE bundle discount |
| S12 | Pilot | Wellbeing tools, check-ins, automatic encouragement when a day or week goes down, Saathi with crisis protocol, counsellor portal and booking |
| S13 | Pilot | Contributor uploads, AI quality report, HQ approval and automatic production; sync; feedback loops incl. 3D reports |
| S14 | Pilot | OMR mode with camera scoring; laptop/web mocks; Mayura Exam Day; exam-day checklist |
| S15 | Pilot | Pilot hardening; outcome dashboards; pilot analysis. **Gate 3** |
| S16 | Scale | Parametric templates; background question refresh; freshness buffer; dedupe at scale |
| S17 | Scale | Item analytics and calibration; lesson quality scores; predicted score with normalisation; **agreed 25 Dec 2026:** personal skill score per chapter (0–100, rises with right answers at higher levels, dips with mistakes, never compared) and exam readiness built from it, always with "focus here next"; stepping-stone questions right after a wrong answer, then back up to the missed idea in fresh numbers; question-type map per chapter (met / mastered / to meet); gentle daily goal, forgiving streaks, weekly recap test from the student's own mistakes, refresh-session button; college ID at sign-up (one ID, one account per college); fresh papers (no repeat in any scored test or mock, short pools filled with on-the-spot variants, level mix rising with readiness); expert learner account with "Looks right" tick; AI note on content; dream-college goal with distance to last year's official closing score shown in plain words (agreed 25 Dec 2026) |
| S18 | Scale | No-avatar videos (agreed 25 Dec 2026), 25–35 min per topic in short chunks with ask-the-teacher on every scene; examiner exercises; explain-it-back; **solve-with-me guided steps after a wrong answer (agreed 25 Dec 2026)**; improvement promise; 3D problem scenes; per-topic video set (concept, examiner, solve-with-me per pattern, tricks, traps, recap) with slides, whiteboard, equation and graph scenes |
| S19 | Scale | Past-paper library with video solutions; topic notes as branded PDF, chapter cheat sheet, concept map, past-paper analysis per chapter, chapter recap video and chapter test, unit revision packs; NCERT page-and-line tagging with "NCERT lines asked before" practice; English–Kannada science glossary (agreed 25 Dec 2026); repeater track (board exam track dropped 25 Dec 2026: competitive exams only) |
| S20 | Scale | Exact NTA computer-test screen for mocks, five exam-day rehearsals, breathing routine and first-10-minutes plan (agreed 25 Dec 2026); JEE Main track: Maths pipeline, numerical answers, JEE Main mock layout; doubt escalation to lecturers |
| S21 | Scale | JEE Advanced: multiple-correct, paragraph, matrix match, integer/numerical formats with partial marking; Advanced paper mocks |
| S22 | Scale | Certificates and counselling readiness reminders from sign-up (student and parent, Kannada), step-by-step KEA, MCC and JoSAA guide with official links (agreed 25 Dec 2026); after-results guide and college predictor; scholarship finder; talent search with light proctoring; scholarship seats (CSR impact reports moved to S11) |
| S23 | Scale | Lecturer Question of the day to the batch (app and WhatsApp, reply A/B/C/D); college sessions by the college's own staff (common or one-on-one, weak topics shown first); effort shout-outs (opt-in, top only), batch challenges and badges; principal/HOD dashboard with printable monthly report (agreed 25 Dec 2026); alumni mentors from the same districts; WhatsApp practice route (5 questions a day, same skill score) (agreed 25 Dec 2026); shared-tablet mode; optional live doubt sessions (lecturer's own Meet or Zoom link, agreed 25 Dec 2026) |
| S24 | Scale | Tap-any-term Kannada meaning, lessons switch language mid-scene (agreed 25 Dec 2026); Kannada alongside English (decided 25 Dec 2026) and HQ-added languages; iOS build ready (store release when the Apple account exists); accessibility audit |
| S25 | Scale | Load testing, security audit, DPDP review, release v1.0 |

Content production (expert review, 3D models at about 100 a month) starts after the full platform is built and deployed (decision 13 Dec 2026). **Gate 1** (two finished pilot chapters judged by Srini and the experts) therefore moves to just before the pilot; all sprints until then are built and tested with clearly marked demo content.

## Reviews
Every sprint's start and end reviews follow `review-template.md`; leaders, gaps, recommendations and their status are tracked in `leader-tracker.md` (from 15 Dec 2026).
