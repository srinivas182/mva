# Running costs, years 1 to 3 (Sprint 25D, 27 Dec 2026)

HQ → Economics → "Running costs, years 1 to 3" works these figures out live from the rates and
estimates on that page. Change any rate (from your invoices) or the plan (`economics.plan`) and the
table follows. The figures below are the defaults today. Once 20 or more students are active, the
measured usage replaces the estimates.

## Plan (agreed 25 Dec 2026)
- **Year 1:** free for target colleges and their students. Planning figure: 5,000 active students.
- **Year 2:** a minimal fee. Planning figure: ₹99 a month, 20,000 students, 60% paying.
- **Year 3:** an increase. Planning figure: ₹199 a month, 60,000 students, 60% paying.
- **Content:** no money is spent on content in years 1–2. Production costs here are only the AI generation measured by HQ.

## Cost per student per month (defaults)
| Line | ₹ | How it is worked out |
| --- | --- | --- |
| AI | 22.29 | 270k input and 54k output tokens a month; 20% on the large model (doubts, explanations), 80% on the small one (tips, routine) |
| Video delivery | 5.20 | 2 GB a month at ₹2.6 per GB (CDN) |
| WhatsApp and SMS | 1.78 | 2 sign-in codes, 8 utility messages (parent summary, reminders), 1 SMS |
| Servers | 3.00 (year 1) to 2.00 (year 3) | From the load test sizes (`load-test.md`) |
| **Total** | **≈ ₹32** | |

## The three years
| Year | Students | Fee | Monthly bill | Fees in (net of GST, gateway, refunds) | HQ funds a year |
| --- | --- | --- | --- | --- | --- |
| 1 | 5,000 | Free | ₹1,61,356 | ₹0 | **₹19.4 lakh** |
| 2 | 20,000 | ₹99 | ₹6,30,424 | ₹9,62,884 | Surplus ₹39.9 lakh |
| 3 | 60,000 | ₹199 | ₹18,76,272 | ₹58,06,483 | Surplus ₹4.72 crore |

## What moves the number most
- **AI is two-thirds of the cost.** Moving more work to the small model, caching common answers (the same doubt asked by many students), and the coach-first rule (students try first) all cut it. At 10% large-model share, year 1 falls to about ₹23 per student a month (₹14 lakh a year).
- **Video:** 360p by default on mobile data, and downloads at night on Wi-Fi, keep it near the estimate.
- **Not included:** salaries (set "team per month" on the page), the outside penetration test, the Apple account, and Kannada voice for videos (about ₹1.17 a minute, off until approved).
