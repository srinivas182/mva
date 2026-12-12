# ADR 0005 — HQ Integrations and feature gating

**Status:** Accepted

**Decision:** HQ connects every external service (storage, video, AI model API, text-to-speech, HeyGen, WhatsApp, Razorpay, SMS, push) from an Integrations page with encrypted keys, a test-connection action and live health. Actions are locked until required integrations are healthy:

| Action | Requires |
| --- | --- |
| Import 3D models | Storage |
| Upload syllabus and past papers | Storage + AI |
| Generate videos | Storage + video service + TTS + AI (+ HeyGen for avatar clips) |

**Why:** Prevents half-configured pipelines and lets HQ switch providers without developers.
