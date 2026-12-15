# Sprint 11 — Sponsors first: organisations and CSR, whole-college sponsorship, yearly pricing

Status: **complete, 15 Dec 2026** (PRs #49 11A–C, #50 11D, and this end review). Approved by Srini on 15 Dec 2026 ("Agreed to all"). Decisions: the college confirms its students (list or code); sponsors pay per confirmed student at the bulk price, invoiced for the estimate and topped up; direct CSR spend, with a registered NGO partner only when a sponsor needs one; sponsors see college totals only (nothing under 10 students); yearly prices stay ₹4,800 per course and ₹7,700 for NEET + JEE; the student-first landing page stays, with a "Sponsor a college" section and page added. This sprint was added on 15 Dec 2026. Wellbeing moves to Sprint 12, and the plan stays at 26 sprints: the CSR impact reports move here from Sprint 22, and the rest of Sprint 22 joins it.

**Goal (Srini, 15 Dec 2026):** sponsors pay first, so students don't have to. Organisations and CSR partners buy seats in bulk, or sponsor a whole government college so that every student there learns free. Charging students comes second.

## Start-of-sprint review

### What the leaders and others do
- **Government partnerships, mostly short or selective.**
  - Delhi's Directorate of Education signed with PW for a 30-day free online NEET and CUET course for Delhi government-school students.
  - The Union government has partnered PW for free coaching for 5,000 disadvantaged students.
  - PW also works with the Telangana government.
- **Non-profits, selective and classroom-based.**
  - Avanti Fellows runs free JEE and NEET coaching for government-school students in Delhi (as a CSR project), in Navodaya schools and in Eklavya schools through NESTS.
  - The Delhi programme picked about 6,000 of 30,000 science students.
- **States running it themselves.** Andhra Pradesh launched free JEE and NEET coaching for over a lakh students in 1,355 government junior colleges, with weekly tests and progress tracking.
- **CSR rules.**
  - Schedule VII lists education, so a company can fund it directly or through an implementing agency.
  - An implementing agency must hold a valid Form CSR-1 registration, which was tightened from 14 July 2025.
  - New draft amendments (comments closed 11 Dec 2026) would make financing government schemes ineligible as CSR.

### Their gaps
- **Selection leaves most students out:** a test picks the few, and the rest of the college gets nothing.
- **Short bursts:** 30-day crash courses help before the exam, not across the two years of Class 11–12.
- **Sponsors see little:** reports are annual PDFs, not live evidence that students are actually studying.
- **Classroom-bound:** the help stops when the teacher leaves, and rural students study alone in the evening.

### What MVA does instead
- **A sponsor role and portal.**
  - An organisation (a company's CSR team, a foundation, a trust or an individual donor) signs up, is checked by HQ and agrees to sponsor terms.
  - It can buy seats in bulk, or **sponsor a whole college for a year**.
- **Whole-college sponsorship.**
  - Every student of that college who is **confirmed by the college** gets free access, from Class 11 or 12, for the sponsored courses.
  - There is no selection test. The college confirms its own students by uploading a list or approving join requests.
  - The sponsored college uses the Sprint 10 college tools: batches, the faculty portal, mentors and groups.
- **Sponsors see impact, never individuals.**
  - Students active, study days, chapters mastered, tests taken and improvement, shown as a college total;
  - no names, no ranks and no wellbeing, and no total for groups under 10 students;
  - utilisation certificates and a CSR-ready impact report (PDF and spreadsheet) for their board.
- **Billing for sponsors:**
  - a proforma invoice, then a GST invoice, paid by bank transfer (no gateway fee);
  - sponsorship runs for the academic year and can be renewed;
  - a sponsor can sponsor several colleges.
- **Pricing for students, simpler.**
  - By default there is **one yearly fee per course** (NEET or JEE).
  - A **NEET + JEE bundle** carries a discount; the HQ setting starts at about 20% (today ₹4,800 + ₹4,800 = ₹9,600 vs ₹7,700).
  - Monthly, 1-, 3- and 6-month plans are switched off by default, and HQ can switch any back on.
  - Students already on a plan keep it.
- **On the website:** a "Sponsor a college" page and a sponsor section, inside the locked v4 design. The student-first landing page stays as it is.

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Sponsored students get the full journey for the whole academic year, not a 30-day crash course, so every chapter and every question type is covered across Class 11–12.
- A college code lets a whole class join together, which makes group challenges and the faculty portal useful for every student in a government college.

### Learner promises in this sprint
- **A sponsored student gets exactly the same experience:**
  - the starting check, the plan, and practice that gets tougher as answers come right;
  - cheers when a day or week goes down, and morning and night tips.
  - Nothing in the app says "free" or "sponsored" in a way that marks them out.
- **Thanking the sponsor is optional:** students can send an optional thank-you card. It is never required, and no data is shared without consent.

## The plan, in five parts
- **11A — Sponsor role and portal:**
  - sign-up, HQ checks, terms;
  - sponsor team with two-step sign-in;
  - bulk seats (reusing Sprint 9 seats).
- **11B — Whole-college sponsorship:**
  - choose a college (with HQ's help for government colleges) and the courses;
  - the college's head or nodal officer confirms its students by uploading a list or approving join codes;
  - free access for the academic year, with renewals.
- **11C — Impact and CSR reports:**
  - live college-level impact, with no names;
  - utilisation certificates and the year-end CSR report;
  - invoices and the sponsor ledger.
- **11D — Yearly pricing and the bundle:**
  - yearly-only by default and the bundle discount setting;
  - website pricing and the sponsor pages;
  - checks that existing plans and Sprint 9 seats keep working.
- **11E — End review.**

### Progress: 11A, 11B and 11C built (15 Dec 2026)
- **Sponsor role:** "Sponsor: company CSR, foundation or donor" partner kind, approved by HQ with no commission. Its own portal home, bulk seats, team, and sponsor terms (`/sponsor-terms`).
- **Whole-college sponsorship:**
  - The sponsor picks a college (government colleges looking for a sponsor first) or names one that HQ brings on board and links.
  - One sponsor per college per year.
  - The proforma covers the estimated strength at the bulk tier, and is paid by bank transfer with HQ entering the UTR.
  - Places last until 30 June after the academic year; sponsored places never appear in the sponsor's own seats and cannot be typed in as codes.
- **The college confirms its students:**
  - It uploads a list (name, class, mobile; pasted from a spreadsheet), or students type the college code `COL-XXXX-XX` and the college approves them.
  - Confirmed students start as soon as the sponsor's payment arrives, or when their number first signs in. Students beyond the places paid wait until the sponsor tops up.
  - A student removed within 30 days hands their place back.
- **Impact and reports:**
  - The sponsor home shows college totals for the last 4 weeks (students learning, active this week, study days a week, hours, questions, % right, test score movement), shown only from 10 students.
  - Each sponsorship has an impact report PDF with month-by-month figures, a CSV and a utilisation certificate (owner only).
  - No names, numbers, ranks or wellbeing anywhere.
- **HQ → Sponsors:** sponsorships, linking requested colleges, marking payments, and flagging colleges as government or looking for a sponsor, with their strength and district.
- **Checks:** backend 258 tests pass (5 new in `tests/Feature/Partners/SponsorsTest.php`); portal and app types and lint clean.

### Progress: 11D built (15 Dec 2026)
- **Yearly plans only, by default:**
  - students see one yearly fee per course: NEET ₹4,800 or JEE ₹4,800; a student who chose both sees the NEET + JEE bundle at ₹7,700, marked "you save ₹1,900";
  - HQ → Payments has a "Yearly plans only" switch that brings back the shorter plans; bulk seats follow the same rule;
  - students already on a plan keep it.
- **Website:**
  - a "Sponsor a college" band on the home page (the locked v4 design is otherwise unchanged);
  - a `/sponsors` page covering how it works, questions sponsors ask (including CSR, cost and privacy) and the application form with "Sponsor" already chosen;
  - public sponsor terms.
- **Checks:** backend 261 tests pass (3 new in `tests/Feature/Billing/YearlyPricingTest.php`; older billing tests switch the shorter plans on); portal and app types and lint clean; app tests 28 pass.


## End-of-sprint review (15 Dec 2026)

### Where MVA stands against the leaders and others
- **No selection test.** Avanti Fellows' Delhi programme chose about 6,000 of 30,000 science students. With MVA, a sponsor covers every student the college confirms.
- **A full year, not a crash course.** Delhi's PW tie-up was a 30-day course. An MVA sponsorship runs for the academic year, until 30 June after the exams, with the same daily plan, adaptive practice, AI teachers and mock tests every student gets.
- **The sponsor sees real use, safely.** Sponsors get live college totals:
  - students learning, active this week, study days, hours, questions, % right, and how test scores moved;
  - an impact report, a CSV and a utilisation certificate for their board.
  - There are no names, numbers, ranks or wellbeing anywhere, and nothing is shown under 10 students.
- **Pay only for real students.**
  - The proforma covers the estimated strength at the bulk tier, and is topped up when more students are confirmed.
  - The college confirms its own students, so a sponsor never decides who is in.
  - A place used for under 30 days comes back if the college removes the student.
- **Simpler prices for students who pay themselves:** one yearly fee per course, and the NEET + JEE bundle shows its ₹1,900 saving.

### Requirements

| Requirement | Status |
|---|---|
| Organisation / CSR sponsor role (Srini, 15 Dec) | ✅ 11A: sponsor partner kind, no commission, own portal and terms |
| Sponsors buy seats in bulk | ✅ 11A: Sprint 9 seats, yearly plans, bulk tiers |
| Sponsor a government college: every confirmed student free | ✅ 11B: per confirmed student, college list or college code, top-ups, 30 June end |
| Sponsors first, then charging students | ✅ home page band, `/sponsors` page, HQ → Sponsors with government colleges looking for a sponsor listed first |
| Yearly fee per course by default | ✅ 11D: HQ switch to bring back shorter plans |
| Bundle discount for NEET + JEE | ✅ 11D: ₹7,700 against ₹9,600, "you save ₹1,900" shown |
| Agreed 1: the college confirms students | ✅ 11B |
| Agreed 2: per confirmed student, invoiced for the estimate, topped up | ✅ 11B |
| Agreed 3: direct CSR spend; registered NGO partner when a sponsor needs one | ✅ in sponsor terms, FAQ and reports (accountant to confirm) |
| Agreed 4: college totals only, nothing under 10 students | ✅ 11C |
| Agreed 5: prices ₹4,800 per course, ₹7,700 both | ✅ unchanged |
| Agreed 6: student-first landing page kept, sponsor section and page added | ✅ 11D |
| CSR impact reports (moved from Sprint 22) | ✅ 11C: report PDF, CSV, utilisation certificate |
| Optional thank-you card to the sponsor | ✅ 11E: ready-written lines, anonymous, never required |

### Learner promises in this sprint
- **A sponsored student gets exactly the same experience:**
  - the same starting check, plan and adaptive practice (it gets tougher as answers come right);
  - cheers when a day or week goes down, and morning and night tips.
  - The app shows the sponsor only on the student's own Me page, with an optional thank-you card. Nothing marks them out to anyone else.
- **No pressure through sponsors:** sponsors cannot contact students, see who they are or see wellbeing, and thank-you cards are optional and anonymous.

### To do after deployment
- **HQ:** mark government colleges and those looking for a sponsor (HQ → Sponsors), with strength and district.
- **The accountant** confirms the GST treatment of sponsorship invoices and the CSR wording in the sponsor terms, FAQ and certificate. **The lawyer** reviews the sponsor terms (Sprint 25).
- **Bank details** for proformas in HQ → Payments (already needed for seats).

### Checks
- Backend: 262 tests pass.
- Portal and app: types and lint clean.
- App tests: 28 pass.
- CI green on every PR.

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Built: year-long sponsored access, college join by code, sponsor thanks cards in the app.
- No new question types in this sprint.

## Questions for Srini (answered 15 Dec 2026: agreed to all)
1. **Confirming students:** for a sponsored college, who confirms that a student really studies there? **My recommendation:** the college's principal or a nodal lecturer uploads the student list (name, class, phone), or approves students who join with the college code. Only confirmed students get free access. Agree?
2. **What sponsors pay:** either per confirmed student per year (using the Sprint 9 seat tiers, 10/15/20% off) or a fixed amount per college per year. **My recommendation:** per confirmed student, billed in advance for the college's estimated strength and adjusted at mid-year, so sponsors pay only for real students. Agree?
3. **CSR route:** MVA is a private company, so a corporate sponsor would book this as direct CSR spend, buying a service for government-college students. MVA provides invoices, utilisation certificates and impact reports. If a sponsor insists on a CSR-1 implementing agency, we partner with a registered NGO. A chartered accountant should confirm this; I'm not giving legal advice. Agree?
4. **What sponsors see:** college totals only (no names, no ranks, no wellbeing, and no total for fewer than 10 students). Agree?
5. **Pricing:** yearly only by default, the shorter plans switched off but kept in HQ, and a 20% NEET + JEE bundle discount. Which yearly prices should be shown (today ₹4,800 per course, ₹7,700 for both)?
6. **Website:** keep the student-first landing page (locked v4) and add a "Sponsor a college" section and page? Or should sponsorship lead the landing page?

## Sources
- Delhi and PW, 30-day free NEET/CUET course: [Daily Pioneer, Mar 2025](https://www.dailypioneer.com/2025/state-editions/free-neet--cuet-coaching-for-class-12-students.html)
- Avanti Fellows: [Delhi DoE programme](https://news.careers360.com/delhi-govt-school-students-get-free-coaching-for-neet-jee-entrance-exams/amp); [NESTS/EMRS, PIB Jul 2025](https://pib.gov.in/PressReleasePage.aspx?PRID=2146509); [CSRBox](https://www.csrbox.org/India_organization_Delhi-Avanti-Fellows_22371)
- Andhra Pradesh government junior colleges: [The News Minute](https://www.thenewsminute.com/andhra-pradesh/andhra-govt-launches-free-jee-neet-coaching-for-students-in-govt-junior-colleges)
- CSR rules: [Treelife on CSR-1](https://treelife.in/legal/csr-1-verification-and-schedule-vii-classification/); [Vinod Kothari, draft amendments Nov 2026](https://vinodkothari.com/2026/11/revisiting-the-csr-framework-key-amendments-proposed-to-the-csr-rules-and-schedule-vii/)
