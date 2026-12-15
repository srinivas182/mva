# Sprint 9 — Partners: portal, seats, payouts and KYC, misuse alerts (plus website-only payments)

Status: **approved by Srini on 14 Dec 2026** with all four recommendations (progress sharing off by default and effort only; seat tiers 10/15/20%; monthly payouts on the 5th, ₹500 minimum, second approver above ₹1 lakh, bank transfer + UTR first; autopay off by default).

## Decisions already taken (14 Dec 2026)

1. **Students pay on the website only.** The Android (and later iOS) app is for signing in and learning; it never sells, shows prices or links to a checkout. Google Play allows consumption-only apps: a student can sign in and use what was paid for elsewhere. Outside the app (WhatsApp, SMS, email) we are free to send payment links and offers.
2. **Refund policy confirmed:** full refund within 7 days of the first payment, money back in 5–7 working days.
3. **D-U-N-S number and the Play Console organisation account:** Srini is arranging them.

## Start-of-sprint review

### What the leaders do
- **PW:** an affiliate programme through ad networks at about 5% a sale, with brand bidding and paid ads banned; a School Integrated Program that puts PW classes into schools; PW Vidyapeeth franchise centres.
- **Unacademy:** affiliates paid per registration (about ₹20–₹350) through networks such as EarnKaro and INRDeals; educators onboard with PAN and a government ID.
- **Allen and Aakash:** offline franchises and school tie-ups; online referral through networks.

### Their gaps
- **Paid per sign-up, through middlemen:** affiliates are rewarded for registrations, not for students who stay, so codes end up on coupon sites and Telegram groups.
- **Schools get a contract, not a view:** a school that pays for its students cannot see whether seats are used, and when it can, it sees marks and ranks, which brings pressure back.
- **Opaque payouts:** network dashboards, no TDS statement, no reason when earnings are held.

### What MVA does instead
- A direct **partner portal** for schools, coaching centres, teachers and NGOs (adults only), paid a share of net revenue **after the refund window**, so partners are rewarded for students who stay.
- **Seats** a school or NGO buys for its students, assigned by phone number, with a clear view of who has started, and nothing about marks, ranks or wellbeing unless the student (and a parent, for under-18s) chooses to share effort.
- **KYC once, payouts monthly,** with a statement showing TDS, and a plain reason whenever anything is held.
- **Misuse alerts** that pause money, not students: a student never loses access because of a partner's misuse.

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Seat students get exactly the same learning: starting check, plan, the practice ladder over every question type, tests and tips. A partner changes who pays, never how the student learns.
- Nothing a partner sees (marks, ranks, wellbeing) can bring pressure back into learning.

### Learner promises in this sprint
- Seat students get exactly the same experience: the starting check, the plan, practice that gets tougher as answers come right, cheers when a day or week goes down, morning and night tips.
- Partners cannot message students, see ranks or see wellbeing; no pressure reaches the student through a partner.

## The plan, in five parts

### 9A — Website-only payments, and paying less in fees
**App (all phone builds):**
- No prices, Pay button or checkout link anywhere; the `IN_APP_PAYMENTS` switch is removed.
- Plan card: what the student has, days left, "Have a code?" (access, invite and seat codes) and invoices.
- When free days or a plan end: "Your plan has ended. We have sent the details to you and your parent on WhatsApp." The same free features as today stay open (Access rules from Sprint 7).

**Outside the app (allowed by Play):**
- WhatsApp or SMS to the student and the parent 3 days before the end and on the day, with a **signed pay link** for that student (valid 7 days, no sign-in needed), so a parent can pay from their own phone.
- The parent bot answers "PAY" with the same link.
- The website keeps checkout for a signed-in student.

**Fees:**
- Google Play takes nothing, because nothing is sold in the app.
- **One-time plans first** (1, 3, 6 or 12 months). Monthly autopay through Razorpay Subscriptions costs an extra subscription fee on every charge; it stays available but off by default (HQ switch). A one-month pass with a WhatsApp reminder gives the same flexibility without the extra fee.
- **UPI shown first** at checkout. Razorpay's standard fee is 2% plus GST on UPI and cards alike, so the saving comes from timing and volume:
  - **activate the Razorpay account close to launch:** new merchants activated on or after 1 July 2026 pay no platform fee for 90 days or the first ₹5 lakh, whichever comes first;
  - **ask Razorpay for custom pricing** once collections pass ₹5 lakh a month.
- **Partner bulk orders by bank transfer** against a proforma invoice (no gateway fee on large school orders), with Razorpay as the fallback.

### 9B — Partner portal
- **Applying:** a "Partner with us" page (page builder) with an application form. HQ approves; the partner owner gets a one-time set-password link and **two-step sign-in is required** (partners handle money). The owner can add staff (for example a counsellor) who see students but not money.
- **Codes:** each partner keeps the code from 8A plus a link and a **printable QR poster** in the Mayura brand for notice boards. A student enters the code in the app ("Have a code?") or arrives through the link; attribution lasts 30 days and follows the 8A guards.
- **Home:** students who joined with the code (started, active this week, paid), seats, earnings (waiting, available, paid, TDS) and the next payout date.
- **Progress sharing:** off by default. A student can switch on "Share my effort with my school or teacher" (study days and chapters finished, never marks, ranks or wellbeing); under-18s need the parent's consent, asked through the existing consent flow.
- **Partner terms:** accepted in the portal, versioned, with date and IP kept.

### 9C — Seats
- **Buying:** in the portal, a number of seats for a package (for example 50 seats of 12 months). HQ sets **partner discount tiers** (proposed: 10% from 25 seats, 15% from 100, 20% from 500). The price is refused if it goes below the margin floor, as for commission. Pay by bank transfer (proforma, then HQ marks paid with the UTR) or Razorpay. A **B2B GST invoice** carries the partner's GSTIN when they have one.
- **Giving seats:** by phone number (the student gets a WhatsApp or SMS with a seat code and how to install the app), or by printing single-use seat codes for a class.
- **Using a seat:** the student redeems it in the app; the plan starts that day. A seat not used within 30 days can be taken back and given to someone else; a used seat cannot be moved (one student, one seat, bound to the student's phone as today).
- **Expiry:** unused seats expire 12 months after purchase (HQ setting). No commission is paid on a partner's own seat purchases; the discount is their benefit.

### 9D — KYC, payouts and TDS
- **KYC in the portal:**
  - PAN (required) and GSTIN if registered;
  - payout to a bank account or UPI ID, **checked with RazorpayX account validation** (a ₹1 penny drop or a reverse penny drop, with the account holder's name matched to the PAN name);
  - if RazorpayX is not set up, a cancelled cheque or bank letter uploaded and checked by HQ;
  - no Aadhaar stored; all KYC data encrypted, visible only to HQ finance.
- **Payout run, monthly (5th, HQ setting):**
  - available balance of at least ₹500, KYC verified, no open misuse hold;
  - HQ reviews the batch; batches above ₹1 lakh need a second approver;
  - paid through RazorpayX Payouts when its keys are in HQ → Integrations, otherwise by bank transfer with the UTR typed in;
  - the partner gets a statement for each payout.
- **TDS:**
  - deducted on commission under section 393 of the Income-tax Act 2025 (formerly 194H): 2% once a partner's total for the financial year passes ₹20,000, and 20% if no PAN;
  - a quarterly export for the accountant's TDS return, and the partner's yearly statement;
  - GST-registered partners raise a GST invoice for their commission; we record it before paying.
- The rates and threshold stay HQ settings, to confirm with the accountant.

### 9E — Misuse alerts, then the end review
- **Checked daily:**
  - a partner or their staff using their own code (same phone, device or payout account as a paying student or parent);
  - one payout account on two partners;
  - many sign-ups from one device or install ID;
  - a high refund rate among a partner's students;
  - seats given to numbers that never sign in;
  - sudden spikes in code use;
  - students who stop right after the refund window.
- **HQ → Alerts:** each alert has its evidence and an action: hold earnings, pause a code, take back unused seats, or dismiss with a note. Everything is in the audit log.
- **Automatic holds only for the clear cases** (self-referral, a shared payout account). The partner sees "Some earnings are on hold while we check them; we will contact you within 7 days", never an accusation.
- **Students are never cut off** because of a partner's misuse.
- Then the end-of-sprint review with the status of every requirement.

## Questions for Srini
1. **Progress sharing with partners:** off by default and switched on by the student (and parent for under-18s), showing effort only. Agree?
2. **Seat discount tiers:** 10% from 25 seats, 15% from 100, 20% from 500, never below the margin floor. Change any?
3. **Payouts:** monthly on the 5th, minimum ₹500, second approver above ₹1 lakh. Start with bank transfer plus UTR, with RazorpayX added when a current account is opened. Agree?
4. **Monthly autopay:** off by default, with one-time plans (including a one-month pass) shown first, to avoid the extra subscription fee. Agree?

## Progress — Sprint 9A (14 Dec 2026)

**The phone app never sells.**
- The `IN_APP_PAYMENTS` switch is gone. On Android and iOS the Plans screen shows only what the student has, "Have a code?" and invoices. It has no prices, no Pay button and no link.
- Its texts stay neutral and never say where to buy ("Your access has ended. If you have a code, enter it below."), which keeps the app inside Google Play's rule.
- The student web app keeps checkout.

**Paying on the website.**
- **Signed pay link** (`/pay/s/{student}`, valid 7 days, no sign-in): shows the student's first name, the time left and the plans for their exam, with one-time plans first. It goes on to the existing Razorpay checkout, which now offers UPI first.
- **After paying**, the student or parent lands on a thank-you page. It says "Payment not finished" if the payment did not go through.
- **What the link allows:** only paying for that one student. It shows no surname, phone number or progress.

**Reminders outside the app** (`mva:plan-reminders`, daily at 6:30 pm India time):
- 3 days before free days or a plan end, and on the day it ends, the student and the consented parent each get a WhatsApp message with the pay link. If WhatsApp fails, an SMS is sent.
- Each reminder goes once per plan end.
- No reminder goes when more time is already bought, to a parent who replied STOP, before payments open, or when autopay renews the plan.
- **Parent bot:** a parent can reply PAY (or RENEW, FEES) to get the days left and the link. HELP now lists PAY.

**Paying less in fees.**
- **Autopay off by default:** monthly autopay (Razorpay Subscriptions, extra fee on every charge) is a new HQ switch, "Offer monthly autopay plans".
- **New one-time plans:** NEET, JEE and both now have a **1-month pass** and a **3-month plan** next to 6 and 12 months. The starting prices are ₹500 / ₹1,400, and ₹800 / ₹2,200 for both exams; HQ edits them.
- **Order:** 1, 3, 6, 12 months, then monthly autopay.
- **UPI first** in the Razorpay window.

**To register after deployment (HQ → Integrations):**
- **WhatsApp utility templates.** In each, {{1}} is the student's first name, {{2}} is "on 21 Dec", "tomorrow", "today" or "yesterday", and {{3}} is the link:
  - `mva_plan_soon`: "{{1}}'s Mayura Virtual Academy plan ends {{2}}. To keep lessons, practice and tests open, choose a plan here: {{3}}"
  - `mva_plan_ended`: "{{1}}'s Mayura Virtual Academy plan ended {{2}}. Notes and progress are saved. To open lessons, practice and tests again, choose a plan here: {{3}}"
- **SMS (DLT):** set `plan_soon_template_id` and `plan_ended_template_id`, with the variables name, when and link.

Tests: backend 212 passed (4 new for 9A). App: types, lint and 28 tests pass.

## Progress — Sprint 9B (14 Dec 2026)

**Applying.**
- The new website page `/partners` (editable in HQ → Site) explains what partners get and has an application form: organisation, kind, contact, mobile, email, state, town, how many students they reach, and an "I am 18 or older, or apply for an organisation" tick.
- Bots are caught by a hidden field. Applying twice updates the same application.
- The landing page's "Partners" button now goes there.

**HQ → Referrals and partners.**
- New applications show at the top with a commission % (refused above the margin floor) and months. **Approve** creates the partner, its code and a sign-in for the contact person, and gives HQ a one-time set-password link (60 minutes) to send. **Decline** keeps an optional reason.
- Partners HQ added by hand can be given a portal sign-in. Each partner shows who signs in and when the terms were accepted.
- Partner people never appear in HQ → Team and cannot open HQ or review pages.

**The partner portal (`/partner`, two-step sign-in like all staff).**
- **Partner terms first:** the owner must accept the partner terms (version `2026-12-v1`, date, IP and person kept) before anything else opens. Staff see a note to ask the owner. The terms are a draft for the lawyer's review in Sprint 25.
- **Home:** students who joined with the code, who started, who has a paid plan, and who shares study days.
  - The owner also sees earnings (available, waiting, earned, paid) and the next payout date (the 5th).
- **Students:** first name and surname as entered, the last 4 digits of the phone, joined date, started and paid.
  - Study days in the last 7 days and lessons finished appear **only for students who chose to share**.
  - Never marks, ranks, questions or wellbeing.
- **Code and poster:** the code, the link (`/j/CODE`), a QR code, "Share on WhatsApp", and a printable **A4 poster** in the Mayura brand (print or save as PDF).
- **Team (owner only):** add teachers or counsellors who see students but never money; new set-password links; remove someone (signed out everywhere).
- **Switching a partner off** in HQ closes its portal at once.

**The link students open (`/j/CODE`):** who invited them, the code in large type, three steps to use it, and buttons for the Android app and the browser.

**Students choose what to share (app → Me):**
- Students who joined with a partner's code see "Sharing with {partner}", off by default.
- **Adults** switch it on themselves.
- **Under-18s:** switching it on sends their consented parent a WhatsApp message (`mva_partner_share`) with a 7-day link. The page explains exactly what the partner would and would never see, with "Yes, share study days" and "No, keep them private".
- The student can switch it off any time.
- Everything is in the audit log.

**To register after deployment:**
- **WhatsApp template `mva_partner_share`:** "{{1}} wants to share study days with {{2}} on Mayura Virtual Academy. They would never see marks or anything about wellbeing. Please say yes or no here: {{3}}"
- **Android link:** HQ → Site settings → Android link (already used by the landing page).

Tests: backend 217 passed (5 new partner tests). App: types, lint and tests pass.

## Progress — Sprint 9C (14 Dec 2026)

**Buying seats (partner owner, Partner portal → Seats).**
- Choose a one-time plan (monthly autopay plans cannot be bought as seats) and the number of seats (from 10). The price shows live, for example "25 seats × ₹450 (10% off ₹500) = ₹11,250, including GST".
- **Partner price tiers (HQ setting):** 10% off from 25 seats, 15% from 100, 20% from 500. A tier above today's margin floor is refused when saved and capped when ordering.
- **Invoice details:** the name for the GST invoice, the address, the state and the GSTIN if registered. A GSTIN must match the state.
- **Pay by bank transfer** (no gateway fee):
  - the portal gives a **proforma invoice** with MCS's bank details (a new field in HQ → Payments) and "write SEATS {order} in the remarks";
  - HQ types the UTR under HQ → Referrals and partners → Seats once the money is in.
- **Or pay online:** a Razorpay **payment link** opens. Its `payment_link.paid` webhook confirms the order on its own, checking the full amount was paid.
- **When the money is in**, the seats appear at once with codes like `SEAT-R64J-DUSQ`, and a **B2B GST tax invoice** is issued in the same series:
  - the buyer's GSTIN and address are on it;
  - CGST and SGST apply within Karnataka, IGST outside;
  - the owner downloads the PDF from the portal.
- Confirming twice changes nothing.

**Giving seats (owner or staff).**
- **By mobile number:** one per line, with an optional name or class ("9845012345, Asha 12B"). Each student gets a WhatsApp message (`mva_seat_invite`; SMS if WhatsApp fails) with the code and a link to `/s/CODE`, a page with the steps that never shows the name or class.
  - Wrong numbers and numbers that already have a seat are skipped and listed.
- **Or print codes:** printable cards, two to a row, each with its own code and the steps. One student per code.
- **Using a seat:** the student types the code in "Have a code?" and the plan starts that day.
  - A seat given to a number works only for that number.
  - One seat per student, ever.
  - The partner sees the student under Students with a "Your seat" badge.
  - No commission is earned on a partner's own seats.
- **Taking back:** a seat given by mistake can be taken back within a day; an unused seat after 30 days (HQ setting). Used seats never move.
- **Expiry:** unused seats lapse 12 months after payment (HQ setting; daily `mva:expire-seats`).
- Another partner can never see or touch these seats or orders.

**To register after deployment:**
- **WhatsApp template `mva_seat_invite`:** "{{1}} has given you a seat on Mayura Virtual Academy, paid for. Your seat code is {{2}}. How to use it: {{3}}"
- **SMS:** `seat_invite_template_id`, with the variables partner, code and link.
- **Razorpay webhook:** also tick the `payment_link.paid` event.
- **Bank details:** HQ → Payments → Bank details.

Tests: backend 222 passed (5 new seat tests).

## Progress — Sprint 9D (14 Dec 2026)

**KYC (Partner portal → Payouts, owner only).**
- **The form:** PAN and the name exactly as on it, GSTIN if registered, and a bank account (number and IFSC) or a UPI ID in the partner's own name.
  - Optional: a cancelled cheque or bank letter (PDF or photo), stored privately.
  - No Aadhaar is asked for.
- **Storage:** the details are encrypted. The partner sees them masked (`••••••234K`, `••••••••••6789`).
- **Changing details** sends KYC back for checking and pauses payouts.
- **With RazorpayX connected** (new, optional: HQ → Integrations → Partner payouts):
  - a ₹1 **penny drop** returns the name the bank holds;
  - if it is at least 80% like the PAN name (ignoring case, titles, dots and word order), the partner is **verified automatically**;
  - otherwise HQ sees the bank's name and decides.
  - The result also arrives by webhook (`/api/v1/webhooks/razorpayx`).
- **Without RazorpayX:** HQ opens the cheque or letter and presses **Verified**, or **Send back** with what to correct.

**Monthly payout runs (HQ → Partner payouts).**
- **The run:** every month on the **5th** (`mva:payout-run`, daily; HQ can also make it early), every partner with at least **₹500** available is listed.
- **Held partners:** partners without verified KYC, switched off or on hold are listed as **held**, with the reason. HQ can also hold or release a single item, or all of a partner's payouts.
- **Each line shows:**
  - the commission;
  - **GST 18% on top** for GST-registered partners, paid against their own GST invoice (its number must be recorded before paying);
  - **TDS** on the commission only;
  - the net amount.
- **Approval:** runs above **₹1 lakh** need a **second, different HQ person** to approve.
- **Paying:**
  - by bank transfer, typing each **UTR**;
  - or **"Pay through RazorpayX"** (IMPS, or UPI for a UPI ID), confirmed by the `payout.processed` webhook. Failures come back with the reason.
  - If a refund reversed earnings after the run was made, that line is not paid and comes back next month.
- **When paid,** the ledger gets the payout and TDS lines, and the partner's available balance goes down.

**TDS, the same rule everywhere (the run and HQ's one-off payouts):**
- **Section:** 393 of the Income-tax Act, 2025 (section 194H of the 1961 Act until 31 March 2026).
- **Rate:** 2% once the partner's commission in the financial year passes ₹20,000. The first deduction then **catches up on the whole year**; after that, 2% of each payout.
- **No PAN:** 20%.
- **New year:** it starts again each 1 April.
- **Exports:** HQ downloads a **quarterly TDS CSV** (partner, PAN, section, date, commission, TDS, GST, net, UTR and the partner's invoice) for the TDS return (Form 26Q) and Form 16A.
- **Partner statement:** a yearly statement of every earning, reversal, payout and TDS line.
- All rates and limits are settings, to confirm with the accountant.

**To set after deployment:**
- HQ → Payments → bank details;
- optionally, RazorpayX keys, the account number and the webhook secret.

Tests: backend 227 passed (5 new payout tests).

## Progress — Sprint 9E (14 Dec 2026)

**Misuse checks, every night (`mva:misuse-check`; HQ can also press "Check now").**

| Check | Level | What happens |
|---|---|---|
| A partner's own number used its code (as the student, or as a parent) | High | **Earnings held automatically**; alert for HQ |
| One payout account (bank or UPI) on two partners | High | **Both held automatically**; alert for HQ |
| 3 or more students joined from one phone | Medium | Alert for HQ |
| 30% or more of a partner's students' payments refunded in 90 days (at least 5 payments) | Medium | Alert for HQ |
| Code use jumps (20 or more in a day, and 5 times its usual rate): maybe posted on a coupon site | Medium | Alert for HQ |
| Half or more of a partner's paying students stop right after the refund window | Medium | Alert for HQ |
| 10 or more seats given 30+ days ago to numbers that never signed in | Low | Alert for HQ |

- **Stopped at the door:** a partner's own number can no longer join with its code.

**HQ → Misuse alerts.**
- Each alert shows its evidence. HQ can **hold earnings**, **release and close**, **pause the code** (new students cannot use it; students who already joined are not affected), **take back the unused seats**, or **dismiss**.
- Dismissing needs a note for the record. Every action is in the audit log.
- Each alert is raised once per subject and period.

**What the partner sees:** never an accusation. "Some earnings are on hold while we check them. We will contact you within 7 days." on Home and Payouts, or "Your code is paused while we check something."

**Students are never cut off by an alert:** their access, plans and progress stay exactly as they were.

Tests: backend 231 passed (4 new misuse tests). App: 28 passed.

## End-of-sprint review (14 Dec 2026)

### Where MVA stands against the leaders
- **Partners are paid for students who stay, not for sign-ups.** PW's affiliates earn about 5% a sale and Unacademy's about ₹20–₹350 a registration, through ad networks. MVA pays a share of net revenue after the refund window, directly, with a ledger the partner can check, a TDS statement, and a calm reason whenever anything is held.
- **Schools see seat use, not pressure.** The PW School Integrated Program puts PW into classrooms. MVA gives a school seats it can hand out by phone number or printed codes, and shows who has started. Study days are shown only when a student (and a parent, for under-18s) chooses; marks, ranks and wellbeing are never shown.
- **Paying costs less.** The app sells nothing, so Google takes no fee. Students and parents pay on the website from a WhatsApp link, UPI first. One-time plans avoid the autopay surcharge. Schools pay large orders by bank transfer with no gateway fee.
- **Misuse is caught without hurting students.** Coupon-site leaks, self-referrals and shared bank accounts are flagged; money or codes pause, students keep learning.

### Requirements

| Requirement | Status |
|---|---|
| Website-only payments: no selling in the app, pay links by WhatsApp and SMS, parent bot PAY (decided 14 Dec) | ✅ 9A |
| Lower fees: autopay off by default, 1- and 3-month one-time plans, UPI first, bank transfer for bulk | ✅ 9A, 9C |
| Refund policy: 7 days from the first payment (confirmed 14 Dec) | ✅ on `/refunds` and in partner terms |
| Partner portal: apply, approve, two-step sign-in, terms, home, students, code, QR, poster, team | ✅ 9B |
| Progress sharing off by default, effort only, parent's yes for under-18s (agreed) | ✅ 9B |
| Seats: tiers 10/15/20% (agreed), B2B invoice, assign by number or print, take back, expiry | ✅ 9C |
| KYC and payouts: monthly on the 5th, ₹500 minimum, second approver above ₹1 lakh, bank transfer + UTR first, RazorpayX optional (agreed) | ✅ 9D |
| TDS under section 393 (194H) with catch-up, quarterly export, yearly statements | ✅ 9D (accountant to confirm settings) |
| Misuse alerts | ✅ 9E |

### Learner promises in this sprint
- **Seat students get exactly the same experience:** the starting check, the plan, practice that gets tougher as answers come right, cheers when a day or week goes down, morning and night tips. A seat only starts their plan.
- **No pressure through partners:** partners cannot message students, see ranks or see wellbeing. Partner alerts never cut a student off.
- **The plan-end reminder is warm:** it says notes and progress are saved, never a countdown, once per plan end, and never to a parent who said STOP.

### To do after deployment
- **WhatsApp templates:** `mva_plan_soon`, `mva_plan_ended`, `mva_partner_share`, `mva_seat_invite`. **SMS templates:** `plan_soon_template_id`, `plan_ended_template_id`, `seat_invite_template_id`.
- **Razorpay:** add the `payment_link.paid` webhook event.
- **Optional, RazorpayX:** keys, account number, and the webhook `/api/v1/webhooks/razorpayx`.
- **HQ → Payments:** bank details for proforma invoices.
- **The accountant** confirms the TDS, GST and payout settings. **The lawyer** reviews the partner terms (Sprint 25).

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Built: seat students use the full journey; partners see only who has started.
- No new question types in this sprint.
