# Mayura Virtual Academy: final status after 26 sprints (27 December 2026)

All 26 sprints (S0–S25) are built and merged, with CI green on every merge (139 pull requests). The release is version 1.0.0. Each sprint's own requirements table is in `docs/sprints/sprint-NN.md`, and the leader comparison is in `leader-tracker.md`.

## Where it stands
- **Tests at release:**
  - backend: 459 (PHPUnit)
  - student app: 49
  - scene engine: 30
  - AI service: 87
- **Leader gaps, sprints 16 to 25:** leaders average 3.7 out of 10 and MVA 8.0.
- **Learner walkthroughs (S17 to S25):** every sprint ended at 9.0 after fixes.

## Every sprint
| Sprint | What was built | Status |
| --- | --- | --- |
| 0 | Repository, CI, stack, design system, brand | Built |
| 1 | Content pipeline: syllabus, patterns, AI generation and checks | Built; real generation waits for the AI key in HQ |
| 2 | Video, 3D and lesson media | Built; video provider field test waits for trial accounts and village testers |
| 3 | Sign-in, parent consent, HQ Integrations, onboarding, diagnostic | Built; lawyer review of consent before launch |
| 4 | Planner, lessons, offline, 3D viewer, web app, AI teachers, website | Built |
| 5 | Practice ladder, mistake notebook, flashcards, examiner card | Built |
| 6 | Tests, mocks, analysis, mastery, coverage gate | Built |
| 7 | Tips, Ask Mayura, payments and GST, packages, codes, parent WhatsApp bot | Built; WhatsApp templates to register |
| 8 | Referrals, partners, page builder, security, low-end phones, Play beta | Built; Play listing needs the store account |
| 9 | Partner portal, seats, payouts and KYC, misuse alerts | Built |
| 10 | Faculty portal, batches, study groups, mentors | Built |
| 11 | Sponsors and CSR, whole-college sponsorship, yearly pricing | Built |
| 12 | Wellbeing check-ins, encouragement, Saathi, counsellors | Built |
| 13 | Contributors, AI quality report, approvals, feedback loops | Built |
| 14 | OMR mode, lab and web mocks, Mayura Exam Day | Built |
| 15 | Pilot hardening, outcomes, pilot analysis, Gate 3 | Built; Gate 3 passes on the first real pilot |
| 16 | Parametric templates, question refresh, fresh papers, dedupe | Built |
| 17 | Item analytics, skill score and readiness, daily habit | Built |
| 18 | Topic videos without avatars, board scenes, solve-with-me | Built |
| 19 | Topic, chapter and revision packs, past papers, NCERT lines, glossary | Built |
| 20 | Exact exam screens, rehearsals, JEE Main track, doubts | Built |
| 21 | JEE Advanced formats and mocks, interactive Solve with me, premium look | Built; JEE Advanced 2025 Paper 2 and 2026 keys still missing |
| 22 | Certificates, counselling, predictor, scholarships, talent search | Built; real closing ranks and dates after HQ import |
| 23 | Question of the day, college sessions, shout-outs, alumni, WhatsApp practice, shared tablets | Built; WhatsApp practice switched off until Srini says yes |
| 24 | Kannada throughout, bilingual CBT, HQ languages, Kannada voice, iOS, accessibility | Built; Kannada voice switched off (about ₹2.55 a minute with Sarvam Bulbul v3, ₹1.70 with v4 Flash); iOS store waits for the Apple account |
| 25 | Load testing, security audit, DPDP review, running costs, release v1.0, final walkthrough | Built |
| 26 | Security hardening: OTP pumping, passkeys, anti-phishing, malware scanning, payout safety wait, hardened servers, encrypted off-site backups, code scanning, AI guardrails | Built; set up the free services after deployment (runbook items 12–15) |
| 27 | Sarvam (Bulbul) first-choice voice for English and Kannada, per-teacher voices, HeyGen removed | Built; add the Sarvam key in HQ → Voice after deployment |
| 28 | Content Studio: subject → class → chapter → topic, feedback → AI redraft → needs update, history, My work, cost estimate and budget-capped runs, publish chapter, mind maps, study notes, booklets and cheat sheets (print and phone, English and Kannada) | Built; experts check Kannada copies after deployment |

## Still open (none of these is code)
**Decisions and spending (Srini):**
1. Sarvam voice key and the Kannada switch: about ₹2.55 per minute with Bulbul v3 or ₹1.70 with v4 Flash (HQ → Voice). Whole syllabus ≈ 17,000–19,000 minutes per language.
2. WhatsApp daily practice switch.
3. Apple Developer account (yearly fee).
4. Outside penetration test by a CERT-In empanelled auditor, and a web firewall.
5. Add the `v1.0.0` tag on GitHub.

**Before launch:**
- Appoint the grievance officer (`MVA_GRIEVANCE_CONTACT`).
- Get a lawyer's review of notice v3 and the parental consent method.
- Sign data-processing terms with every processor.
- Register the WhatsApp templates (including `mva_account_retention` and `mva_breach_notice`).

**After deployment:**
- Enter every key in HQ → Integrations (never in chat).
- Import closing ranks, marks-to-rank curves, scholarships and 2027 dates.
- Run the HQ translation run for Kannada, then a native teacher's review.

**Experts:**
- Create the expert accounts (runbook section 5).
- Experts study the whole journey as learners.
- Real content replaces the demo packs under the 10/10 quality gate.

**Pilot:**
- Village-phone field test for the video provider.
- Gate 3 on the first real pilot.
- Blind ratings against leader samples.
- Track the goal (confident on exam day; at least half who use MVA fully clear the exam) in HQ → Outcomes and pilots.
