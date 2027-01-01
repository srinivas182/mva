# Sprint 27 — Indian voices first: Sarvam as the narration voice, HeyGen removed

Status: **in progress**. Asked for by Srini on 1 Jan 2027: "I cancelled HeyGen, we can remove it if it's an unnecessary integration; let's add Sarvam as first choice." That message is the approval.

## Start-of-sprint review

### Requirement
Lesson videos are narrated in native Indian voices for English and Kannada, at the lowest cost that still sounds natural. There are no avatars (decided 25 Dec 2026), so the HeyGen presenter code and its stored key go.

### What the leaders do (checked 1 Jan 2027)
- Allen, Aakash, Physics Wallah and Unacademy film human teachers, mostly in Hindi and English. Regional-language lessons are few and are dubbed or re-shot at high cost.
- Avatar platforms (HeyGen and others) charge roughly $1–7 a minute, and their Kannada voices are general-purpose, not tuned for Indian classrooms.

### Their gaps
- Almost no Kannada-first teaching. Where it exists, it's a separate production.
- Avatar video costs grow with every minute and every language.

### Our recommendations
- **Sarvam (Bulbul) is the first choice** for narration in both Indian English and Kannada.
  - Indian company, built for Indian languages, data processed in India.
  - ₹30 (Bulbul v3) or ₹20 (Bulbul v4 Flash) per 10,000 characters.
  - HQ picks the model and a voice for each language, and each AI teacher can have its own voice.
- **Azure and Google stay as alternatives**, so a blind listening test can pick the best voice per language.
- **HeyGen is removed:**
  - the presenter setup, the teacher avatar fields, the media endpoints and the cost lines
  - the stored HeyGen key is deleted
  - opening and closing cards show the AI teacher's name badge, as agreed
- **Voice cost is known from day one:** Sarvam's published price fills the rate automatically, so HQ → Economics shows production cost without typing invoices.

### Learning lens
- Kannada narration that sounds like a Karnataka teacher, not a translated robot, lowers the barrier for rural students. English narration keeps an Indian accent they already follow.
- Each subject's AI teacher keeps a consistent voice across all its lessons, which helps students recognise Kanad, Nagarjuna, Sushruta and Bhaskara.

### Learner promises
- Adaptive toughness, cheering, and morning and night tips are unchanged. Tips and cheers read aloud (Gargi) use the same voice settings.

### Proposed sub-sprints
- **27A** Sarvam voice first; HeyGen removed
- **27B** End review, with a walkthrough of HQ → Media

## End-of-sprint review (1 Jan 2027)

### Requirements status
| Requirement and agreed addition | Status |
| --- | --- |
| 1. Sarvam as the first-choice voice for English and Kannada | Built: 27A (#146). Bulbul v3 (default) or v4 Flash, a voice for each language, both playable in HQ → Voice |
| 2. Azure and Google kept as alternatives | Built: 27A. Still available for the blind listening test |
| 3. HeyGen removed | Built: 27A. Presenter settings, routes, worker endpoints, teacher avatar fields and cost lines are gone; a migration deletes the stored key |
| 4. A voice per AI teacher, per language | Built: 27A, with suggestions while typing added in 27B |
| 5. Voice cost known from day one | Built: 27A/27B. Sarvam's list price is used until HQ enters an invoice rate; with nothing connected, HQ → Voice shows the Sarvam v3 price |
| Whole-syllabus minutes and cost | Estimated: about 106 NCERT chapters, about 550 topics, about 17,000–19,000 narration minutes per language. Sarvam v3 about ₹46k per language (v4 Flash about ₹31k) |
| After deployment | Add the Sarvam key in HQ → Voice (₹1,000 free credits to try), run the blind listening test with a Kannada teacher, then switch Kannada videos on |

### Where MVA stands against the leaders
- **Leaders** film human teachers, mostly in Hindi and English. Kannada lessons are rare and cost a second production.
- **MVA** narrates every lesson in native Indian English and Kannada from one script, for roughly ₹1 lakh for the whole syllabus in both languages. An avatar service would have cost about ₹61 lakh per language.

### Learning lens
- A Karnataka-sounding Kannada voice and an Indian English accent make lessons easier for rural students to follow. Each AI teacher keeps one recognisable voice across all its lessons.
- Nothing a student sees changes in this sprint apart from the voice. Captions, scenes, solve-with-me and recaps are untouched.

### Learner promises
- Adaptive toughness, cheering, and morning and night tips are unchanged. Gargi's spoken tips use the same voice settings.

### Gap scorecard
0–10: how well a rural student is served.

| Gap | Leaders | MVA now | What MVA added |
| --- | --- | --- | --- |
| Kannada-first lessons | 2 | 9 | Sarvam Kannada narration from the same script, per-teacher voice |
| Natural Indian English voice | 7 | 9 | Sarvam Indian voices; Azure/Google for a blind test |
| Cost per extra minute and language | 3 | 9 | About ₹2.55 a minute (v3), no avatar fees |
| Cost visible before spending | 3 | 9 | List price used automatically; HQ → Voice shows the rate per minute |
| **Average** | **3.8** | **9.0** | |

### Learner walkthrough
Walked on 1 Jan 2027: the staff portal (1280 × 900) as an HQ admin in Chrome. This sprint changes only HQ screens, so there are no student steps. Screenshots are in `docs/sprints/walkthroughs/sprint-27/`.

| Step | Learner | Before | What was wrong | Fix | After |
| --- | --- | --- | --- | --- | --- |
| HQ → Voice: Sarvam card | HQ admin | 7 | Voices showed as raw ids ("shubh"); the speed label was cut off | Names with voice type ("Shubh (male)"); speed gets a full row | 9 |
| HQ → Voice: Kannada cost | HQ admin | 7 | With nothing connected, it showed Azure's ₹1.17 a minute, not the recommended Sarvam price | Shows the Sarvam v3 price (₹2.55) until a voice is connected | 9 |
| HQ → AI teachers | HQ admin | 8 | Free-text voice fields invite typos | Suggestions while typing (Sarvam first, then Azure and Google) | 9 |
| Gate 1: cost rates | HQ admin | 8 | Said "presenter minutes" | Removed | 9 |
| HQ → Unit economics | HQ admin | 8 | "presenter" in measured usage; voice rate hint didn't say what blank means | Removed; "Blank: Sarvam list price" | 9 |
| **Average** | | **7.6** | | | **9.0** |

### Tracker
`docs/sprints/leader-tracker.md`: Sprint 27 rows marked Built, and the running totals row.

## Sources
- Sarvam API pricing (docs.sarvam.ai, pricing page) and the text-to-speech REST API guide, checked 1 Jan 2027.
- HeyGen API pricing (help.heygen.com), checked 1 Jan 2027.

## Progress

### 27A — Sarvam first, HeyGen removed (done)
- ai-media: Sarvam Bulbul TTS (model, speaker, pace; Kannada and English); avatar code and endpoints removed.
- Backend: HQ → Voice with Sarvam first (model, English and Kannada voice, play both); teacher voices per language; Sarvam list-price costs; presenter costs removed from Gate 1 and Economics; migration deletes the HeyGen key and fields.
- Tests: 488 backend, 87 ai-media; Semgrep 0 findings.

### 27B — End review and walkthrough (done)
- Walked HQ → Voice, AI teachers, Gate 1 and Unit economics; fixed every step below 9 (voice names, speed label, Kannada cost default, teacher voice suggestions, leftover "presenter" wording).
- `final-status.md` updated with the Sarvam price and the whole-syllabus minutes.
