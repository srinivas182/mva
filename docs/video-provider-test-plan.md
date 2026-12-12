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
