# ADR 0004 — Storage and video providers

**Status:** Accepted for pilot; final video provider after Sprint 0 comparison

| Content | Provider |
| --- | --- |
| Lesson, recap, solution videos | Bunny Stream (pilot); VdoCipher if full DRM is needed from day one |
| 3D models, syllabus PDFs, past papers, notes, offline packs, contributor uploads | Cloudflare R2 (no data-transfer fees) |
| Student personal uploads, backups | AWS S3 Mumbai or Indian-region equivalent |

**Why:** Bandwidth, not storage, is the main cost; personal data stays in India.

**Consequence:** Storage is accessed only through S3-compatible adapters and a video-service interface, so HQ can switch providers without code changes.
