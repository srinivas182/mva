# Sprint 3 — Sign-in, consent, HQ Integrations, onboarding and diagnostic

Status: **approved 13 Dec 2026** — WhatsApp OTP first with SMS backup; parent consent by WhatsApp link with legal review before launch; one phone + web, 2 self-service moves in 30 days; 25–30 minute diagnostic with no score; commission calculated on net revenue (after GST and refunds).

## Requirement
From the sprint plan (S3), plus what was agreed for this sprint:
1. **Sign-in by mobile OTP** for students, with roles (student, HQ admin, subject expert; partner, college, lecturer and counsellor roles are reserved for later sprints). Parents do not use the app; they use WhatsApp.
2. **Consent**: the privacy notice, the student's own consent, and parent or guardian consent for students under 18. Consent is recorded, and can be withdrawn.
3. **One device per student** to stop access codes and accounts being shared.
4. **HQ Integrations page** (ADR 0005). One place to connect every outside service, with a health check for each. Actions that need a service are locked until it is connected and healthy.
5. **Video cost card** on the HQ dashboard: cost this month, balance or bundle left, cost per active student, and a low-balance alert (agreed 13 Dec).
6. **Onboarding**: the student chooses NEET, JEE or both, and gives their exam year, daily study time and language comfort (English only at launch).
7. **Cost per student and margin model** (Srini, 13 Dec): every package price must show what each student costs (AI, video CDN, WhatsApp/SMS, storage and servers, payment fees, GST, content production), so HQ can set commission percentages that keep MVA sustainable, rather than a flat 50%.
8. **Diagnostic**: a short adaptive check that maps each subject's starting level, so the planner (Sprint 4) starts at the right place.

Student-facing app screens wait for the Gate 1 result. The server side, HQ pages and tests are built now.

## What the market leaders do
- **Sign-in**: Physics Wallah, Unacademy and Allen all use mobile number + OTP. Physics Wallah lets an account sign in on many devices, but not at the same time: logging in on a second device logs out the first.
- **First-run**: long forms (class, board, city, target exam, batch), then straight into a paid-batch catalogue.
- **Diagnostics**: national scholarship or admission tests (for example ANTHE, iACST), timed and ranked, mainly used to sell batches.

## Their gaps for our students
- **OTP by SMS fails in weak-signal villages.** Late or missing SMS is the most common sign-in complaint. A student whose registered number has stopped working is locked out.
- **Rank-style diagnostics scare beginners.** A student who scores low on day one often never comes back. They also break our rule: no rank leaderboards and no pressure messages.
- **Children's data**: India's DPDP rules require verifiable parental consent before processing the personal data of anyone under 18. Most Class 11–12 students are under 18. Leaders treat this as a checkbox; for us, consent is part of onboarding.
- **One phone, many children**: in rural homes one phone is often shared. A strict "last device wins" rule logs siblings out of each other.

## Recommendations (how MVA does better)
**1. OTP on WhatsApp first, SMS as backup**
- WhatsApp OTP needs no telecom DLT registration, arrives with a verified business name, and costs about ₹0.12–0.19 per OTP. SMS OTP costs about ₹0.15–0.25 after DLT registration (about ₹5,900 a year).
- If WhatsApp doesn't arrive in 30 seconds, a "Send by SMS" button appears.
- OTP is 6 digits, valid for 5 minutes. Resends and attempts are rate-limited per number and per device.

**2. Parent consent through the parent's WhatsApp**
- The student enters a parent's number. The parent gets a short WhatsApp message in plain English and confirms with a one-time code. Consent covers what we collect, why, and that wellbeing data stays private.
- Each consent is stored with its notice version and time. The parent can withdraw consent at any time by WhatsApp ("STOP DATA").
- The same number becomes the parent's weekly-report number (Sprint 7).
- DigiLocker-based age and guardian checks are an option to add later.
- The DPDP consent duties start about May 2027, before MVA's public launch. A lawyer should check the flow before launch. I'm not a lawyer.

**3. One active device, fair switching**
- One phone at a time.
- The student can move to a new phone with an OTP up to 2 times in 30 days. Beyond that, HQ can reset.
- The web app counts as a second screen: allowed for study, not for downloads.
- Shared family phones: one sign-in per student, so siblings switch accounts with their own OTP rather than fighting over one account. Proper shared-tablet mode is Sprint 23.

**4. Encouraging diagnostic**
- About 25–30 minutes per exam path, split by subject. It can be paused and resumed.
- It starts easy and rises with each correct answer, the same rule as practice. A wrong answer steps down gently. Every pattern level is covered.
- No score, rank or percentile is shown. The result is a "starting map": strong, building and new topics. It ends with a cheering message and the first week's focus.
- Questions come only from expert-approved items (L1–L4).

**5. Integrations page**
- One page holds every service:
  - AI, voice, presenter and video hosts (moved from today's separate pages);
  - storage (Cloudflare R2, S3 Mumbai);
  - WhatsApp (Meta Cloud API) and SMS.
- Payments (Razorpay) and push notifications appear as "coming in Sprint 7".
- Each service shows its health and when it was last checked. Locked actions say what to connect.

**6. Video cost card**
- Bunny: this month's charges and balance from its billing API. The account API key is needed.
- VdoCipher: daily usage from its per-video usage API, converted to rupees using the plan rate, with bundle left and the date it would run out.
- Both: cost per active student and a low-balance alert.

**7. Cost per student and sustainable commission**
- Every chargeable action is metered per student from day one:
  - AI calls (tokens);
  - video bandwidth (from the cost card);
  - WhatsApp and SMS messages;
  - storage.
- HQ sees a **unit economics** page, read from top to bottom:
  - package price;
  - less GST, giving net revenue;
  - less payment fee;
  - less running cost per student (AI, video, messages, servers);
  - less content production spread across students (expert review, 3D models, presenter, voice), giving the **margin before commission**.
- From that margin, HQ sees the **highest commission % that still keeps the target margin** that HQ sets.
- Before launch the page uses estimates. After launch it uses real monthly averages, both overall and per package.
- In Sprint 7 the package editor shows this breakdown live as the price changes. In Sprint 8 the per-partner commission setting warns when a partner's rate would push margin below the floor.
- Commission is calculated on net revenue (after GST and refunds), not on the price the student paid.

## Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- The starting check is the first learning moment: questions get harder with each right answer and easier after a wrong one, with no score shown, so even a weak student finishes feeling capable.
- It samples every subject and several question types, so the starting map shows what the student already knows before the plan begins.
- Not covered here: teaching and practice (Sprints 4–5).

## Learner promises in this sprint
- **Toughness rises with correct answers**: the diagnostic uses the same ladder as practice, so the first experience already adapts.
- **Cheering when a day or week goes down**: the diagnostic never ends on a low note. Every result opens with what the student already knows.
- **Morning and night tips**: onboarding asks for preferred tip times, quiet hours and notification permission (with a clear reason) at a helpful moment. Tips start in Sprint 7.

## Sub-sprints
| Part | Scope |
| --- | --- |
| 3A | Student and parent identity: OTP (WhatsApp + SMS fallback), sessions and tokens for the app, roles, device binding and switching, parent consent and withdrawal, consent records, audit log |
| 3B | HQ Integrations page and feature gating; move voice, presenter and video hosts into it; WhatsApp and SMS connections; video cost card on the dashboard; per-student usage metering (AI, video, messages, storage) and the unit-economics page with the highest sustainable commission % |
| 3C | Onboarding API (exam path, year, time available, tip times) and adaptive diagnostic engine with the starting map |
| 3D | App screens for sign-in, consent, onboarding and diagnostic — **after Gate 1** |

## Needs from Srini
1. Decide the four points below.
2. Meta WhatsApp Business account (business verification) for OTP and parent messages.
3. SMS provider account and DLT registration (entity, sender ID "MAYURA" or similar, OTP template).
4. Bunny account API key (for the cost card), when the trial starts.

## Decisions needed
1. OTP channel: WhatsApp first with SMS backup (recommended), or SMS only.
2. Parent consent by WhatsApp confirmation now, with legal review before launch (recommended).
3. Device rule: one phone + web for study, 2 self-service switches in 30 days (recommended).
4. Diagnostic: about 25–30 minutes per exam path, no score shown (recommended).

## Progress — Sprint 3A (13 Dec 2026)
| Item | Status |
| --- | --- |
| Sign-in by mobile OTP: 6 digits, 5 minutes, 5 tries, only a keyed hash stored; WhatsApp (Meta template with copy-code button) first, "Send by SMS" after 30 s (MSG91 DLT template); automatic SMS fallback if WhatsApp fails; 3 sends per code, 5 per number per hour, 10 per day, 20 requests per minute per IP | Done — live once WhatsApp and SMS are connected (3B) |
| App tokens per device (Sanctum); phone tokens can study and download, web tokens study only | Done |
| One active phone; moving phone asks first, 2 self-service moves in 30 days, then HQ unlocks; signing in on a new phone signs the old one out | Done |
| Privacy notice v2026-12-v1 (what we collect, why, our promises); student consent with name and month/year of birth only | Done — notice text to be reviewed by a lawyer |
| Under 18 (turning 18 this month counts as under 18): parent link to the parent's WhatsApp or SMS, plain-English page, agree / decline, withdraw any time; 3 sends per number, link valid 7 days | Done |
| Withdrawal (student, parent or HQ) pauses the account and signs out every device; the student can consent again later | Done — data deletion after withdrawal is part of the DPDP review (Sprint 25) |
| Audit log of sign-ins, device moves and consent events | Done |
| HQ Students page: search by name or number (numbers masked), devices, consent records, activity, unlock a new phone, sign out everywhere, pause or resume with a reason | Done |
| Shared API client: typed sign-in and consent calls for the app (3D) | Done |

## Progress — Sprint 3B (13 Dec 2026)
| Item | Status |
| --- | --- |
| HQ → Integrations: AI (Claude key and model), WhatsApp (Meta Cloud API, templates), SMS (MSG91, DLT templates) and Bunny account key connected here; voice, presenter and video hosting linked to their pages; storage, payments and push shown as coming in Sprints 4 and 7 | Done |
| Each service is tested on save. WhatsApp and SMS send a real test code to HQ's own number; services can be switched off | Done |
| The AI key is sent from HQ with each AI request (no longer only in the server's environment); the key test makes a tiny call | Done |
| Feature locks (ADR 0005): "What is switched on" list. With sample mode off, AI content and narrated videos are locked until their service works, with a clear message | Done — sample mode stays on until launch |
| Metering: AI tokens (from the AI service on every call), WhatsApp/SMS messages, video GB per day, voice characters, presenter seconds, render seconds; counted for students or for content production | Done |
| Video cost card on the dashboard: Bunny month-to-date charges and balance (billing API, cached 15 minutes) with a low-balance warning; VdoCipher GB from the daily usage file at the plan's rate plus GST, bundle left and run-out date; cost per active student | Done — needs the Bunny account key or VdoCipher secret |
| Daily sync job (06:30 UTC) and a scheduler service in Docker | Done |
| Unit economics: price → GST → net → refunds → gateway → AI, video, messages, servers, team, content production → margin; highest commission that keeps the target margin (as a share of net); 20/30/50% examples; measured figures replace estimates once 20 students are active; editable rates (Claude Sonnet 5.5 $2/$10 and Haiku 5.5 $0.10/$0.50 per million tokens; WhatsApp and SMS per message) | Done |

Note: the VdoCipher usage file format and the Bunny statistics fields will be confirmed with the trial accounts.

## Progress — Sprint 3C (13 Dec 2026)
| Item | Status |
| --- | --- |
| Onboarding API (after consent): NEET, JEE or both; class (11, 12, repeater); exam year; daily study time; morning and night tip times; quiet hours; notification permission. Next step after consent: onboarding → starting check (one per exam path) → home | Done |
| Starting check: expert-approved questions only (L1–L4), never repeated. Each subject starts at L1; a correct answer moves up a level, a wrong answer or "I haven't learnt this yet" moves down. Questions rotate across chapters. About 8 questions per subject (about 25–30 minutes per exam path). Correct answers are never sent to the app | Done |
| Pause and resume: the same check and the same question come back; time used is recorded | Done |
| Starting map, with no score, rank or percentile: each chapter is strong, building, new or not checked yet. It opens with what the student already knows and gives a first-week focus (building chapters first, then one new chapter) | Done |
| If teachers have not approved enough questions yet, the app is told to let the student start learning and take the check later | Done |
| Shared API client: onboarding, check and starting-map calls for the app screens (3D, after Gate 1) | Done |

## Progress — Sprint 3D (13 Dec 2026)
| Item | Status |
| --- | --- |
| Student app screens: sign-in, code, consent, parent link, onboarding, starting check, starting map, home (Android, iOS and web from one codebase) | Done — tested end to end on web against the API (adult and under-18 journeys) |
| Brand: Srini's original MVA logo rebuilt as a sharp vector (`docs/design/brand`); app icon, Android adaptive icon, splash and favicon made from it; logo in the header with no tile; logo inside the progress ring in the check and on the starting map | Done |
| Look: deep ink, peacock, lagoon, gold, iris; Sora headings and Manrope text (Baloo 2 removed); rounded header band, pill buttons and choices, soft cards | Done |
| Starting check: no re-take once done; onboarding returns which checks are finished | Done |
| Landing page design locked: v4 (hero carousel of three student stories, why join with the three exams, the golden-thread loop, a student's day, made for the village, the five AI teachers, parents on WhatsApp, colleges and partners) | Locked — built in Sprint 4, editable with the page builder from Sprint 8 |

## Decisions added in Sprint 3 (13 Dec 2026)
- Finish every sprint with demo content first, then deploy (domain and DigitalOcean ready), then produce content chapter by chapter. Gate 1 moves to just before the pilot.
- Ultra-modern, student-first design; the old feather "eye" mark is replaced by the original MVA logo.
- One AI teacher per subject, named after India's first scientists (Kanad, Nagarjuna, Sushruta, Bhaskara, and Gargi as coach). Labelled as AI; every lesson still approved by a subject expert. Built in Sprint 4.
- Website page builder: every page editable from HQ, AI drafts from an idea (text, images, theme), approval before publishing, version history with revert. Built in Sprint 8. AI images never pass as real students or real reviews.

## End-of-sprint review — Sprint 3
**What the leaders do.** Allen, Aakash, Physics Wallah and Unacademy all sign in by phone OTP, ask for class and exam, and most offer a scholarship or admission test that ends in a score and an all-India rank. Their apps follow a city-coaching look: dense home screens full of batches, banners and offers.

**Their gaps.** The first experience is a sales funnel and a rank, which scares many first-generation rural students away; consent for under-18 students is a tick box; their apps assume good data; doubt help depends on human faculty hours.

**What MVA now does differently.** A calm, branded first five minutes: WhatsApp sign-in, plain-English consent with a real parent link for under-18s, a 25–30 minute starting check with no score or rank whose questions get harder with every right answer, and a starting map that opens with what the student already knows. Usage and cost are measured from day one so the price and commission stay sustainable.

**Learner promises.** Adaptive toughness is live in the starting check. Morning and night tip times are chosen in onboarding (tips themselves arrive in Sprint 7). Cheering: every check screen encourages, and the map opens with strengths; automatic cheer when a day or week goes down arrives in Sprint 11.

**Status of every requirement and agreed addition**
| Requirement | Status |
| --- | --- |
| WhatsApp OTP first, SMS backup | Done (dev mode until the Meta and MSG91 accounts are connected in HQ) |
| Parent consent by WhatsApp link | Done — lawyer review of the notice and parent page before launch |
| One phone plus web, 2 self-service moves in 30 days | Done |
| 25–30 minute diagnostic, no score | Done |
| Video cost card on the HQ dashboard | Done — needs Bunny or VdoCipher keys |
| Package cost per student and commission on net revenue | Done (unit economics page); package editor in Sprint 7 |
| HQ Integrations with feature locks | Done |
| App screens in the approved brand | Done |
| Landing page | Design locked; build in Sprint 4 |
| Per-subject AI teachers | Planned, Sprint 4 |
| Page builder with AI, approval and versions | Planned, Sprint 8 |

**Learning lens.** _Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._ The starting check draws questions of every answer format in the bank from every unit and adapts after each answer; the map opens with strengths. Not covered here: practice across all question types (Sprint 5) and exam-screen practice (Sprint 6).
