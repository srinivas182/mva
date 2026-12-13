# Sprint 8 — Referrals and partners, page builder, security, low-end phones, Play Store beta, Gate 2

Approved by Srini on 13 Dec 2026, with one change: student invites can reward cashback too. HQ chooses free days, cashback, or both.

## Start-of-sprint review (13 Dec 2026)

### What the leaders do
- **PW:** pays cash for referrals: up to ₹10,000 a successful referral, transferable to a bank account. Some offers give ₹1,000 to both sides. Sources: PW Refer and Earn page; desidime.
- **Unacademy:** gives the friend 5% off, and forbids posting codes publicly or in paid ads. Source: Unacademy help centre.
- **Their gap:** cash prizes aimed at 16–17-year-olds turn students into sellers. MVA keeps invites pressure-free: no leaderboard, no countdowns, a monthly cap, and no bank details asked of students.

### Rules and facts
- **Google Play closed test:** new *personal* developer accounts must run a 12-tester, 14-day closed test. Organisation accounts are exempt. Sources: Play Console Help; extendsclass.
- **Target Android version:** new apps must target Android 16 (API 36) from 31 Aug 2026. Expo SDK 58 already targets 36 (`react-native/gradle/libs.versions.toml`).
- **Children policy:** target audiences that include children must follow the Families policy. MVA declares 16–17 and 18+, with no ads.
- **Low-end phones:** budget base models are heading back to 4 GB of RAM (TrendForce, through 91mobiles), so performance budgets are set for a 4 GB phone.

### Decisions
1. **Student invites:**
   - a friend who joins with a code gets extra free days at once (7 by default);
   - when the friend pays and the refund window passes (15 days), the inviter gets **what HQ chooses: free days (30), cashback (₹100), or both**;
   - a monthly cap applies (5), and further rewards wait for next month;
   - **cashback** is a partial refund to whatever paid for the inviter's own plan (usually a parent's UPI), with a GST credit note; it waits if the inviter has not paid yet;
   - cashback per friend never exceeds the margin floor's share of the friend's first payment after GST.
2. **Partners:**
   - adults only: schools, coaching centres, teachers, NGOs;
   - commission is a share of net revenue, after GST and less refunds, for a set number of months;
   - HQ cannot set it above today's margin floor (Unit economics);
   - earnings count after the refund window;
   - payouts are recorded after HQ transfers the money, with TDS under 194H (2% above ₹20,000 a year; HQ settings, to confirm with the accountant).
3. **Page builder:** as locked in CLAUDE.md.
4. **Security hardening:** two-step sign-in for HQ and experts, security headers, a dependency audit in CI, an audit log, an ASVS L2 / MASVS checklist, and an outside penetration test before launch.
5. **Low-end phones:** budgets for a 4 GB Android phone.
6. **Play Store:** an organisation account for MCSpoorthi (needs a D-U-N-S number), audience 16–17 and 18+, the internal track first.
7. **Gate 2:** the full student journey with demo content, plus the security checklist.

## Progress — Sprint 8A (14 Dec 2026)

**Student invites.**
- **Codes:** every student has one (for example `RAVI8VNB`, the name plus four letters, without 0/O or 1/I/L).
- **Me → Invite friends:** the code, "Share my code" through the phone's share sheet, and how many friends joined and started a plan, with what was earned or is waiting.
- **Plans:** "Have a code?" takes an access code or an invite code.
- **Guards:**
  - one code per student, and not their own;
  - only in the first 30 days and before their first payment;
  - not within one family (same phone or the same parent's number).
- **Rewards:**
  - given hourly (`mva:referral-rewards`) once the friend's first payment is 15 days old and not refunded;
  - a refunded first payment voids the reward;
  - the monthly cap carries extra rewards over to the next month; none are lost.
- **Cashback:**
  - a Razorpay partial refund on the inviter's latest payment with room for it (within 170 days, leaving at least ₹1), tagged `reason: referral`;
  - a GST credit note for that amount, referenced `referral:<id>`;
  - the webhook ignores MVA's own cashback refunds.

**Partners.** HQ → Referrals and partners:
- partner details;
- payout details (PAN, UPI or bank and IFSC), **stored encrypted**;
- commission % (refused above the margin floor) and months;
- a partner code; earnings, waiting, to pay and paid;
- **Record payout** with the bank reference and TDS when due;
- a CSV statement.

**Ledger:** earnings per payment (once, safe to receive twice), reversals in proportion to refunds, payouts, TDS.

**Refunds made in Razorpay's dashboard:** a partial refund gets a credit note for that amount, and access is unchanged.

**Fix: invoice numbering.** Invoices and credit notes each run their own gap-free series per financial year. In 7C a credit note took a number from the invoice series, which would have left gaps in it.

**Tests:** `ReferralsTest`, 4 tests:
- the friend's days, the inviter's days and cashback with its credit note, a duplicate webhook, separate series;
- cashback waiting and the margin-floor cap;
- the family code, a late code, refund voiding, the monthly cap;
- partner earnings, the floor, encryption, refund reversal, payout with TDS, the statement.

Backend: 193 passed.
