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

## Sources
- Sarvam API pricing (docs.sarvam.ai, pricing page) and the text-to-speech REST API guide, checked 1 Jan 2027.
- HeyGen API pricing (help.heygen.com), checked 1 Jan 2027.

## Progress

### 27A — Sarvam first, HeyGen removed (done)
- ai-media: Sarvam Bulbul TTS (model, speaker, pace; Kannada and English); avatar code and endpoints removed.
- Backend: HQ → Voice with Sarvam first (model, English and Kannada voice, play both); teacher voices per language; Sarvam list-price costs; presenter costs removed from Gate 1 and Economics; migration deletes the HeyGen key and fields.
- Tests: 488 backend, 87 ai-media; Semgrep 0 findings.
