# Sprint 2 — Video, 3D and lesson media

## Requirement
Turn an expert-approved lesson script (scenes with narration, what is on screen, 3D models needed and checkpoint questions) into a finished lesson a rural student will love and understand, and that plays smoothly on a ₹8,000 phone on 3G:
1. **3D model library** built from CGTrader AI models, with automatic checks so every model is light enough for low-cost phones.
2. **Model shopping list with ready prompts**: for each pilot chapter, the exact CGTrader text prompt for every model the lessons need.
3. **3D scene builder** in HQ: place models, labels, arrows, camera moves and animations against the narration timeline.
4. **Media pipeline**: narration (English, Indian accent) → rendered 3D scenes → captions → assembled video in several qualities, plus avatar clips only where a teacher face helps.
5. **Video provider decision** (Bunny Stream vs VdoCipher) by test, not by brochure.
6. **Media review** by experts before anything is published.
7. **Gate 1**: one finished chapter per subject (Physics ray optics, Biology cell structure) judged by you and the experts.

## What the market leaders do
- **Allen, Aakash**: recorded and live classroom lectures — teacher, board and slides; long sessions (often an hour or more).
- **Physics Wallah**: teacher-led recorded and live lectures at low price; some animated segments.
- **Unacademy**: educator-led live and recorded classes; quality depends on the educator.
- **BYJU'S** (the animation reference most students know): polished 2D/3D animated concept videos.

## Their gaps for our students
- Lectures are long and data-heavy; streaming them on weak rural networks means buffering or blurry boards.
- Animation, where it exists, is watch-only: the student cannot rotate the lens, open the cell or move the object.
- Videos are not tied to what the examiner asks: no checkpoint that confirms the idea landed before moving on.
- Same lecture for everyone; no text or audio-only fallback when data runs out.

## How MVA does better in this sprint
- **Short, scene-based lessons (8–10 minutes)** where every scene teaches one idea and ends with a checkpoint question from the topic's patterns.
- **One scene, two ways**: the same scene file renders the video *and* (from Sprint 4) runs as an interactive 3D scene in the app, so students can rotate, zoom and play with the model after watching.
- **Built for weak networks**: quality ladder from audio-only (≈48 kbps) and 240p up to 720p; captions on every lesson; overnight Wi-Fi downloads (Sprint 4).
- **Accurate 3D at low cost**: AI-generated models from CGTrader, automatic size checks and optimisation, an AI look-check of rendered views, expert glance for anatomy, "AI-generated 3D illustration" label and "Report a problem" in the app.
- **Avatar only where it helps** (introduction, summary, encouragement), not for the whole lesson — keeps cost down and attention on the concept.

## Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Lessons become short scenes, each teaching one idea and ending in a checkpoint question drawn from the topic's patterns, so a student checks understanding every few minutes instead of after an hour.
- The same scene file becomes interactive 3D in the app (Sprint 4): students turn the lens, move the object and watch the image move, which builds the picture behind the formula.
- Trap clips (20–30 seconds) teach the common wrong turns directly.
- Not covered here: practice across every question type (Sprint 5).

## Learner promises in this sprint
- **Checkpoints that adapt**: each scene ends with a checkpoint question. Right → the next checkpoint steps up a level (and a bonus challenge is offered); wrong → a 20–30 second "see it again" replay of the key moment, then an easier question. The same rule as practice: toughness rises with correct answers, never a dead end.
- **Trap clips**: every lesson also produces 20–30 second clips for the topic's traps ("why students pick the wrong sign for u"). These feed the **night tips** from Sprint 7.
- **Play after watching**: the scene file opens as interactive 3D in the app (Sprint 4) — rotate the lens, move the object, watch the image move.

## Decisions (Srini, 13 Dec 2026)
- **Voice**: HQ chooses and connects **Azure AI Speech or Google Cloud Text-to-Speech** (both English-India voices) from an HQ *Voice and avatar* settings page; keys stored encrypted; switching provider needs no code. This page becomes part of HQ → Integrations in Sprint 3.
- **Avatar for the trial**: one friendly teacher presenter named **"Kavya Ma'am"** — a HeyGen stock avatar with an Indian look and English-India voice, used only for lesson openings, summaries and encouragement. A second presenter ("Arjun Sir") can be A/B tested later.
- **CGTrader**: paid subscription (Premium: up to 100 AI generations a month, shared with library downloads; unused allowance does not roll over). Paid-plan AI outputs are owned by us; shared outputs must say they are AI-generated (our label does this). Files are kept by CGTrader only 30 days after a subscription ends, so every model is backed up to MVA storage on upload.

## Sub-sprints
| Part | Scope |
| --- | --- |
| 2A | Voice and avatar settings (Azure / Google, HeyGen, presenter), model shopping list with CGTrader prompts and monthly quota, model library upload with inspection, budget check, optimisation and approval |
| 2B | Scene builder (web 3D), AI first draft of scenes, turntable previews and AI look-check of models |
| 2C | Media pipeline: narration, rendering, avatar clips, captions, assembly, quality ladder, trap clips; media review with partial re-render |
| 2D | Video provider test on real networks, decision, Gate 1 with the two pilot chapters |

## Detailed specification

### 1. Model shopping list and CGTrader prompts
- From every approved lesson script, collect the *3D models needed*; merge duplicates across topics and exams (one "convex lens" serves NEET and JEE).
- For each model the AI writes a CGTrader-ready prompt: object, shape and proportions, parts that must be separate (so they can be labelled or animated), colours, style (clean educational, no text in textures), and size limits.
- HQ board per chapter: **Prompt ready → Generated → Uploaded → Checked → Approved**, with copy-prompt button and how many models are left in this month's quota (about 100/month).

### 2. 3D model library
- Upload GLB (the format CGTrader AI exports). Metadata: name, subject, tags, source (CGTrader AI), prompt used, licence note, uploaded by.
- **Automatic checks and fixes** (in the AI & media service):
  - triangles ≤ 50,000, textures ≤ 1024 px, file ≤ 3 MB after optimisation (simplify only when needed, textures resized to WebP, geometry quantised — see ADR 0007);
  - named parts listed, so the scene builder can label or animate them;
  - **turntable preview** (front, side, top, 3/4 views) rendered automatically;
  - **AI look-check** of the rendered views: "does this look like a convex lens / animal cell?", with notes;
  - anatomy and other high-risk models go to an expert for a quick glance.
- Status: Draft → Checked → Approved; only approved models can be used in published lessons. Every model carries the "AI-generated 3D illustration" label.

### 3. 3D scene builder (HQ, web)
- Opens a lesson script; each scene has a 3D stage and a timeline that follows the narration audio.
- Add approved models; move, rotate, scale; show/hide parts; colour highlight; labels and arrows that point at named parts; text and formula cards.
- Animations: rotate, move along a path, cut-away / exploded view, fade, and **ray paths** for optics (rays drawn from object through lens/mirror with correct geometry for the given u and f).
- Camera: preset shots (front, close-up, orbit) and smooth moves between them.
- **AI first draft**: the builder drafts each scene from the script (models placed, labels, camera), HQ adjusts. Saved as a versioned scene file (JSON) used for both video and the in-app interactive scene.

### 4. Media pipeline
- **Narration**: text-to-speech in English with an Indian accent; word timings kept for captions and timeline sync. Pronunciation list for science terms (e.g. "Huygens", "mitochondria").
- **Rendering**: each scene rendered from the scene file in a headless browser (same 3D engine as the app) to frames at 1280×720, 30 fps.
- **Avatar clips** (HeyGen): optional per scene — introduction, summary, encouragement — generated from the script line.
- **Assembly**: FFmpeg joins scenes, narration, avatar clips, captions and background music bed (low); loudness normalised.
- **Delivery ladder**: audio-only ≈48 kbps, 240p ≈250 kbps, 360p, 480p, 720p; H.264, 2–4 s segments; captions as WebVTT.
- Upload to the chosen video provider; playback tokens signed per user (wired to the app in Sprint 4).
- Jobs run in the queue with progress, retries and cost logged per lesson (TTS minutes, avatar seconds, render minutes, storage).

### 5. Video provider test (Bunny Stream vs VdoCipher)
- Same three lessons on both; measured on Jio, Airtel, BSNL and Vi in two pilot villages on low-cost phones: start time, buffering, 240p readability, offline download in the Expo app, protection, analytics, cost at 1k / 10k / 50k students. Decision recorded in ADR 0004 (see `docs/video-provider-test-plan.md`).

### 6. Media review
- Review queue gains **Videos** and **3D models**: watch with captions, check each scene, approve, ask for changes on a scene (with timestamp) or reject. Changes re-render only the changed scenes.
- Nothing is published without approval; every render is versioned.

### 7. Gate 1 (end of sprint)
- One finished chapter per subject: all topics with lesson video, scene files, approved models, notes, flashcards and questions at L1–L5.
- You and the experts judge: concept clarity, visual quality vs leaders, accuracy, playback on a low-cost phone on 3G, production minutes and cost per lesson. Go / fix before building the student app.

## Done-criteria
| Item | Done when |
| --- | --- |
| Shopping list + prompts | Every model in the two pilot chapters has a prompt and a status |
| Model library | Upload, optimise, budget check, turntable, AI look-check, expert glance, approval — tested with real CGTrader models |
| Scene builder | HQ can build and preview every scene of a pilot lesson; AI first draft works |
| Pipeline | A pilot lesson renders end to end into the full quality ladder with captions; cost per lesson recorded |
| Provider decision | Comparison done on real networks; ADR updated |
| Media review | Experts approve/reject videos and models; partial re-render on changes |
| Gate 1 | Two chapters complete and judged |

## Not in Sprint 2
Student app lesson player, offline downloads and interactive 3D in the app (Sprint 4); HQ Integrations page (Sprint 3 — Sprint 2 uses keys in the service configuration).

## Risks
- **CGTrader AI model quality** varies: the look-check and expert glance catch wrong shapes; we regenerate with a sharper prompt.
- **Rendering time on CPU** for 3D scenes: acceptable for the pilot; GPU rendering only while rendering if needed later.
- **Licence**: confirm CGTrader's licence allows use inside a paid app and in rendered videos.

## Needs from Srini
1. Azure Speech and/or Google Cloud TTS key (entered in HQ → Voice and avatar).
2. HeyGen account (API access) for the "Kavya Ma'am" presenter.
3. CGTrader: confirm the plan in your account shows 100 AI generations a month; ask CGTrader support to confirm in writing that paid-plan AI models may be used inside a paid app and in videos.
4. Bunny Stream and VdoCipher trial accounts; two pilot villages and testers with low-cost phones on different networks.
5. AI key, past papers and the two experts — as already arranged.

---

## Progress — Sprint 2A (13 Dec 2026)
| Item | Status |
| --- | --- |
| Voice settings: HQ connects Azure AI Speech or Google Cloud TTS (English-India voices, speed), keys encrypted, one active, Play test line | Done |
| Presenter: HeyGen key, "Kavya Ma'am" by default, choose the look from HeyGen's avatars, use for opening / summary / encouragement | Done |
| Shopping list: models from lesson scripts merged across topics and exams, CGTrader prompts with separate parts and expert-check flag, copy prompt, mark generated, monthly allowance (100) with "left this month" | Done |
| Model library: GLB upload linked to the shopping list, inspection, automatic optimisation, phone-budget meters, named parts, 3D preview, "AI-generated 3D illustration" label | Done |
| Approval: HQ or subject expert; anatomy and fine-detail models need a subject expert; over-budget models cannot be approved; reject needs a note | Done |

## Progress — Sprint 2B (13 Dec 2026)
| Item | Status |
| --- | --- |
| Shared scene engine (`packages/scene-engine`): scene format, timeline, optics ray diagrams from the lens/mirror formulas, three.js renderer, validation — one engine for builder, video and app (ADR 0008) | Done |
| Scene builder: live 3D view, play and scrub, free look, objects (library models, labels that point at named parts, arrows, text/formula cards, ray diagrams), properties, timeline (show, hide, move, rotate, highlight part, explode, camera), save with versions | Done |
| AI first draft per scene or for the whole lesson; length suggested from the narration; only the subject's library models offered | Done |
| Expert review of scenes: send for review, approve or ask for changes; approval needs every model used to be approved; edits send a scene back to draft | Done |
| Turntable previews (four views rendered with the same engine) and AI look-check of each model | Done — look-check runs when the AI key is connected |
| Interactive scene in the student app | Sprint 4 (same engine) |

## Progress — Sprint 2C (13 Dec 2026)
| Item | Status |
| --- | --- |
| Narration: script split into sentences, each voiced with the connected voice (Azure or Google); exact caption timings from the audio. With no voice connected a silent sample is built and the video is marked "sample" | Done — real voice when the key is connected |
| Presenter "Kavya Ma'am" (HeyGen) for opening, summary and encouragement; a branded title card is used until HeyGen is connected | Done — HeyGen when key, avatar and voice ID are set |
| 3D scenes rendered with the same engine as the builder (ADR 0009), timed to the narration | Done |
| Assembly: parts joined, loudness evened, captions (WebVTT), streaming ladder 240p / 360p / 480p / 720p plus audio-only for very weak networks | Done |
| Smart rebuild: only parts whose scene, narration or voice changed are made again (checked: 2 of 4 parts reused) | Done |
| Trap clips: one short clip per common trap ("Watch out … students fall for it because … to avoid it …") | Done |
| Expert review of videos: watch, add notes at a moment (tied to that part), resolve notes, approve or ask for changes; approval needs a real voice, an approved script and approved scenes | Done |
| Build cost record per video (voice characters, presenter seconds, render time, storage) | Done |
| Separate media worker so long builds never slow the portals | Done |

Local check: a 43-second Thin lens lesson built end to end in 42 seconds on CPU (1280×720, 9.4 MB for all qualities).

## Progress — Sprint 2D (13 Dec 2026)
**Leaders and gaps for this part:** Allen, Aakash, Physics Wallah and Unacademy mostly stream from big CDNs and app players tuned for cities. Students on BSNL or Vi in villages see long starts, buffering and unreadable boards at low quality. None of them publishes how their videos play on weak rural networks. MVA chooses its provider by measuring on the phones and networks our students actually use, and checks that labels and formulas stay readable at low quality.

| Item | Status |
| --- | --- |
| HQ connects Bunny Stream and VdoCipher (keys encrypted, tested on save) | Done — needs trial accounts |
| Copy a built lesson to both, with captions; progress tracked; out-of-date copies flagged after a rebuild | Done |
| Tester link for village phones: no login, about 4 KB of script, blind "Video 1, 2, 3", shuffled order, measures start time, buffering, picture height and network type; two quick questions | Done |
| Comparison by provider and by network, latest results, open or close the link | Done |
| Cost at 1k / 10k / 50k students with editable prices (checked 13 Dec 2026) | Done |
| Decision recorded in HQ and ADR 0004 | Ready — waiting for field results |
| Gate 1 page: pilot chapters, per-topic readiness (pack, scenes, lesson video, trap clips, questions L1–L5), minutes, models, cost per lesson, judges' scorecards (five criteria, go / fix), HQ decision | Done — waiting for content approval and judging |
| Portals stay up when the AI service is down (fixed a dashboard crash found while testing) | Done |

**Still needed for Gate 1:**
- Bunny Stream and VdoCipher trial accounts.
- Testers in two villages.
- The AI key, so topic packs and questions can be generated for both pilot chapters.
- Voice and HeyGen keys, so videos have a real voice.
- Expert approval of packs, scenes and videos.
- Scorecards from Srini and the experts.

## End-of-sprint review — Sprint 2
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._

### Requirements status
| Requirement | Status |
| --- | --- |
| 3D model library with automatic size check and AI look-check | Built (2A–2B); look-check needs the AI key |
| 3D scene builder with AI first draft and expert review | Built (2B) |
| Media pipeline: narration, presenter, scenes, assembly, captions, quality ladder, trap clips | Built (2C); real voice and HeyGen need keys |
| Video provider test, Bunny Stream vs VdoCipher | Built (2D); waiting for trial accounts and village testers |
| Gate 1 | Waiting: AI, voice and HeyGen keys, expert approval, scorecards |

### Where MVA stands against the leaders
| Leaders | MVA after Sprint 2 |
| --- | --- |
| Hour-long lectures streamed from city CDNs | 8–10 minute scene lessons from audio-only (48 kbps) to 720p, with captions |
| Watch-only animation (BYJU'S) | One scene file for the video and the interactive 3D scene |
| No checkpoint inside a lesson | A checkpoint per scene that steps up on right answers and replays on wrong |
| Provider chosen without rural data | Choice by measurement on village phones and networks |

### Learning lens
- Built: scene lessons with checkpoints, trap clips, the scene engine that the app will run as interactive 3D.
- Open: the interactive side in the app (built in Sprint 4); real lessons need keys and expert approval.

### Learner promises
- **Adaptive toughness:** checkpoints step up after right answers.
- **Cheering:** the presenter's encouragement segment in every lesson.
- **Tips:** trap clips feed night tips (Sprint 7).
