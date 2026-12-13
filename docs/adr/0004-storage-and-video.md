# ADR 0004 — Storage and video providers

**Status:** Accepted for pilot; final video provider after Sprint 0 comparison

| Content | Provider |
| --- | --- |
| Lesson, recap, solution videos | Bunny Stream (pilot); VdoCipher if full DRM is needed from day one |
| 3D models, syllabus PDFs, past papers, notes, offline packs, contributor uploads | Cloudflare R2 (no data-transfer fees) |
| Student personal uploads, backups | AWS S3 Mumbai or Indian-region equivalent |

**Why:** Bandwidth, not storage, is the main cost; personal data stays in India.

**Consequence:** Storage is accessed only through S3-compatible adapters and a video-service interface, so HQ can switch providers without code changes.

## How the video provider is chosen (Sprint 2D)
By field test, not brochure (see `docs/video-provider-test-plan.md`). The choice and its reason are saved in HQ (Video provider test → Decision); the numbers are copied here when the test closes.

| | Bunny Stream | VdoCipher |
| --- | --- | --- |
| Playback | Plain HLS from a CDN host, signed with a CDN token; any player (hls.js, native) | Own player (iframe on web, native SDKs) with a one-time OTP per viewer |
| Protection | Signed URLs; DRM as a paid add-on per licence | Widevine/FairPlay DRM and watermark included |
| Offline in the app | We download and store HLS/MP4 ourselves | SDK download with DRM |
| Pricing (13 Dec 2026, check before deciding) | Pay as you go: CDN about $0.03/GB in Asia (Volume network about $0.005/GB), storage $0.01/GB per region | Prepaid yearly bundles (e.g. about $699 for 5,000 GB) + 18% GST |

**Decision:** pending field results.
