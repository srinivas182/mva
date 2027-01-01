# Leaders, gaps and recommendations — tracker

One place to see, sprint by sprint, what the market leaders do, where they fall short for our students, what MVA recommended, and whether each recommendation is built.

- Started 15 Dec 2026, after Srini noticed that reviews for Sprints 9–12 had dropped the learning lens and that Sprints 11–12 reviews were not posted in chat for approval.
- Updated at the start of every sprint (new rows, status "planned") and at the end (status changed to built / partly / moved).
- `scripts/check_sprint_reviews.py` (CI job `sprint-reviews`) fails when a sprint doc lacks a required review section or this tracker lacks the sprint.
- Template for every review: `docs/sprints/review-template.md`.

**Leaders watched:** Allen (Allen Digital), Aakash (Aakash Digital, AIATS), Physics Wallah (PW Pi, Vidyapeeth, Test Pass), Unacademy, Vedantu, and SATHEE (IIT Kanpur, free, government-backed). Sources for each sprint are in that sprint's doc.

**Status key:** Built · Partly (what is missing is named) · Moved (to a later sprint) · Waiting (built, needs a key, account or field test).

## The learning lens across sprints

The question Srini asked every sprint to answer: *does this make learning engaging and interactive, so students grasp concepts and get trained for every scenario and question type?*

| Question type or scenario | Where it is trained | Status |
| --- | --- | --- |
| Single correct answer (NEET, JEE Main) | Practice ladder L1–L5, tests, mocks (S5, S6) | Built |
| More than one correct (JEE Advanced) | Answer format in practice (S5); IIT partial marking, coach and risk report (S21A); Advanced mocks (S21B) | Built: partial marking and coach (21A); mocks in 21B |
| Numerical / integer answer | Practice and JEE Main mocks (S5, S6) | Built; Maths pipeline in S20 |
| Assertion–reason, statement I/II, "how many statements are correct" (NEET patterns) | Pattern catalogue per topic (S1), every pattern in turn on the ladder (S5), wanted board steering contributors to thin types (S13) | Built as patterns; past-paper frequency needs past papers uploaded |
| Paragraph / comprehension, matrix match (JEE Advanced) | Passages (question stems) and matching lists in practice, tests and review (S21A) | Built (21A); demo content and mocks in 21B |
| Diagram and graph reading | 3D scenes and ray diagrams (S2, S4); diagram questions from past papers need HQ completion (S1) | Partly |
| Traps and misconceptions | "Why not B?" for every wrong option (S1, S5); trap clips (S2); traps in night tips (S7); batch trap of the week (S10); lecturers' classroom traps (S13) | Built |
| Lucky guesses vs real learning | "How sure are you?" confidence tag; sure-but-wrong first in the notebook (S5) | Built |
| Forgetting | Mistake notebook returns at 1, 3, 7, 14 days; flashcards with spaced repetition (S5) | Built |
| Time pressure and exam screen | NTA computer-based screen with all five palette states, timer, +4/−1 (S6) | Built |
| Pen-and-paper (OMR) exam day | OMR mode with camera scoring, Mayura Exam Day, readiness report with bubbling slips | Built (S14); field test with real phones before launch |
| Hands-on concept handling | 3D scenes the student turns, "now you try" steps (S4) | Built for the lens chapter; more chapters as content is produced |
| Explaining in own words | Explain-it-back | Built, S18 |
| Thinking like the paper setter | Examiner card per chapter (S1, S5); examiner exercises | Card built; exercises in S18 |
| Learning with others | Group challenges (same questions, group result, no ranks) (S10) | Built |
| Low days and stress | Gargi's kind replan (S4), automatic encouragement and light days (S12), Saathi and counsellors (S12) | Built |
| From exam to college seat | Certificates from sign-up, counselling guides and calendar, choice-filling practice and seat decisions, after-results estimate and predictor, scholarships, talent search (S22) | Built; real closing ranks after HQ import |

**Open learning-lens gaps to keep in view:** JEE Advanced formats (S21), explain-it-back and 3D problem scenes (S18), OMR field test with real phones (S14 built), past-paper frequencies (needs the papers uploaded), real content for more chapters (content production after all sprints).

## Sprint 0
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Native apps with lecture video and downloads; separate web | Heavy apps and video on low-cost phones and weak networks; app and web differ | One Expo codebase for Android, iOS and web; performance budgets in code; offline-first data | Built |
| Same lecture library for everyone | Little interactivity or visualisation | Shared scene engine and domain rules so every later sprint can be interactive | Built (engine in S2) |

## Sprint 1
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Fixed question banks and DPP sheets | Strong students run out; others repeat | Generation per examiner pattern × 5 levels, duplicate check | Built — waiting for the AI key |
| Solution for the right option only | No reason why a wrong option tempted | Every wrong option tied to a misconception | Built |
| Faculty know-how stays with faculty | Students never see what the examiner asks | Examiner card per topic; pattern catalogue with past-paper frequency | Built — frequencies need past papers |
| Manual rewrite on syllabus change | Slow | Regenerate only changed units, with expert review | Built |

## Sprint 2
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Long recorded or live lectures | Data-heavy; buffering in villages | 8–10 minute scene lessons; audio-only to 720p ladder; captions | Built |
| Watch-only animation (BYJU'S style) | Student cannot handle the object | Same scene file plays as video and as interactive 3D in the app | Built (app side in S4) |
| No check that an idea landed | — | Checkpoint per scene; toughness steps up on right answers, replay on wrong | Built |
| CDN choice tuned for cities | No published rural performance | Provider chosen by field test on village phones | Waiting — trial accounts and testers |

## Sprint 3
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| SMS OTP sign-in | SMS fails in weak-signal villages | WhatsApp OTP first, SMS backup | Built — waiting for Meta/MSG91 |
| Consent as a tick box | Under-18 data rules (DPDP) | Parent consent by WhatsApp link, withdrawable | Built — legal review before launch |
| Timed, ranked admission tests | Low day-one score scares beginners away | 25–30 minute starting check, no score, harder after right answers | Built |
| "Last device wins" | Shared family phones | One phone plus web, 2 self-service moves in 30 days | Built |

## Sprint 4
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Lectures to watch; Ask AI in the player (PW Pi) | Nothing to handle | 3D "now you try" scenes; toughness rises inside the lesson | Built (lens chapter) |
| Personalised schedules (Allen) | Batch moves on when days are missed | Planner re-spreads missed work over 3 days with Gargi's kind note; dual track | Built |
| AI doubts (PW, Allen, SATHEE) | Answers nobody checks | Labelled AI teacher per subject; unsure or unhelpful answers go to experts | Built — waiting for the AI key |
| Heavy video | Weak signal, small phones | 3D drawn on the phone, encrypted overnight downloads, captions | Built |

## Sprint 5
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Adaptive quizzes, Improvement Book (Allen) | Sets fixed by batch; mistakes re-attempted only when remembered | Ladder L1–L5; self-fixing mistake notebook at 1/3/7/14 days | Built |
| Quizzes after lectures (PW) | No sense of how sure the student was | Confidence tag; sure-but-wrong first | Built |
| Solutions only | Why the wrong option tempted is never taught | Hints in two steps, worked solution, "why not B?" | Built |
| Online practice | Needs a connection | Encrypted offline packs; sync later | Built |
| — | Question types practised at random | Every question type and answer format in turn per chapter | Built for single, multiple, numerical, integer; Advanced formats S21 |

## Sprint 6
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| AITS / Test Pass with All India Rank | Rank pressure; analysis up to 48 hours later | Instant analysis: marks lost, easy marks left, time sinks; no rank | Built |
| Analysis names weak topics | Next days do not change | Chapters to fix go straight into the plan | Built |
| CBT practice at centres | New computer-based NEET from 2027 | NTA screen on phone and web with all five palette states | Built |
| — | Papers built without enough questions | Coverage gate shows HQ what is short | Built |

## Sprint 7
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| AI help inside a video or book | Not where the student is stuck | Ask Mayura: type, voice or photo, routed to the right AI teacher | Built — waiting for the AI key |
| Parent updates lead with ranks | Pressure at home | Sunday WhatsApp effort summary; marks only if the student shares | Built — waiting for WhatsApp |
| Reminders by batch schedule | Not about the student's own plan and mistakes | Gargi's morning and night tips from the day's plan, mistakes and traps | Built |
| Monthly fees | Cost per student unknown | Package editor with live cost, GST, fees, margin | Built |

## Sprint 8
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Cash referrals up to ₹10,000 (PW) | Students turned into sellers | Free days or small cashback, monthly cap, no leaderboard | Built |
| Static marketing pages | Changes need developers | Page builder with AI drafts, approval and version history | Built |
| City-phone performance | Budget phones at 4 GB RAM | Budgets for a 4 GB Android phone | Built |
| — | Security checked late | Two-step sign-in for HQ and experts, headers, audit log, ASVS/MASVS checklist | Built; outside pen test before launch |

## Sprint 9
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Affiliates paid per sign-up through networks | Codes on coupon sites; rewards for sign-ups, not students who stay | Direct partner portal; share of net revenue after the refund window | Built |
| School programmes (PW SIP) | Schools cannot see seat use, or see ranks | Seats by phone number; who has started; nothing about marks or wellbeing | Built |
| Network dashboards | Opaque payouts | KYC once, monthly payouts with TDS statement and plain hold reasons | Built |
| — | Misuse punishes students | Alerts pause money, never students | Built |

## Sprint 10
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Two-teacher batches, mentors (PW, Allen) | Rural college lecturers see nothing of their students | Faculty portal: chapter heatmap, most-missed questions, who needs a nudge, focus chapter, batch test | Built |
| Rank comparisons in study rooms | Pressure | Heatmaps and single-student pages, never sorted lists | Built |
| WhatsApp/Telegram groups | Minors and strangers mixed; numbers shared | College, open and friends groups; nicknames; screened friends chat (off by default) | Built |
| One mentor per student | Does not scale | Mentors see only who needs them this week | Built |

## Sprint 11
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Government tie-ups with PW (30-day courses, 5,000 students); Avanti Fellows (selective); Andhra Pradesh free coaching in junior colleges | A test picks the few; short bursts; help stops when the teacher leaves | Sponsor role; bulk seats and whole-college sponsorship (every verified student free, all year) | Built |
| Fee per batch, many plans | Confusing for parents | Yearly fee per course by default; NEET + JEE bundle saves ₹1,900 | Built |
| CSR reports as annual PDFs | Sponsors see little live evidence | Impact reports and utilisation certificates from group totals (min group 10) | Built |

## Sprint 12
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| PW Prerna helpline (10 am–9 pm, six days); Allen Sanishtha centre in Kota | Help is a phone number or a city campus; it waits to be asked for | Daily check-ins, light days, automatic encouragement; private to the student | Built |
| Helplines closed at night; mixed qualifications | No clear path from "I'm stressed" to a qualified person or an emergency | Saathi with crisis protocol (Tele-MANAS 14416, 112), counsellor alert without student details | Built — waiting for the AI key |
| Rank lists and marks-based batches (Supreme Court, July 2025, told institutions to stop) | Pressure built into the product | Kind start and wind-down tips; no ranks, no pressure words | Built |
| Counsellors on campus (Allen, Kota) | Rural students far from any campus | Counsellor portal, booking, video or call, chat 5 minutes before | Built — waiting for Exotel |

## Sprint 13
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Unacademy: educators apply with documents and a demo class | Contribution is a hiring funnel; a good rural lecturer has no way in | Contributor portal with bulk uploads and a "wanted" board built from coverage gaps | Built |
| PW Pi "AI Quiz" generates questions from any lecture | No visible check of the answer, syllabus fit or copying | AI quality report per item; HQ approval; automatic production of hints, solutions and "why not B?" | Built — waiting for the AI key for photos and real completions |
| Exam keys challenged every year (17 errors flagged in JEE Main 2026 session 1) | Reports go nowhere visible; contributors never learn what confused students | Feedback loops to the item's contributor and experts; fix count shown to reporters | Built |
| 3D and visuals judged from a still | "Looks wrong" without the angle or moment | 3D reports carry the camera view, moment and snapshot | Built (opening the builder at that view: Partly) |
| Offline downloads | Fixed or withdrawn items stay on the phone | Sync swaps changed items in offline packs on every connection | Built |

## Sprint 14
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| PW, Unacademy, Aakash: offline CBT mocks at city centres | Rural students far from a centre practise on a phone (touch, not mouse) | The NTA screen faithful on a computer (keypad, mouse, instructions screens, first-time practice round); lab mode for college computer labs | Built |
| Allen and PW post paper tests home with OMR sheets the student marks by hand | Bubbling mistakes never caught | Printable MVA OMR sheet read from a phone photo; doubtful bubbles confirmed; bubbling mistakes in the analysis | Built |
| Mocks end in an All India Rank | Pressure; the rank says nothing about what to fix | Mayura Exam Day once a month at the real exam time; personal readiness report; college totals; no rank | Built |
| Exam-day rules as a PDF | Documents, travel, sleep and the last week left to chance | Exam-day checklist and last seven days with Gargi; HQ updates it from NTA's bulletin | Built |

## Sprint 15
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| PW reports daily active learners and minutes; Allen and Aakash report per-test analysis and national comparison | Learning gains for the same students are not reported | HQ outcome dashboard built on time on task, mastery movement and readiness; pilot baseline and endline gains | Built |
| Dropouts found through refunds (PW dropouts up 58% in FY25) | Drifting students are noticed late | Early warning to mentors and lecturers after 4 quiet days or a halving of minutes, alongside Gargi | Built |
| Outcomes judged after the fact | No pre-registered pilot | Pilot kit with success criteria locked before start, feedback forms, optional comparison group, PDF report | Built |
| Network, low-end phone and offline failures are invisible | Rural failures go unmeasured | System health page, crash and slow-screen reports, backup drill, sync retries and conflict tests | Built |

## Sprint 16
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| PW: fixed, faculty-curated banks (28,000+ questions in a series); Allen and Aakash: fixed modules and papers | Banks run out for daily practisers, and answers get shared | Parametric templates: checked variants with fresh numbers, answers computed exactly, misconception distractors kept | Built (16A, #72) |
| Repeats judged by eye | Same skeleton, new numbers counted as "new" | Skeleton fingerprint and template family; no family or skeleton repeat within 60 days for a student | Built (16B, #73): practice, tests and mocks |
| Banks planned per edition | No signal when a chapter runs thin for real students | Freshness buffer per chapter, level and question type; nightly refill, templates first, AI within budget | Built (16C, #74) |
| Web assets with unclear licences | Legal risk for 3D and visual assets | Model licences recorded; NC, ND and SA refused; CC BY credits shown | Built (16D, #75) |

Learning lens (end of Sprint 16): fresh numbers for every numerical question type (kinematics, current electricity, mole concept, genetics ratios, sequences and series) once a template is approved; no "same question, new numbers" repeats inside the 60-day window; the levels just above where active students are refilled first. Still open: the S17 skill score and stepping stones, and the S18 guided solve-with-me.

## Sprint 17
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| PW, Embibe: rank predictor from marks after mocks | One rank number after a full mock: pressure, not a plan | Personal skill score per chapter and readiness, predicted score range, always with "focus here next"; no ranks | Built |
| Fixed banks with set levels | Badly made or mis-levelled questions go unnoticed | Item analytics: difficulty, discrimination, distractor pull; re-levelling; confusing items held | Built |
| Weak chapters listed after tests | No step back after a wrong answer | Stepping-stone questions, then the missed idea again in fresh numbers; question-type map | Built |
| Streaks and daily targets that punish missed days | Hurts students with patchy access | Chosen daily goal, forgiving streaks, weekly recap from own mistakes, refresh session | Built |

## Running totals (agreed 25 Dec 2026)
| Sprint | Gap average: leaders | Gap average: MVA | Learner experience (walkthrough average, after fixes) |
| --- | --- | --- | --- |
| 16 | 4.3 | 8.3 | – (walkthroughs start in S17) |
| 17 | 4.5 | 7.8 | 9.0 (7.0 before fixes) |
| 18 | 3.8 | 7.5 | 9.0 (7.3 before fixes) |
| 19 | 3.8 | 7.2 | 9.0 (8.1 before fixes) |
| 20 | 4.5 | 8.0 | 9.0 (7.1 before fixes) |
| 21 | 4.3 | 8.2 | 9.0 (8.1 before fixes) |
| 22 | 3.3 | 8.3 | 9.0 (8.3 before fixes) |
| 23 | 2.7 | 8.3 | 9.0 (8.1 before fixes) |
| 24 | 3.0 | 8.3 | 9.0 (8.1 before fixes) |
| 25 | 2.7 | 8.3 | 9.0 (8.1 before fixes; whole journey) |
| 26 | 3.3 | 8.9 | 9.0 (8.0 before fixes) |
| 27 | 3.8 | 9.0 | 9.0 (7.6 before fixes; HQ screens only) |
| 28 | 3.3 | 8.8 | 9.0 (8.3 before fixes) |
| **Sprints 16–25** | **3.7** | **8.0** | **9.0 after fixes in every sprint (7.0–8.3 before)** |

## Sprint 18
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| PW, Allen, Aakash, Unacademy: long filmed or live lectures | Hard to finish on a phone and patchy data; passive watching | Six short chunks per topic, a "now you try" every 60–90 seconds, board, slides, equations and graphs, no avatar | Built (Kannada voice and MP4 export with S24) |
| Doubts handled outside the video | Student leaves the lesson and waits | Ask the teacher on every scene, about that scene | Built |
| Written or recorded solutions after a wrong answer | Student watches; does not do | Solve with me: the student does each step, with hints | Built: choose-the-step and fill-a-value (S21C) |
| No check of understanding in the student's own words | Memorised answers pass as understanding | Explain it back, checked by the AI teacher | Built |
| Trap lists in notes | Traps are read, not practised | Spot the trap, be the examiner, 3D problem scenes | Built: drag-the-object optics bench (S21C); more drag scenes with the engine visuals (S22–S24) |

## Sprint 19
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| PW: free chapter-wise mind maps (PDF) | Static: no questions, not personal | Topic and chapter packs that end in questions; a concept map in the student's own skill colours; branded notes and cheat-sheet PDFs | Built |
| Allen NCR, PW NCERT Punch, Aakash advice: NCERT line-by-line questions | A separate book; no jump from a missed question to the NCERT line | NCERT page-and-line references on questions; "NCERT lines asked before" practice | Built (books received 25 Dec; tagging next) |
| Aakash 20-year PYQs, SATHEE: chapter-wise trend tables | Printed tables, not tied to the student's weak question types | Past-paper analysis worked out from tagged questions and matched to the student's skill score | Built |
| English-only revision material | Kannada-medium students translate alone | English–Kannada glossary per chapter, approved by experts | Built |
| Repeater batches repeat the course | No plan from last year's gaps | Repeater track: compressed cycle, weak chapters first, more mocks | Built |


## Sprint 20
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Test series copy NTA's CBT; most "NEET mocks" are on screen | Not exact; NEET is pen-and-paper | Exact NTA CBT for JEE (all seven buttons, palette, language view, instructions); NEET rehearsals in OMR mode | Built (Hindi/Kannada question view moved to S24) |
| All-India test series at fixed times | Rehearse the paper, not the day | Five exam-day rehearsals at the real time, whole-day plan, debrief | Built |
| Nerves left to the student | No routine for the opening minutes | Two-minute breathing routine, own first-10-minutes plan | Built |
| Doubts to anonymous experts | Not the student's own lecturer | Doubts escalate to the batch lecturer, then MVA experts | Built |
| PDF or long-video past-paper solutions | Hard to follow on a phone | Short solve-with-me board video per past question | Built (also for every test question) |

## Sprint 21
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Aakash, PW, Allen: JEE Advanced test series in all four formats | Partial marking explained in blogs, not trained | One marking engine with IIT's partial rule; a coach after every one-or-more answer; weekly risk report | Built (21A) |
| Matching lists and passages only in full mocks | No ladder for these formats | Matching lists and question stems on the depth ladder (L6–L7), in practice and tests | Built (21A, 21B) |
| One year's pattern fixed for the season | IIT changes the pattern every year | Each section's rule in the blueprint, editable in HQ | Built (21B) |
| Full mocks with ranks | Pressure, same paper for all | Paper 1 and Paper 2 mocks on the CBT screen, marks by format, no rank | Built (21B) |
| Recorded or text solutions | Watched, not done | Solve with me: choose the step, fill the value; drag-the-object scenes | Built (21C) |
| Flat slides, few non-interactive 3D animations | Not modern, not interactive | MVA visual standard; GLB models with labels; HQ visual score and model needs | Built (21D) |
| Static textbook diagrams | Not exact in 3D, not animated | Engine-built Biology cells and sections, meter bridge, optical bench (set 1) | Partly: set 1 built (21E); about 28 more in S22–S24 |

## Sprint 22
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| PW, Allen, Careers360: document lists in counselling guides | Listed only after results; taluk offices need weeks; nothing for parents or in Kannada | Certificates checklist from sign-up, monthly and weekly reminders, the parent's list in Kannada on WhatsApp | Built (22A) |
| Blogs and live pages for KEA, MCC, JoSAA | Dates scattered; no practice; Freeze/Float/Slide only explained | Step-by-step guides with official links, HQ-set dates, practice choice filling, a personal counselling calendar | Built (22B) |
| PW Career Wallah, Careers360 predictors | Full predictor and counselling paid or offline; a list, not a decision | Free predictor on official closing ranks, safe / likely / reach, estimate mode before results | Built (22C) |
| Scholarship pages on coaching sites | Deadlines missed; nobody reminds the family | Scholarship finder (SSP, Vidyasiri, NSP, HQ-added) with reminders to student and parent | Built (22D) |
| ANTHE, PWSAT scholarship tests | Discounts only on their own coaching fees | Free MVA talent search with light proctoring; sponsor-funded scholarship seats awarded by need | Built (22E) |
| Static textbook diagrams | Not exact in 3D, not animated | Engine visuals set 2: eye, ear, chromosome, sperm, ovum, blastocyst, bacterium, phage, HIV | Built (22F); about 19 more in S23–S24 |

## Sprint 23
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| NTA daily JEE question on social media; teachers' quiz channels | Broadcast to all, answered in comments, no record or follow-up, nothing without data | Lecturer's question of the day (app and WhatsApp A/B/C/D), reveal with "why not", batch split for the lecturer, counted in the skill score; 5 adaptive questions a day on WhatsApp | Built (23A) |
| Online classes replace the college teacher | College staff cut out | College sessions by the college's own staff, weak topics first; optional live doubts on the lecturer's own Meet/Zoom with doubts collected first | Built (23B) |
| Weekly points leaderboards (Unacademy) | The bottom is shamed every week | Opt-in effort shout-outs (top 3–5 only), batch challenges, badges | Built (23C) |
| Coaching ERPs: fee, attendance and rank reports | Principals get no learning report | Principal/HOD dashboard and printable monthly report | Built (23D) |
| Paid 1:1 mentors (Iconic tier) | Costly; city toppers | Alumni mentors from the same district, checked by HQ, moderated | Built (23E) |
| One login per device | Shared family phones and lab tablets | Shared-tablet mode with PINs and lab mode | Built (23F) |
| Static textbook diagrams | Not exact in 3D | Engine visuals set 3 | Built (23G) |

## Sprint 24
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Paid Kannada batches (PW); app and tests stay English | Kannada only in the teacher's voice | Kannada app screens with a language switch and English fallback | Built (24A) |
| Teach in Kannada, exam in English | No bridge to English exam terms | Tap any term for its Kannada meaning with the English exam word; lessons switch language mid-scene | Built (24B) |
| NTA bilingual booklets (language + English) | Mocks are English only | Bilingual CBT toggle as NTA prints it; JEE Advanced English | Built (24C) |
| A new language means new batches and teachers | Slow and costly | HQ-added languages with AI-generated strings, glossary and content, with coverage checks | Built (24D) |
| Streams for good phones | Low-end phones stall | Kannada AI voice and small MP4 export per topic | Built (24E) |
| Accessibility claimed, not tested | Screen readers and large fonts break | Accessibility audit (labels, contrast, font scaling, targets, colour-blind states); iOS build ready | Built (24F) |
| Flat textbook diagrams | Not interactive | Engine visuals set 4 | Built (24G) |

## Sprint 25
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Apps slow or fail on result and mock days | No load numbers, no peak plan | k6 load tests for real peaks; fixes; published numbers and server sizes | Built (25A) |
| Security rarely published; edtech breaches | Student records exposed | OWASP ASVS L2 audit, role authorisation tests, dependency audits in CI | Built (25B) |
| Parental consent as a checkbox | Not verifiable; children tracked | DPDP Rules 2025 review: notice, verifiable consent, no tracking, download/erase, breach runbook | Built (25C) |
| Colleges asked to adopt without costs | Unknown cost per student | Per-student cost estimate per year; clean import templates | Built (25D) |
| Releases without runbooks | Outages and lost data | v1.0 release with deployment, backup, restore drill and monitoring runbooks | Built (25E) |

## Sprint 26
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| OTP sign-in with no visible bot check | SMS pumping and targeted code floods | Turnstile, genuine-app check, per-IP and nationwide code caps with alerts; staff lockout across IPs and new-device alerts | Built (26A) |
| Staff use passwords plus SMS or app codes | Phishable second factor | Passkeys (WebAuthn) for staff; HQ behind Cloudflare Access | Built (26B) |
| Warnings after fake fee or scholarship messages | Parents and students phished | "MVA never asks for this code" in every code; Stay safe card; SPF, DKIM, DMARC; look-alike domain watch | Built (26B) |
| Uploads stored as they come | Malware in files staff open | ClamAV scan before storing; fail closed | Built (26C) |
| Payouts to whatever bank details are on file | Payout theft by changing details | 48-hour hold after a bank, UPI or PAN change, with alerts; re-checked at paying time | Built (26C) |
| Servers run as root; backups beside the data | Ransomware, wiped data | Non-root read-only image; encrypted immutable off-site backups; weekly restore drill that decrypts; gitleaks and Semgrep in CI | Built (26D) |
| AI tutors without published guardrails | Prompt injection, unsafe answers, runaway cost | Input and output checks on Ask Mayura; daily AI spend cap per student; no AI during scored tests (server-enforced) | Built (26D) |

## Sprint 27
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Human teachers filmed in Hindi and English | Almost no Kannada-first lessons; dubbing is costly | Sarvam native Indian voices for English and Kannada, a voice per AI teacher | Built (27A) |
| Avatar presenters at $1–7 a minute | Cost grows with every minute and language | No avatars; HeyGen removed; name badge cards | Built (27A) |

## Sprint 28
| Leaders do | Their gap | Our recommendation | Status |
| --- | --- | --- | --- |
| Printed modules, mind maps and formula sheets | Same for everyone, no Kannada, not linked to videos or practice | Topic and chapter mind maps that open the lesson part or practice; notes and cheat sheets in English and Kannada, print and phone | Built (28D) |
| Large content teams fix errors by the next edition | A mistake stays in print for months | Content Studio: pinned feedback, AI redraft, needs-update ripple, publish per chapter | Built (28A–28C) |
