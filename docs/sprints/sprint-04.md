# Sprint 4 — Planner, lessons, offline, 3D viewer, web app, teachers, website

Approved by Srini on 13 Dec 2026.

## Start-of-sprint review

### What the leaders offer today (checked 13 Dec 2026)
- **Physics Wallah:** PW Pi (about ₹300 a month): recorded lectures, quizzes, downloadable notes and "Ask AI" inside the video player (typed or spoken). PW Books app (launched 11 July 2026): digital books with AI doubt solving by text and voice. Sources: pw.live (PI OTT guide; PW Books launch).
- **Allen:** app with personalised schedules, adaptive quizzes, 24×7 doubt help (AI plus faculty), Improvement Book for re-attempting mistakes, flashcards; tests give an All India Rank. Sources: Allen app store listing; allen.in; dlp.allen.ac.in.
- **Aakash:** Aakash Digital 2.0 with AI performance analysis, live doubt sessions (11 AM–10 PM), progress tracking and parent updates. Sources: Careers360 (March 2025); aakash.ac.in.
- **Unacademy, Vedantu:** mainly live classes.
- **SATHEE (IIT Kanpur, government):** free JEE, NEET and SSC coaching with AI tutors, mocks and videos. Source: Google Play listing.

AI doubt help and a "personalised plan" are now standard, and free from SATHEE. MVA must win on what nobody does.

### Their gaps
Long lectures to watch, nothing to handle; heavy video on weak signal and small phones; ranks and pressure at the centre; batch schedules move on when a student misses days; AI answers without a visible check; parents need an app or a meeting.

### What makes MVA unique in this sprint
| For | What we build |
| --- | --- |
| Students | Lessons of 8–12 minutes in scenes, each ending in a "now you try" 3D moment the student controls; toughness rises inside the lesson after correct answers |
| Students | 3D scenes drawn by code on the phone (a few MB instead of hundreds); size shown before every download; audio with captions when the signal is weak; next day's lessons downloaded overnight on Wi-Fi |
| Students | Ask the subject teacher at the exact moment in a lesson; the answer replays the 3D scene with the student's numbers. AI answers are labelled; "this didn't help" and low-confidence answers go to a subject expert |
| Students | A forgiving daily planner from the starting map, exam date and daily time. A missed day is re-spread over the next 3 days with a kind note from Gargi, never a red mark. Dual track: shared Physics and Chemistry chapters done once |
| Parents | Sunday WhatsApp message gains "planned days done" (no app, nothing about wellbeing) |
| Subject experts | Scene-by-scene lesson review with notes; nothing reaches students unapproved |
| HQ | Planner rules (spread days, daily cap), teacher voice and avatar per subject, download and data use per student (feeds cost per student) |
| Everyone | Public website (locked v4) on the main domain, built from blocks the Sprint 8 page builder will edit |

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Lessons stop being something to watch: each ends in a "now you try" 3D moment the student controls, and toughness rises inside the lesson after right answers.
- Asking the subject teacher at the exact moment in a lesson replays the scene with the student's own numbers, so doubts are answered where they arise.
- The planner keeps a student moving through every chapter even after missed days, so no chapter's question types are skipped.
- Not covered here: practice across every question type (Sprint 5).

### Learner promises
Adaptive toughness inside every lesson; Gargi's kind replan message when a day is missed; morning and night tip slots filled from the plan (sending starts in Sprint 7).

## Decisions (13 Dec 2026)
1. Missed day: re-spread over the next 3 days.
2. Downloads: overnight on Wi-Fi by default, with a mobile-data switch.
3. Website: main domain, same platform, editable by the page builder.
4. iPhone: code stays iPhone-ready; App Store release later (Sprint 24 or on demand). Android first.
5. Price: ₹500 a month stays a placeholder; to be reviewed against PW Pi (₹300) and free SATHEE before launch.

## Parts
- **4A** Daily planner and replanning (API, HQ rules)
- **4B** Lesson player, 3D viewer, offline downloads, content protection
- **4C** AI teacher per subject, Ask-the-teacher, expert queue for answers
- **4D** App screens (Today, lesson, downloads), student web app, public website

## Progress — Sprint 4A (13 Dec 2026)
| Item | Status |
| --- | --- |
| Daily plan built from the starting map(s), the daily study time and the exam path(s): chapters close to strong first, then new, then not checked; strong chapters get practice only. Subjects take turns each day | Done |
| Practice starts at a level from the map (new L1, building L2, strong L3); revision comes back 3 days after practice | Done — the level rising inside practice comes with the practice ladder (Sprint 5) |
| NEET + JEE: a chapter in both syllabuses (same subject, same title, ignoring small wording differences) is planned once and counts for both | Done |
| Missed days: unfinished tasks are spread over the next 3 days (lightest day first), never more than 125% of the student's daily time; they keep the day they were first planned; Gargi's kind note ("No problem about the days you missed…"). Nothing is ever marked failed | Done |
| Works before a starting check exists (syllabus order), and needs consent like the rest of learning | Done |
| Today's focus line for the morning tip; a 7-day record of planned and done minutes (for cheering and the parents' Sunday message) | Done — sending tips in Sprint 7 |
| API: `GET /plan/today`, `GET /plan/week`, `POST /plan/tasks/{id}/done`; typed calls in the shared client | Done |
| HQ → Planner rules: spread days, busiest day allowed, plan-ahead days, lesson/practice/revision minutes, revise after | Done |

## Progress — Sprint 4B (13 Dec 2026)
| Item | Status |
| --- | --- |
| Lesson API: a chapter's lessons, the player payload, progress, model files. Only approved lessons, approved scenes and approved models reach students; a scene whose model is not approved plays as captions | Done |
| The plan's lesson tasks open the chapter's first approved lesson; finishing a lesson ticks off the plan task | Done |
| Lesson player on Android, iOS and web: scene by scene, the same 3D engine as HQ (touch to turn), captions, "think about it" question, 3D/2D switch, 2D ray diagram when the phone has no 3D | Done — ADR 0010 |
| "Now you try" for lens scenes: move the object (f/2 … 3f) and watch the rays; four levels from the lens formula, harder after each right answer, a hint and an easier step after a wrong one | Done — tested on web end to end |
| AI teacher label on every lesson ("Kanad, your AI Physics teacher"); "AI-generated 3D illustration" label when an AI model is used; demo lessons labelled | Done |
| Content protection: screenshots and recording blocked on Android and iOS; a moving watermark with the masked number on every platform | Done |
| Downloads measured per student (cost per student); size shown in the lesson list | Done — overnight Wi-Fi downloads and offline play are 4B part 2 |
| Demo lesson seeder (convex lens, marked as demo) | Done |

## Progress — Sprint 4B part 2 (13 Dec 2026)
| Item | Status |
| --- | --- |
| Offline lessons on Android and iPhone: the next three days of lessons (from the plan) are saved with their 3D models, encrypted (AES-256-GCM, key in the phone's secure keystore); a saved lesson opens instantly with no data | Done |
| Downloads only on Wi-Fi by default; "Also download on mobile data" switch (off by default). Saved when the app opens on Wi-Fi, and overnight (21:00–07:00) by a background job the phone runs when it can | Done — overnight timing is decided by Android/iOS, so it is best effort |
| Copies work for 7 days; watched lessons and expired copies are removed by themselves; sizes shown | Done |
| No signal: Today shows the last plan, saved lessons play, progress and "done" taps wait in an outbox and are sent when back online | Done |
| Signing in works offline with the last known profile; signing out removes every saved lesson | Done |
| "Me" screen (gold initial, top right): profile, lessons on this phone, mobile-data switch, sign out with a confirmation. Sign out removed from Today (Srini, 13 Dec) | Done |
| Web app streams only (no downloads), as decided | Done |
| Bottom bar from the approved design (Today, Learn, Practise, Me) with the design's icons. Learn: every chapter by subject with its map state and lesson; Practise: the week's practice and revision; Me: profile, downloads, sign out | Done (13 Dec) |
| Welcome, Starting check, Starting map and Today rebuilt to match the approved mock-ups (layout, type, colours, icons); checked side by side. Welcome keeps the newer approved headline ("From your village to your dream college.") and the full name | Done (13 Dec) |

## Progress — Sprint 4C (13 Dec 2026)
| Item | Status |
| --- | --- |
| One AI teacher per subject: Kanad (Physics), Nagarjuna (Chemistry), Sushruta (Biology, Botany, Zoology), Bhaskara (Maths), Gargi (coach). Lesson videos for a subject are presented by its teacher ("Namaste! I am Kanad, your AI Physics teacher…") instead of one presenter | Done |
| HQ → AI teachers: each teacher's narration voice and HeyGen avatar and voice (blank uses the main voice and presenter), and the questions-per-day limit (default 30) | Done |
| "Ask Kanad" inside every lesson: the subject's teacher answers about the scene on screen in short, plain steps; every answer is labelled "AI teacher"; when the student gives a distance for a lens, the 3D scene replays with their numbers | Done — tested on web with the AI service's offline sample answers |
| Unsure answers (confidence below 0.6) and answers marked "Didn't help" go to the subject experts' new "Doubts to check" queue; the expert's answer appears under the student's question. Experts never see the student's name or number | Done |
| A student who sounds distressed gets care, not teaching (trusted adult, Tele-MANAS 14416); the message is private and never shown to experts, lecturers, partners or parents | Done — full wellbeing support (Saathi, counsellors) is Sprint 11 |
| AI tokens for each question count as that student's running cost | Done |
| Fix: each student action now has its own rate limit (they shared one counter, so a busy starting check blocked asking the teacher) | Done, with a regression test |

## Progress — Sprint 4D (13 Dec 2026)
| Item | Status |
| --- | --- |
| Public website on the main domain from the same platform: the locked v4 landing page served at `/` as fast server-rendered HTML (about 32 KB plus 19 KB CSS, self-hosted fonts), with search and sharing tags | Done |
| Built from blocks (hero carousel, why join, learning loop, a student's day, made for the village, teachers, parents, final call and partners); every heading, line and list comes from page data, ready for the Sprint 8 page builder. A published page in the database replaces the default; drafts never show; only known blocks render; all text is escaped | Done |
| Phones: one column, readable dawn-to-night day section, hero scene below the text | Done — checked at 390 px and 1440 px |
| Links from HQ settings: student web app (default `/app/`), Android link (Play Store from Sprint 8), contact; the price line shows only once HQ sets it (price decision pending) | Done |

**Deployment notes (for after all sprints):** serve the student web app at `MVA_APP_URL` (default `/app/`; set Expo's web base URL to match); set `site.android_url` once the Play Store listing exists; Privacy and Terms pages come with the DPDP review.

## End-of-sprint review — Sprint 4 (13 Dec 2026)
**Leaders (as checked at the start of the sprint):** Physics Wallah (PW Pi at about ₹300 a month with Ask AI in the video player; PW Books with AI doubts by text and voice), Allen (personalised schedules, adaptive quizzes, AI plus faculty doubts, Improvement Book), Aakash Digital 2.0 (AI analysis, live doubt hours, parent updates), Unacademy and Vedantu (live classes) and SATHEE (free, government-backed, AI tutors). AI doubt help and a "personalised plan" are now standard.

**Their gaps that MVA now closes:** nothing to handle in a lesson (MVA: 3D scenes the student turns and "now you try" steps from the lens formula); heavy video on weak networks (MVA: 3D drawn on the phone, a few MB, encrypted overnight Wi-Fi downloads, captions); schedules that move on without the student (MVA: missed work re-spread over 3 days with a kind note); AI answers nobody checks (MVA: labelled AI, unsure or unhelpful answers go to subject experts); ranks and pressure (MVA: none).

**Learner promises:** toughness rises after right answers in the starting check and inside every lens lesson; Gargi's kind note when days are missed; the morning focus line is ready for tips (sending in Sprint 7); a distressed student gets care and privacy.

**Status of every requirement and agreed addition**
| Requirement | Status |
| --- | --- |
| Planner and replanning, single and dual track | Done (4A) |
| Lesson player and 3D viewer, 2D fallback | Done (4B) — check on a real Android phone with the Play Store test build |
| Offline encrypted downloads (Wi-Fi by default, mobile-data switch), outbox, offline Today | Done (4B part 2) — overnight timing is decided by the phone |
| Content protection (screen capture blocked on phones, moving watermark) | Done |
| Student web app (same codebase; streams only) | Done |
| AI teacher per subject, HQ voices and avatars, Ask Kanad, expert queue | Done (4C) — real answers once the Claude key is added in HQ |
| Bottom bar and screens matching the approved mock-ups; one-logo welcome with five messages | Done |
| Public website (v4) on the main domain, from blocks | Done (4D) |
| Page builder (AI drafts, approval, versions) | Planned, Sprint 8 |
| Price | Decision pending (placeholder hidden on the website) |

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Built: interactive lens lesson with "now you try" steps, Ask Kanad at the lesson moment, forgiving planner.
- Open: interactive lessons for more chapters come with content production; the AI teachers need the AI key.
