# Video provider comparison — Bunny Stream vs VdoCipher

**Goal:** choose the pilot video provider by end of Sprint 2.

## Test content
Three real lessons (10 min animated 3D, 3 min recap, 1 min solution) uploaded to both providers.

## Criteria and method
| Criterion | Method | Pass mark |
| --- | --- | --- |
| Start time | 20 plays each on Jio, Airtel, BSNL, Vi in 2 pilot villages (4G and 3G), ₹7–10k Android phones | < 2 s on 4G, < 3 s on 3G at 240p |
| Rebuffering | Same sessions, full lesson playback | < 1% of watch time |
| Low-bitrate quality | 240p and audio-only readability of labels and equations | Labels readable at 240p |
| Offline downloads in React Native | Encrypted download and offline playback in the Expo app | Works on Android and iOS |
| Protection | Signed URLs, DRM availability, watermark, screen-recording behaviour | Signed URLs + watermark at minimum |
| Analytics | Start time, rebuffering, quality by region available by API | Yes |
| Cost | Projected monthly cost at 1,000 / 10,000 / 50,000 students (10 min/day at 240p) | Lowest total cost meeting all pass marks |
| Integration effort | API for upload, status, playback tokens | Fits the video-service interface |

## Output
A one-page comparison with the recommendation, recorded as an update to ADR 0004.

## How to run it (HQ → Video provider test, Sprint 2D)
1. **Connect** both trial accounts. Bunny: video library ID, library API key, CDN hostname, and the CDN token key if token authentication is on. VdoCipher: API secret. "Save and test" checks the keys straight away.
2. **Copy** the three test lessons to both ("Copy"). Each service builds its own quality ladder from our 720p master; the page shows processing progress. A rebuild makes a copy out of date until it is copied again.
3. **Create a test link** with the three lessons and the providers to compare. "MVA server (baseline)" plays our own HLS ladder from the MVA server for reference.
4. **Share** the link on WhatsApp with testers in the two pilot villages. No login. They enter name, village, network and phone, then play each lesson from each provider in a shuffled order, labelled only "Video 1, 2, 3", so they don't know which provider they are watching. Each video plays for 60 seconds (configurable), then they answer two questions: could they read the labels and formulas, and how smooth was it (1–5).
5. **Read the comparison**: median and slowest-10% start time, share of watch time spent buffering, plays with no buffering, failures, readability, smoothness, picture height (HLS rounds only), by provider and by network. Wait for at least 10 results per provider on each network.
6. **Cost at scale**: monthly rupees at 1,000 / 10,000 / 50,000 students from editable assumptions. The defaults are 600 minutes per student per month (about two lessons a day) at about 450 kbps, with prices checked on 13 Dec 2026. Confirm current prices before deciding.
7. **Record the decision** with the reason; then update ADR 0004 with the numbers.

What the browser test cannot measure, and where it is checked instead:
- **Offline downloads in the Expo app.** VdoCipher has native SDKs with DRM-protected offline download. With Bunny we would download HLS or MP4 ourselves into app storage. Checked in Sprint 4.
- **Protection and analytics.** Taken from each provider's dashboard and API during the trial.
