# Sprint 7 — Tips, Ask Mayura, payments and GST, package editor, codes, parent WhatsApp bot

Approved by Srini on 13 Dec 2026 ("proceed one after other to complete").

## Start-of-sprint review

### What the leaders offer (checked 13 Dec 2026)
- **PW Pi:** from ₹300 a month: recorded lectures, quizzes, notes, AI doubt-solving by voice or text inside the lecture player; batches promise 24x7 "Ask AI" doubt resolution. Source: pw.live.
- **Allen:** one-to-one guidance and doubt-solving with regular parent updates; parent reports built on tests, including how all students did on each question. Sources: allen.in, App Store listing.
- **Coaching institutes generally:** have moved parent updates onto WhatsApp. Source: richautomate.in.

### Rules and costs that shape this sprint
- **GST:** NEET and JEE coaching is "commercial training and coaching" (SAC 999293), at 18%. Sources: GST Council, taxguru, cleartax.
- **Payments:** UPI AutoPay is the lowest-cost recurring rail, with no repeated approval up to ₹15,000. Razorpay's standard fee is 2% + 18% GST, plus 0.9% per transaction for subscriptions. Source: razorpay.com.
- **WhatsApp:** Meta charges per delivered message; in India about ₹0.115 per utility message and ₹0.86 per marketing message. Replies within the 24-hour window are free. Sources: whautomate, telecrm, aisensy.
- **DPDP Rules 2025:**
  - verifiable parental consent before processing a child's data;
  - no tracking or behavioural monitoring of children, and no targeted advertising at them;
  - the children's provisions apply from 13 May 2027.

  MVA already collects parent consent (Sprint 3). Tips use only the student's own learning: no ads, no trackers. A legal check before launch is planned for Sprint 25. Sources: livelaw, barandbench, bassberry.

### Their gaps
- AI help lives inside a video or a book, not where the student is stuck.
- Parent updates lead with ranks.
- Reminders follow a batch schedule, not the student's own plan and mistakes.

### What makes MVA unique in this sprint
| Part | For | What we build |
| --- | --- | --- |
| 7A | Students | Gargi's morning and night tips at the student's chosen times, never in quiet hours. Morning: today's focus and a trap. Night: what went well, a kind word when the day or week was lighter, what tomorrow starts with. Free app notifications and an in-app feed |
| 7B | Students | Ask Mayura: one place to ask anything by typing, voice or a photo of a question, routed to the right AI teacher, with AI labels, "this didn't help" and expert checking |
| 7C | Students and parents | UPI AutoPay monthly plans, one-time 6- and 12-month plans, a free trial, a GST invoice for every payment, code redemption |
| 7C | HQ | Package editor with live cost per student, GST, gateway fee and margin |
| 7D | Parents | WhatsApp bot v1: a Sunday summary of effort (days studied, weekly test done, chapters strong). PLAN / HELP / STOP replies. No marks unless the student shares them. Nothing about wellbeing |

## Decisions (13 Dec 2026)
1. **Payment provider:** Razorpay (UPI AutoPay, cards, net banking, subscriptions). Keys entered in HQ → Integrations after deployment.
2. **Pricing:** prices shown including GST; a 7-day free trial with no payment details; ₹500 a month stays a placeholder until the price review.
3. **Parents:** see effort and progress, not marks, unless the student chooses to share them.
4. **Tips:** sent as free app notifications. WhatsApp tips are an HQ switch, off by default.
5. **Invoices:** issued by MCSpoorthi IT Solutions Pvt Ltd (trading as Mayura Consultancy Services), with the GSTIN set in HQ.

## Progress — Sprint 7A (14 Dec 2026)

**Tips** (`Services/Learning/Tips.php`). Every tip is built only from the student's own plan, traps and mistakes.
- **Morning:**
  - today's focus (the first planned task);
  - one trap to watch in today's chapters, rotating day by day, with how to avoid it;
  - how many mistakes come back today.
- **Night:**
  - tasks finished and minutes, and right answers in practice today;
  - "everything done", or a kind word when the day was lighter ("Tomorrow already has room for it");
  - at most once a week, a kind word when the week was under half of what was planned;
  - what tomorrow starts with: the weekly test (with a sleep and traps reminder), a mistake coming back (sure-but-wrong first), or the first task.

**Sending** (`mva:send-tips`, every 5 minutes):
- each tip is built at the student's chosen time, up to an hour late if a run was missed, and never sent later than that;
- one tip per slot per day;
- every tip goes into the in-app feed.

**Notifications:**
- sent through Expo push on a "Tips from Gargi" channel, only when the student said yes in onboarding and the time is outside their quiet hours (which can cross midnight);
- a phone that no longer has the app is forgotten automatically;
- the tip records whether a notification went out, and why not (quiet hours, switched off, or no phone token).

**API:** `GET tips` (feed and unread), `GET tips/latest`, `POST tips/{id}/read`, `POST push-token` (Expo tokens only), `POST push-token/forget`.

**App:**
- **Today:** the tip card shows Gargi's latest tip (first two lines) and opens the tips screen. It falls back to the plan's note when there is no tip yet.
- **Tips screen:** morning tips on white, night tips on ink, marked read when opened.
- **Notifications:** asked for only if the student said yes in onboarding. Tapping one opens the tips screen. The web app shows tips but sends no notifications.
- **Package:** `expo-notifications` at the SDK's bundled version, with its plugin in `app.json` (colour peacock teal).

**Tests:** `TipsTest` adds 5 tests covering:
- the morning tip, sending and the feed;
- the kind night tip and the weekly test tomorrow;
- quiet hours and switched-off notifications;
- no late tips;
- the light-week cheer once a week, with the mistake named;
- quiet hours across midnight.

Backend: 172 passed.

**Checked on the web build:** the tip on Today and the tips screen.

**To do after deployment:** an EAS project (its project ID goes in `app.json`) and, optionally, an Expo access token for push security.
