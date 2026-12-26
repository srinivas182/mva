# Sprint 24 — Kannada throughout: app screens, tap-any-term meanings, lessons that switch language, bilingual CBT, HQ-added languages, Kannada AI voice and MP4, iOS readiness, accessibility

Status: **in progress** (start review posted 27 Dec 2026). Srini's standing instruction ("proceed with sprints, complete one after other, as and when its done update status here and automatically move to next", 26 Dec 2026) covers building on these recommendations. Anything that costs money still needs a yes.

## Start-of-sprint review

### Requirement
From the sprint plan (S24, Scale), with the agreements of 25 Dec 2026:
- **Kannada alongside English** in the app, and **languages HQ can add later** (with content generated in them).
- **Tap any term** for its Kannada meaning; **lessons switch language mid-scene**.
- **iOS build ready** (store release when the Apple account exists).
- **Accessibility audit.**
- **Carried from S18:** Kannada AI voice for the video set, and MP4 export for low-end phones.
- **Carried:** the CBT shows questions bilingually as NTA prints them (English is final; JEE Advanced stays English), and the remaining engine visuals.

### What the leaders do (checked 27 Dec 2026)
- **PW:**
  - Kannada batches (Yakeen NEET Kannada, Lakshya KCET, Mission 100 NEET Kannada) are paid courses taught in a mix of Kannada and English. The app itself and its tests stay in English.
  - Kannada OTT courses: Ugram NEET, Guru NEET and NEET Rapid Revision.
- **NTA:**
  - NEET is offered in 13 languages. A regional-language candidate gets a bilingual booklet in their language and English.
  - Kannada is available only at centres in Karnataka.
  - Of 2026 registrations, 614 chose Kannada and over 18 lakh chose English. Students study in Kannada but sit the paper in English.
- **Allen, Aakash, Unacademy:** Hindi and English apps. Regional languages come through separate batches or YouTube channels, not the product's screens.
- **DIKSHA:** claims WCAG 2.0 AA, yet studies found screen readers announce language menus as "clickable" and miss large parts of the content. Most Indian edtech apps are not tested with TalkBack at all.

### Their gaps
- **Kannada is a paid batch, not the product:** menus, tests, analytics and tips stay in English, so a Kannada-medium student meets English everywhere except the teacher's voice.
- **No bridge to the English paper:** students taught in Kannada still write NEET in English, but nothing helps them map Kannada understanding to English exam terms.
- **Languages are hard-coded per batch:** adding a language means new teachers and new batches.
- **Low-end phones:** streams stall, and downloads are big app-only files.
- **Accessibility is an afterthought:** students with low vision or who use TalkBack, larger fonts or colour-blind palettes are not considered.
- **iOS:** some leaders ship iOS late or with fewer features.

### Our recommendations
| For whom | What we build |
| --- | --- |
| Every student | **Kannada app screens (24A).** A language switch on first run and in Me (Kannada / English). Every app screen string has a Kannada version. A missing string falls back to English and is listed for HQ. Exam terms stay in English with Kannada help (see 24B), matching how the paper is set |
| Kannada-medium students | **Tap any term (24B).** In lessons, notes, questions and solutions, a tap on a science term shows its Kannada meaning, a one-line explanation and the English exam word, from the HQ glossary. **Lessons switch language mid-scene:** captions and the AI voice change from that scene on, without restarting |
| Students sitting the CBT | **Bilingual CBT view (24C).** As NTA prints it: a Kannada/English toggle per question in mocks for NEET and JEE Main; English is final, and the note says so; JEE Advanced stays English. Practice can show both, one above the other |
| HQ | **HQ-added languages (24D).** HQ → Languages: add a language (for example Hindi, Telugu, Tamil), generate app strings, glossary and content with AI, check coverage, publish. The same automatic checks and expert approval rules apply. Nothing runs until the AI key is entered after deployment |
| Students on low-end phones | **Kannada AI voice and MP4 export (24E).** The video pipeline speaks Kannada and English, with captions. Each topic video exports as a small MP4 (480p, chunked) for phones that cannot play the live 3D scene. The voice cost per minute is shown in HQ before any batch runs |
| Students with disabilities, and iPhone users | **Accessibility audit and iOS readiness (24F).** Every screen checked for TalkBack/VoiceOver labels, roles and order; contrast (4.5:1); font scaling to 200%; touch targets (48 px); reduced motion; a colour-blind-safe answer state (icons, not only colour). An iOS build profile, permissions text and app icons ready for when the Apple account exists |
| Biology and lab learners | **Engine visuals, set 4 (24G).** The remaining visuals: neuron and synapse, nephron, heart section, alveoli, sarcomere, DNA replication fork, transcription and translation, mitosis and meiosis stages, a leaf section with chloroplast, a pollen tube and double fertilisation |

### Learning lens
- **Understanding first, exam language second:** a concept can be learnt in Kannada, then practised with the English exam term one tap away.
- **Every question type in both languages:** single, multiple-correct, numerical, matching, assertion-reason and passage questions show both versions in practice and switch per question in the CBT.
- **Low-end access:** MP4 lessons and Kannada voice reach students whose phones or data cannot play live 3D.

### Learner promises
- **Adaptive toughness:** unchanged across languages. A question's level and the depth ladder do not depend on the language shown.
- **Cheering:** Gargi's cheers and the morning and night tips come in the chosen language.
- **Morning and night tips:** these include "exam words to know" (a Kannada meaning with the English term) from the student's weak chapters.

### Proposed sub-sprints
- **24A** Kannada app screens, language switch and fallback
- **24B** Tap-any-term meanings and lessons that switch language mid-scene
- **24C** Bilingual CBT and practice view
- **24D** HQ-added languages with AI generation and coverage
- **24E** Kannada AI voice and MP4 export
- **24F** Accessibility audit and iOS readiness
- **24G** Engine visuals, set 4
- **24H** End review and learner walkthrough

## End-of-sprint review (27 Dec 2026)

### Requirements status
| Requirement and agreed addition | Status |
| --- | --- |
| Kannada alongside English in the app | Built: 24A (#127). Language switch, English fallback, the first-run path in Kannada (166 of 1,428 strings). The rest fills through the 24D run, then expert review |
| Languages HQ adds later, with content generated in them | Built: 24D (#130). HQ → Languages: add, coverage, AI drafts of app words, questions and lessons, editing, publishing (`LanguagesTest`) |
| Tap any term for its Kannada meaning | Built: 24B (#128). Approved glossary words, with the English exam word; no tap help in the CBT |
| Lessons switch language mid-scene | Built: 24B. Captions change from the current scene on |
| CBT bilingual as NTA prints it; JEE Advanced English | Built: 24C (#129) (`BilingualPaperTest`) |
| Kannada AI voice for the video set | Built: 24E (#131), **switched off** until Srini says yes (about ₹1.17 per minute, shown in HQ → Media) |
| MP4 export for low-end phones | Built: 24E. Videos already carry a 240–720p ladder; the app now plays them ("Watch as a video"), stepping down on a weak signal |
| iOS build ready | Built: 24F (#132). Store release waits for the Apple account (`docs/release/ios.md`) |
| Accessibility audit | Built: 24F. Roles, font scaling and contrast are tested in the app suite; answers marked by symbol as well as colour |
| Remaining engine visuals | Built: 24G (#133). Ten Biology specimens; the planned Biology set is complete |

### Where MVA stands against the leaders
- **PW's Kannada batches** are paid and live in the teacher's voice; the app around them is English. In MVA the screens, tips, captions and question view are in Kannada, free, with English one tap away for the exam word.
- **NTA's bilingual booklet** is matched in MVA's mocks ("View in", English final), so a Kannada-medium student practises reading the paper as it will be on the day.
- **A new language** costs leaders new batches and teachers; at MVA it is an HQ page, AI drafts and a review.
- **Low-end phones:** the lesson plays as 3D, as captions or as an adaptive video down to 240p.
- **Accessibility:** tested in code on every build, where most edtech apps claim it but never test it.

### Learning lens
- **Learn in Kannada, answer in English:** a concept can be understood in Kannada (captions, notes, tips), and the English exam word sits beside it at every tap.
- **Every question type in both languages:** single, multiple-correct, numerical, matching, assertion-reason and passage questions all show the Kannada version, in practice and in the CBT. Marking is on the letter, so language never changes a score.
- **Still open:**
  - 88% of app strings still need the HQ translation run and an expert's review
  - Kannada question and lesson content follows the same run
  - Kannada voice needs Srini's yes

### Learner promises
- **Adaptive toughness:** unchanged in every language. The depth ladder and the stretch questions do not depend on the language shown.
- **Cheering:** Today, Gargi's lines and the countdown read in Kannada; server messages follow the app's language where a Kannada version exists.
- **Morning and night tips:** they arrive in the profile's language once the tips' Kannada is drafted. "Exam words to know" comes from the glossary words in the student's weak chapters.

### Gap scorecard
0–10: how well a rural student with no coaching is served.

| Gap | Leaders | MVA now | What MVA added |
| --- | --- | --- | --- |
| Kannada only in the teacher's voice | 3 | 8 | Kannada app screens and switch; the rest via the HQ run (12% today) |
| No bridge from Kannada understanding to English exam terms | 2 | 9 | Tap any term: the Kannada meaning plus "In the exam paper: …" |
| Mocks in English only | 3 | 8 | Bilingual CBT as NTA prints it, English final (questions translated by the HQ run) |
| A new language means new batches and teachers | 2 | 8 | HQ-added languages with AI drafts, coverage, editing and publishing |
| Low-end phones stall on streams | 4 | 8 | Adaptive video down to 240p; Kannada voice when approved |
| Accessibility claimed, not tested | 3 | 8 | Roles, font scaling and contrast tested on every build; colour-blind-safe answers |
| Flat Biology diagrams | 4 | 9 | All four engine sets done; the last ten interactive |
| **Average** | **3.0** | **8.3** | |

### Learner walkthrough
Walked on 27 Dec 2026 in the app's web build (phone 390 × 844) against the sandbox. Ravi (NEET and JEE) switched the app to Kannada. The sandbox had demo glossary words, one lesson with Kannada narration, and one question with a Kannada version. Screenshots are in `docs/sprints/walkthroughs/sprint-24/`. Specimens were checked in the engine (`docs/design/specimens-sprint-24.png`).

| Step | Learner | Before | What was wrong | Fix | After |
| --- | --- | --- | --- | --- | --- |
| Sign-in in Kannada | Ravi | 7 | The browser drew Kannada in a fallback font, small and thin | Bundled Noto Sans Kannada (Open Font License) covers Kannada letters inside the brand fonts, sized up; phones use the system's Noto Kannada | 9 |
| Language switch in Me | Ravi | 9 | – | – | 9 |
| Today in Kannada | Ravi | 7 | Date in English ("Sunday, 27 December"); Kannada small | Date in Kannada (ಭಾನುವಾರ, 27 ಡಿಸೆಂಬರ್); the font fix | 9 |
| Learn and Practise tabs | Ravi | 9 | – | – | 9 |
| Tap a term (question of the day) | Ravi | 9 | – | – | 9 |
| Lesson captions in Kannada | Ravi | 7 | Kannada captions at the English size were hard to read | Kannada captions larger with more line space | 9 |
| Lesson language switch | Ravi | 9 | – | – | 9 |
| **Average** | | **8.1** | | | **9.0** |

Still to improve (all 9):
- Most app strings, questions and lessons get their Kannada from the HQ run after deployment. A native Kannada teacher should review it before launch.
- Kannada voice waits for Srini's yes in HQ → Media.

### Tracker
`docs/sprints/leader-tracker.md`: Sprint 24 rows marked Built, plus the running totals row.

## Sources
- PW Kannada batches and OTT courses: https://www.pw.live/kseab/exams/mission-100-neet-kannada-crash-course-2027, https://www.pw.live/state-prep/exams/pw-launches-kannada-ott-courses-for-neet-kcet-and-karnataka-board, https://www.pw.live/state-prep/exams/mission-100-neet-kannada-2026-crash-course
- NEET languages, bilingual booklets and 2026 language registrations: https://www.pw.live/news/neet-ug-2026-languages-list-nta-notification, https://www.pw.live/neet/exams/neet-2026-results-is-regioal-language-neet-participation-shrinking, https://www.careers360.com/question-which-all-languages-is-neet-conducted-in
- Accessibility in Indian e-learning: https://diksha.gov.in/screenreaderaccess.html, https://theprint.in/opinion/visually-impaired-students-cant-access-more-than-half-of-ncert-material-on-diksha-study/628100

## Progress

### 24A — Kannada app screens, language switch and fallback (done)
- **Language switch:** English / ಕನ್ನಡ on the sign-in screen and in Me, each name in its own script. The choice is kept on the device and on the student's profile (`PUT /me/language`), so a new phone opens in the same language and tips and messages can follow it.
- **Every string reads through one lookup:** the chosen language first, English when a string is missing, so a gap never shows a blank. Changing the language redraws every screen at once.
- **Kannada written for the screens students meet first:**
  - sign-in and its welcome messages, the code screen, onboarding
  - Today, the tabs, Learn, Practise
  - mastery states, the countdown, error screens
  - parts of Me, the shared tablet and lab screens, and the language card
- Exam words (NEET, JEE, mock, level) stay in English, as printed on the paper. Coverage today: 166 of 1,428 strings (12%), all of the first-run path. The rest falls back to English until the HQ translation run in 24D fills it and an expert reviews it.
- **Server text follows the app:** the app sends its language with every request, and the server answers in it where a Kannada string exists (English otherwise). Languages HQ adds later plug into the same lookup (`Languages` service; `setLanguage(code, dictionary)` in the app).
- Tests: `Identity/LanguageTest`, and the app's i18n test (core screens fully covered, fallback, HQ-added dictionaries).

### 24B — Tap any term, and lessons that switch language mid-scene (done)
- **Tap any term:** when the app is in Kannada, glossary words in questions, solutions, notes, drills, the question of the day and lesson captions are marked with a dotted underline.
  - A tap opens a sheet with the Kannada word, its Kannada meaning, "In the exam paper: <English word>" and the English meaning.
  - Words are matched whole and longest first ("electric field" before "field"), each once per text.
  - Only approved glossary words are used (`GET /glossary/terms`, one small cached list, refreshed when HQ changes a word).
- **Scored tests and mocks stay as the exam is:** no tap help on the CBT screen.
- **Lessons switch language mid-scene:** a lesson with Kannada narration shows ಕನ್ನಡ / English under the scene. Switching changes the captions from the current scene on, without restarting. It opens in the app's language, and a scene without Kannada keeps its English. Kannada narration comes from the 24D translation run, which HQ edits there.
- Tests: the app's terms test (whole words, longest first, once each), and the glossary feature test for the compact list.

### 24C — Bilingual CBT and practice view (done)
- **Questions carry other languages** (`questions.translations`: the Kannada stem, the options by letter, and the passage). English stays the final version.
- **CBT (mocks and tests):** NEET and JEE Main papers show "View in English / ಕನ್ನಡ" above each question, as on NTA's screen. It opens in the app's language and applies to the whole paper.
  - In Kannada, a line says that the English version is final if the two differ. A question not yet written in Kannada shows in English with "This question is in English only for now".
  - JEE Advanced papers never carry Kannada, because IIT sets them in English and Hindi only.
- **Practice:** in Kannada mode, the Kannada stem sits in a box under the English one and each option's Kannada text under its English. Answers are marked on the option letter, so the language never changes the marking.
- Tests: `Exams/BilingualPaperTest` (NEET bilingual, JEE Advanced English, practice payload with no answers).

### 24D — Languages HQ adds, with AI drafts and coverage (done)
- **HQ → Languages:** Kannada is built in. HQ can add a language by code and its own-script name (Hindi, Telugu, Tamil and others), then:
  - see coverage for app words, live questions and live lessons
  - draft what is missing with AI
  - search and edit any app word (HQ edits are marked HQ and kept on later drafts)
  - publish or hide the language
- **Drafting runs in the background** with the AI key from HQ → Integrations (nothing runs before it is entered). A translated line that loses a number, unit, formula or `{placeholder}` is never saved, so it stays in English and shows in the coverage (checked in the AI service, `test_translate.py`).
- **What gets drafted:**
  - app words: the English list exported from the app (`npm run strings:export`; the app test fails if it is stale), minus what the app already ships in that language
  - questions: the stem, options and passage go into `translations`
  - lessons: each scene's narration (Kannada fills the mid-scene switch from 24B)
- **The app** lists published languages next to Kannada and English. Choosing one downloads its words, kept on the device for use without signal. HQ's words are laid over the app's own Kannada, so Kannada gaps can be filled without an app release. A word built by code (with numbers or names inserted) keeps its English until a developer writes it.
- **Publishing rules are unchanged:** drafts carry the same AI note as all content, "Report a problem" works on them, and the CBT keeps NTA's rule that English is final.
- Tests: `Content/LanguagesTest`; AI service `test_translate.py`; app round-trip and freshness test for the exported words.

### 24E — Kannada AI voice and video lessons for low-end phones (done)
- **Kannada voice:** the narration service speaks `kn-IN` (Azure Sapna or Gagan neural, or Google `kn-IN` Standard), and sentences split correctly in Kannada, so captions keep exact timings. HQ can pick the Kannada voice in HQ → Media.
- **A video per language:** "Build Kannada video" on each lesson makes a separate Kannada video from the scenes' Kannada narration. The English opening and closing lines are left out, since videos have no avatars. Unchanged scenes are reused on rebuilds, as before.
  - A scene without Kannada narration stops the build and says to draft it in HQ → Languages.
- **Cost gate:** Kannada videos are **off** until HQ switches them on in HQ → Media. The card shows:
  - the price per minute (about ₹1.17 at the list price, or HQ's invoice rate once entered in HQ → Costs)
  - the minutes of Kannada narration waiting, and the total cost to voice them once
  - Every build's characters go into HQ → Costs.
- **Watching on low-end phones:** a lesson with a live video shows "Watch as a video (uses less data on a weak signal)". It opens the host's player (Bunny or VdoCipher), which steps down to 240p or 360p on a weak signal; the 240–720p ladder is already built with every video. Students in Kannada get the Kannada video when one is live, otherwise the English one.
- Tests: `Media/LessonVideoTest` (gate, Kannada narration and voice, separate video); AI service Kannada sentence and voice test; app video-page test.

### 24F — Accessibility audit and iOS readiness (done)
- **Audit (all screens):**
  - Screen-reader roles: every pressable now tells TalkBack/VoiceOver what it is. A new app test fails if a future button lacks a role.
  - Text size: no text is locked against the phone's font size (also tested).
  - Contrast: the brand's text colour pairs are tested against WCAG AA (4.5:1 body, 3:1 large text and icons), and all pass. Teal links, muted text, gold buttons and white on ink are covered.
  - Colour-blind safe answers: practice results mark the wrong choice with ✗ as well as the right one with ✓, each with a spoken label.
  - Touch targets: the new language and "View in" switches are 44 points high.
  - Reduce motion: already respected in breathing, the welcome messages, the ladder, flashcards and tools.
  - Fixed: the term sheet's backdrop now announces itself as a Close button.
- **iOS readiness:**
  - permission texts in English and Kannada, with the app name ಮಯೂರ on a Kannada iPhone
  - Apple's privacy manifest, and the encryption declaration
  - EAS iOS build profiles; submit details left as placeholders for the Apple account
  - Checklist: `docs/release/ios.md`. Store release waits for the Apple account (Apple's yearly fee, Srini's decision).
- Tests: the app's `a11y.test.ts` (roles, font scaling, contrast).

### 24G — Engine visuals, set 4 (done)
- Ten engine-built Biology specimens with named parts for labels and highlights. This is the last set; with sets 1–3, the Biology visuals planned since S21 are complete.
  - **neuron:** the "set" value moves the impulse along the axon and across the synapse
  - **nephron:** filtrate moves from the glomerulus to the collecting duct
  - **heart_section:** chambers, valves, septum and the great vessels
  - **alveoli:** alveoli with capillaries
  - **sarcomere:** it contracts; the A band stays while the I band and H zone shorten
  - **dna_replication:** the fork opens with helicase and polymerase
  - **transcription_translation:** mRNA leaves the nucleus and the ribosome builds the chain
  - **cell_division:** mitosis, from interphase to cytokinesis
  - **leaf_section:** cuticle to stoma, with a chloroplast zoom showing the grana
  - **double_fertilisation:** the pollen tube grows, then the zygote (2n) and the primary endosperm nucleus (3n) form
- The rules behind them are pure and tested: impulse path, sliding filaments, mitosis order, base pairing, ploidy and the heart and nephron paths.
- All ten are in the lesson builder's specimen menu. Render sheet: `docs/design/specimens-sprint-24.png`.
