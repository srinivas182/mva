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

## Progress — Sprint 7B (14 Dec 2026)

**Ask Mayura.** One place to ask anything, one tap away on every tab (the "Ask Mayura" button above the tab bar).

**Three ways to ask:**
- **Typing.**
- **Speaking:** the phone's own speech recognition, Indian English. It is free and needs no AI key. The words appear in the box, so the student can fix them before asking, and nothing is sent until they tap Ask.
- **A photo of the question:** from the camera or the gallery. The photo is shrunk to about 1600 px JPEG, so it uploads quickly on slow data.

**Who answers:**
- The AI picks the subject from the student's own subjects (NEET: Physics, Chemistry, Biology; JEE: Physics, Chemistry, Mathematics; both: all four). The matching AI teacher answers: Kanad, Nagarjuna, Sushruta or Bhaskara.
- Every answer is labelled "AI teacher". For a photo, it also shows what the AI read from it.
- Follow-ups work: the last two questions from the past 30 minutes go with the next one.

**The same rules as Ask Kanad:**
- **Expert checking:** answers the AI is unsure of, and any the student marks "Didn't help", go to the subject expert queue. The expert's answer appears under the question.
- **Distress:** a student in distress gets care (Tele-MANAS 14416), from Gargi rather than a subject teacher. The message stays private, and any photo with it is deleted at once.
- **Daily limit:** shared with Ask Kanad (30 a day, set by HQ).

**Privacy of photos:** only the student can open their own photo, and the subject expert only while checking that question.

**Expert queue:** shows "Asked in Ask Mayura", the photo, and what the AI read from it.

**AI service:** `POST /v1/ai/mayura`.
- Takes the student's subjects and teachers, the question, an optional photo, and the last two exchanges.
- Returns the subject, the text read from the photo, the answer, confidence and kind.
- The distress check never relies on the model alone.

**API:**
- `POST ask`: question and/or photo, plus `via` (text or voice);
- `GET ask/teachers`;
- `GET doubts?source=mayura`;
- `GET doubts/{id}/photo`;
- expert: `review/doubts/{id}/photo`.

**App:**
- the `ask` screen: teacher line-up, the box, Speak / Photo / Gallery, the conversation with "This helped" and "Didn't help";
- the floating button on all tabs, with room left under each tab's content;
- `expo-image-picker`, `expo-image-manipulator` and `expo-speech-recognition` with their permission texts.

**Tests:**
- `AskMayuraTest`, 4 tests: routing and follow-ups; a photo that is read, kept private and shown to the expert; distress with the photo deleted; refusals and the daily limit;
- `test_mayura.py`, 4 tests.

Backend: 176 passed. AI service: 57 passed.

**Checked on the web build:** the button on Today, a typed question going to Sushruta (Biology), and a gallery photo of a physics question going to Kanad, with the photo shown back.

**After deployment:** check speaking and the camera on a real Android phone.

## Progress — Sprint 7C (14 Dec 2026)

**Packages.** Nine starting packages: NEET, JEE (Main + Advanced) and NEET + JEE, each sold three ways.

| Exam | Monthly (auto-renews) | 6 months, paid once | 12 months, paid once |
| --- | --- | --- | --- |
| NEET | ₹500 | ₹2,700 | ₹4,800 |
| JEE | ₹500 | ₹2,700 | ₹4,800 |
| NEET + JEE | ₹800 | ₹4,300 | ₹7,700 |

- Every price includes GST and is marked **placeholder** until the price review.
- Students see only the packages for the exam they chose.

**Free trial.** 7 days from onboarding (HQ can change it), with no payment details.

**When access locks.**
- After the trial, lessons, practice, tests and Ask need a plan or a code.
- This happens only once HQ has connected Razorpay *and* saved the GSTIN. Until then everything stays open (demo), so nobody is locked out before they can pay.
- The plan, tips, reports and billing never lock.
- The app takes the student to Plans with a kind message: "your plan, notes and progress are all saved". No pressure messages.

**Paying.**
- The app opens a 30-minute signed checkout page on MVA's own site, which loads Razorpay:
  - **in the app**, it opens in the phone's browser and closes itself;
  - **on the web**, it returns to /plans.
- Card and UPI details never touch MVA or the app.
- It goes back only to the app (`mayura://`) or the allowed web address (`STUDENT_WEB_ORIGINS`), never anywhere else.

**How a payment is trusted.**
- A payment counts only with a valid Razorpay signature: HMAC of the order, or of the subscription, with the key secret.
- The webhook confirms again (HMAC with the webhook secret), and every event is safe to receive twice.

**Monthly plans.**
- UPI AutoPay, card or e-mandate through Razorpay subscriptions. Each charge (`subscription.charged`) adds a month and a GST invoice.
- A failed renewal keeps 3 days of grace while Razorpay retries.
- "Stop auto-renew" keeps the days already paid for.
- A second tap within the hour reuses the waiting checkout.

**Paid time.** Time is added *after* the student's current access (trial, plan or code), so no paid or free day is lost.

**GST invoices.**
- **Issuer:** MCSpoorthi IT Solutions Private Limited, trading as Mayura Consultancy Services. The GSTIN, address and state are set in HQ, and the GSTIN is checked against the state code.
- **Tax:** SAC 999293 at 18%. CGST 9% + SGST 9% when the student is in Karnataka, otherwise IGST 18%. The place of supply is the state the student picks at checkout.
- **Numbering:** `MVA/2026-27/000001` per financial year, with no gaps. An issued invoice never changes.
- **Refunds:** a refund gets a credit note (`MVA-CN/…`).
- **Downloads:** PDFs through 10-minute signed links.

**Codes for schools, partners and scholarships.**
- HQ makes a batch (package, days, students per code, use-by date) and downloads a CSV.
- Codes look like `MVA-XXXX-XXXX`, without 0/O or 1/I/L.
- A student can use each code once, and the days are added after their current access.
- Limited to 6 tries a minute.

**HQ → Payments and packages.**
- Readiness: Razorpay (test or live), GSTIN, and whether access locks; the webhook URL; this month's takings and counts.
- The **package editor** with a **live margin per student per month**: price, GST, gateway fee (2% + GST, plus 0.9% + GST for auto-renew), refunds, running cost from Unit economics, and what is left against the target margin.
- Seller, GST and trial settings; code batches; payments with invoice links and **Refund**, which refunds through Razorpay, issues a credit note and removes the time bought.

**HQ → Integrations.** "Payments (Razorpay)": key ID, key secret and webhook secret, stored encrypted and never shown again. "Test" reads one payment to prove the keys work.

**App:**
- the Plans screen: status, packages, state picker, pay, code, invoices, stop auto-renew;
- on Me, "Plan and invoices" with the status line;
- `expo-web-browser`.

**Tests:** `BillingTest`, 8 tests:
- trial, locking, demo-open and the HQ switch;
- a one-time payment with forged and real signatures, the invoice split and the PDF;
- monthly AutoPay with a duplicate webhook, IGST, renewal and cancel;
- grace after a failed renewal;
- a forged webhook;
- codes;
- the HQ editor, GSTIN check, codes, refund and credit note;
- the financial year and the GST split.

Backend: 184 passed.

**Checked:**
- on the web build: Me shows "7 free days left"; Plans with the three NEET options; a code taking access to 19 January 2027;
- the HQ page with the package editor and live margins;
- the invoice PDF rendered and read.

**To do after deployment:**
1. Add the Razorpay keys in HQ → Integrations; test mode first.
2. In Razorpay, add the webhook URL shown on the HQ page, with its secret.
3. Save the GSTIN and registered address.
4. Set `STUDENT_WEB_ORIGINS` to the web app's address.
5. Make a ₹1 test-mode purchase and a refund end to end.
6. Review the placeholder prices.
