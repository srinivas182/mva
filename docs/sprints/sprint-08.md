# Sprint 8 — Referrals and partners, page builder, security, low-end phones, Play Store beta, Gate 2

Approved by Srini on 13 Dec 2026, with one change: student invites can reward cashback too. HQ chooses free days, cashback, or both.

## Start-of-sprint review (13 Dec 2026)

### What the leaders do
- **PW:** pays cash for referrals: up to ₹10,000 a successful referral, transferable to a bank account. Some offers give ₹1,000 to both sides. Sources: PW Refer and Earn page; desidime.
- **Unacademy:** gives the friend 5% off, and forbids posting codes publicly or in paid ads. Source: Unacademy help centre.
- **Their gap:** cash prizes aimed at 16–17-year-olds turn students into sellers. MVA keeps invites pressure-free: no leaderboard, no countdowns, a monthly cap, and no bank details asked of students.

### Their gaps
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Cash prizes aimed at 16–17-year-olds turn students into sellers (PW pays up to ₹10,000 per referral).
- Marketing pages that need developers to change.
- Apps tuned for city phones, while budget phones are heading back to 4 GB of RAM.

### Our recommendations
The seven decisions below, approved by Srini on 13 Dec 2026.

### Learning lens
- Invites bring a friend into the same adaptive journey (extra free days, no leaderboard), so studying with a friend becomes possible without pressure.
- 4 GB phone budgets keep 3D scenes and practice smooth on the phones our students have; a slow screen breaks concentration.
- Gate 2 walks the full student journey with demo content to check every learning step end to end.

### Learner promises
- **Adaptive toughness, cheering, tips:** unchanged and checked end to end at Gate 2; no invite message carries pressure or countdowns.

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

## Progress — Sprint 8B (14 Dec 2026)

**HQ → Website: the page builder.**
- **Every block is editable.** The eight blocks of the locked v4 landing page now read every word from data, including the parts that were fixed text in the template: why-join exams and gains, the teacher cards and sample chat, the parents' WhatsApp example. Their artwork and number of items stay as designed.
- **Five general blocks** for new pages: text section, feature grid, picture and text, questions and answers (with FAQ data for search engines), and a call-to-action band.
- **Three brand themes:** Mayura ink, Lagoon light and Gold dawn.
- **Editing:** add, move and remove blocks, with an editor for each block built from its fields, character counts, and a phone and desktop preview of the saved draft (never indexed by search engines).
- **AI drafts from an idea** (`/v1/ai/site-draft`):
  - **block text** in the Mayura voice: student-first, no ranks, no pressure, AI teachers named after the scholars. Shown for review before "Use this draft", and trimmed to the block's limits.
  - **a theme suggestion:** only the brand themes.
  - **illustrations:** SVG in brand colours, cleaned of scripts, event handlers, links, external references and entities.
- **Pictures:** upload JPEG, PNG or WebP up to 2 MB.
- **Approval:**
  - Save draft → Ask for approval → Approve and publish, or Send back with a note.
  - The live page changes only on publishing.
  - An HQ switch can require a different person to approve (off while the team is small).
- **Versions:** every published version is kept, with **Revert to this** in one click. Pages can be taken off the website, with their history kept.
- **New pages** live at their own address (for example `/fees`), through Laravel's fallback route, so an app address such as `/login` or `/dashboard` always wins. Reserved paths are refused.
- **Safety:** text is always escaped; links must be `https://`, a site path, `mailto:` or `tel:`. A pasted `<script>` shows as text.
- **Deployment:** the Docker image links public storage at start, so uploaded pictures are served.

**Also added:** `docs/design/website-v4/MVA-landing-page-v4.pdf`, a vector PDF of the landing page with one full-width page per section (desktop with all three hero slides, then phone).

**Fix:** drafting a theme or an illustration failed, because no block type comes with those; caught by the tests.

**Tests:** `PageBuilderTest`, 6 tests:
- nothing goes live before approval; the preview is not indexed;
- every designed block renders from data;
- revert and the second-approver rule;
- a new page with general blocks: unsafe links refused, script escaped, fixed item counts kept, taken off the website, app routes win;
- AI drafts trimmed, themes limited to the brand ones, SVG cleaned, entities refused;
- uploads, and only HQ can edit.

Backend: 199 passed. AI service: 56 passed.

**Checked on screen:** the HQ Website list and the editor with its phone preview.

## Progress — Sprint 8C (14 Dec 2026)

**Two-step sign-in for staff.**
- **How it works:** after the password, a 6-digit code from an authenticator app (Google or Microsoft Authenticator); set up in Settings → Two-step sign-in (QR code or key).
- **Required for HQ and expert pages in production:** until it is set up, those pages lead to the set-up screen.
- **Codes:** each code works once, with one 30-second step of clock drift allowed.
- **Recovery codes:** eight, stored hashed and encrypted, each working once; new ones or switching off need the password.
- **Limits and logging:** the sign-in step is limited to 5 tries a minute, and failures are logged.

**HQ → Team.**
- Staff join only when an HQ admin adds them, with a role and, for experts, subjects. Each new person gets a **one-time set-password link** (60 minutes), so nobody shares passwords.
- Shows two-step status and last sign-in for everyone.
- **Removing someone** signs them out everywhere. The last admin cannot be removed, and nobody removes themselves.
- **Public sign-up is closed** outside local development.

**Passwords and cookies.**
- Staff passwords need 10+ characters with letters and numbers, and are never a known leaked password (checked in production).
- Session cookies are HTTPS-only in production.

**Security headers.**
- **Content Security Policy on every page:** scripts only from MVA (a one-time nonce on every inline script, including Ziggy's routes) and Razorpay; no `eval` (WebAssembly allowed for the 3D model decoders); no plugins; no framing by other sites; forms post only to MVA or Razorpay.
- **Other headers:** nosniff, X-Frame-Options, Referrer-Policy, Permissions-Policy, COOP, and HSTS over HTTPS.
- **API:** nosniff, no referrer, and `no-store` on personal responses.
- **Checked in a browser with no violations:** the website, 18 HQ and review pages, the 3D lesson editor, the model viewer and the playtest page. The model viewer needed WebAssembly allowed, which was found by this check.

**Audit log.**
- Every change by HQ, reviewers or experts is recorded: who, route, records, field names, IP.
- Secret, personal and long values show as "(changed)". Refused changes are not recorded.
- HQ → Audit log shows it read-only, with who and what filters. Sign-ins and two-step events are recorded too.

**Dependencies.** A new CI job fails on any high or critical advisory: `composer audit`, `npm audit --omit=dev`, `pip-audit`. Today: PHP 0, Python 0, npm 0 high.

**Checklist.** `docs/security/checklist.md`: ASVS L2 and MASVS, each line with its status and where it is enforced; what is left goes to deployment and the pen test.

**Tests:**
- `SecurityTest`, 5 tests: two-step with a single-use code and single-use recovery codes; required set-up; headers and nonce on every script; audit without secrets, refused changes not recorded; Team with the set-password link, guards and removal.
- The registration tests now check that sign-up is closed by default.

Backend: 205 passed.

## Progress — Sprint 8D (14 Dec 2026)

**Light mode for low-end phones.**
- **When it starts:** automatically on Android phones under about 4.5 GB of memory (4 GB phones report a little under 4 GB) or older than Android 10.
- **What changes:** 3D at 1× pixels, without edge smoothing, at most 30 frames a second while playing.
- **Me → Light mode:** Auto, On or Off.
- **Self-correcting:** if any phone's frames average over 45 ms during a lesson, the scene steps down by itself and the app remembers that for the next lessons.
- **Rule and tests:** `lib/deviceTier.ts`, with 3 tests.

**3D player on every phone.** While paused, the scene now draws only while the camera is moving (a finger or the easing), so a still scene uses no GPU and saves battery. Before, it redrew 60 times a second even when nothing changed.

**Shorter lists.**
- Learn and Practise show **one subject at a time**, chosen by subject chips: about 30–45 chapters instead of up to 130 for NEET + JEE.
- Each group in the mistake notebook shows its first 5, with "Show all".

**Size budgets in CI.** A new step exports the Android app and fails if the code bundle grows past 6 MB or the built-in assets past 3 MB (`appBudgets` in `packages/shared`). Today: 3.88 MB of code (including the 0.6 MB 3D player) and 1.20 MB of assets.

**Server.** Repeated queries inside a loop (N+1) now fail loudly outside production. The two found were fixed by loading related records in one query each:
- a chapter's lesson list (one query per lesson before);
- past-paper tagging.

**Website on a throttled phone (Lighthouse, mobile).**
- **Before:** performance 99, accessibility 90.
- **After:** performance 99, accessibility 100; main content in 2.0 s, 183 KB in total.
- **Fixed:** the hero dots used a tab-list role for plain buttons; three small grey texts lacked contrast (now 4.5:1 or more).
- **Left for the web server at deployment:** gzip or brotli, and long cache lifetimes for `/site/*` and `/build/*`.

**Not possible here:** the APK download size (budget 40 MB) and cold start (budget 3 s) need the EAS build and a real 4 GB phone. They are on the Play beta checklist (8E).

Backend: 205 passed. App: 28 passed. Scene engine: 15 passed.

## Progress — Sprint 8E (14 Dec 2026)

Play Store beta, everything that can be prepared before the company's Play Console account exists. Full listing, Data safety answers and release checklist: `docs/store/play-store.md`.

**Delete my account (Google Play requires it in the app and on the web).**
- In the app: Me → Delete my account, confirmed by typing DELETE; the student is signed out everywhere.
- On the web: `/delete-account` explains the same steps, and how to ask by email without the app (we confirm it is them with a code to the registered number).
- Deleted: plans, answers, tests, notebook, doubts and their photos, tips, devices, parent links, invites and sign-in codes.
- Kept without identity: payments and GST invoices (8 years under GST rules), the fact that consent was given (without the parent's number), problem reports (no longer linked) and the security log.
- The number is freed, so the student can start again as a new account.

**Privacy notice v2 and the legal pages.**
- The privacy notice (version `2026-12-v2`) now covers payments, photos sent to Ask Mayura, speech turned into text on the phone, the notification address, the install ID, the AI provider and account deletion.
- New public pages, editable in HQ → Site like every other page: `/privacy`, `/terms`, `/refunds`, `/contact`, `/delete-account`; linked from the footer.
- **Refund policy (proposed, needs Srini's confirmation):** full refund within 7 days of the first payment; refunds reach the student in 5–7 working days.

**Store-safe Android build.**
- Storage, media, overlay and media-location permissions are blocked; the microphone stays for speaking a question.
- The server address comes from the build (`API_BASE_URL`); staging and production builds stop if it is missing or not https.
- **In-app buying is off in store builds** (`IN_APP_PAYMENTS=off` by default outside development). Google Play requires Play billing for plans bought inside the app (in India, our own billing may be offered alongside it), and the app may not send students to a web checkout. Until the Sprint 9 decision, the Android Plans screen shows the plan, codes and invoices but no prices or Pay button. The website keeps Razorpay.
- **Reviewers' sign-in:** Google's reviewers cannot receive our codes, so one dedicated number with a fixed 6-digit code can sign in while `STORE_REVIEW_PHONE` and `STORE_REVIEW_CODE` are set on the server. It is off otherwise, and no message is sent to that number.

**Listing assets.** Feature graphic (1024×500) and six phone screenshots in `docs/store/`. Demo badges are visible in them, which is right for the beta; retake with real chapters before production.

**Needs the real accounts and a real phone (on the checklist):** D-U-N-S number, Play Console organisation account, EAS project, internal testing track, the pre-launch report, and the 4 GB phone checks (download size, cold start, notifications, voice, camera, payment).

Backend: 208 passed (3 new: account deletion, legal pages, reviewers' sign-in). App: 28 passed. AI service: 56 passed.

## Gate 2 (14 Dec 2026)

**What Gate 2 asks:** the full student journey works with demo content, and the security checklist is done for everything that can be done before deployment.

### The student journey, run end to end on the local server

A new student (an adult, choosing NEET and JEE) went through every step against the real API with the demo content, then deleted the account:

| Step | Result |
|---|---|
| Sign in with a code; device bound | ✅ |
| Privacy notice v2 and consent | ✅ |
| Onboarding: NEET and JEE, Class 12, 3 hours a day, tip times | ✅ |
| NEET starting check (24 questions) and the starting map | ✅ encouraging message, no score |
| Today, this week and chapters | ✅ the plan starts with the weakest chapter |
| Lesson by Kanad, progress saved, a doubt asked inside the lesson | ✅ |
| Practice: hints, answers, explanations of the tempting wrong options | ✅ **toughness climbed from level 1 to 5** as answers were right; wrong answers went to the notebook |
| Mistake notebook, flashcards, examiner card, offline practice pack | ✅ |
| Chapter test: answered, submitted, marked (+4 / −1) and reviewed | ✅ 43 of 60, matches the marking by hand |
| Ask Mayura (typed) to the right AI teacher | ✅ |
| Night tip | ✅ named the day's work, **cheered a light day and a light week**, and brought back the notebook question as **tonight's trap** |
| Plan, free days, invite code, invoices | ✅ trial of 7 days, invite code shown |
| Report a problem | ✅ |
| Delete my account | ✅ signed out; the token stops working |

**Two problems found and fixed in this gate:**
1. A student who chose NEET and JEE was sent to the JEE starting check at every app start, even though that check had no questions yet (and the same for any check still being prepared). Now the app goes to a check only when it can be taken; when its questions are approved, the next app start offers it.
2. A new practice sitting or test answered without its status on the first call. Both now say "active" / "in progress" straight away.

**Not shown with today's demo content (needs the syllabus and question bank, after deployment):**
- Mini mocks and full mocks: the local server has only a few NEET chapters, so the papers cannot be filled. The paper rules (NEET pattern, sections, marking, never sending answers) are covered by automated tests.
- The JEE starting check: no JEE questions in the demo content yet.
Both come with the syllabus import from the NTA papers and the first question production, which start after deployment.

### Security checklist

41 items done (`docs/security/checklist.md`). Open, all for deployment or launch:
- 🟡 expiry for student sign-in tokens, to settle with the penetration test;
- ⏳ encrypted backups with a tested restore;
- ⏳ the same browser protections on the student web app's host;
- outside penetration test before launch (Sprint 25).

**Gate 2: passed**, with the mocks and JEE check to be shown again once the real syllabus is in.

## End-of-sprint review (14 Dec 2026)

### Where MVA stands against the leaders
- **Invites:** PW pays up to ₹10,000 a referral and Unacademy gives 5% off. MVA rewards with free days or cashback (HQ chooses), with a monthly cap, no leaderboard and no bank details asked of students, so invites stay pressure-free.
- **Website:** the leaders' sites are built by their tech teams. MVA's HQ edits every public page with blocks, AI drafts, approval and one-click revert.
- **Low-end phones:** PW and Unacademy are heavy apps on 4 GB phones. MVA adapts on its own (Light mode, lower frame rate, stepping down when slow), keeps one subject per list and fails the build if the app grows past its budget.
- **Trust:** two-step sign-in for staff, an audit log of every staff change, and account deletion that keeps only what the law needs.

### Requirements

| Requirement | Status |
|---|---|
| Referral programme: student invites with free days, **cashback or both (HQ's choice, the agreed addition)** | ✅ 8A |
| Partner commission ledger, capped at the margin floor; payouts with TDS | ✅ 8A (partner portal is Sprint 9) |
| Website page builder: blocks, AI drafts of text, images and themes, approval, versions, revert | ✅ 8B |
| Security hardening: two-step sign-in, headers, CSP, audit log, dependency audit, checklist | ✅ 8C (pen test in S25) |
| Low-end phone performance with budgets in CI | ✅ 8D (real-phone numbers in the Play beta) |
| Play Store beta: deletion, privacy v2, legal pages, store-safe build, listing, Data safety | ✅ prepared in 8E; upload waits for the D-U-N-S number and Play Console account |
| Gate 2 | ✅ passed, as above |

### Learner promises in this sprint
- **Toughness rises with correct answers:** checked again end to end (level 1 → 5).
- **Cheering when a day or week goes down:** the night tip did it for both.
- **Morning and night tips with traps:** the night tip brought back the student's own mistake as the trap to think about.

### Waiting for Srini
1. How plans are bought in the Android app: Play billing only, Play billing plus Razorpay (India user choice billing), or website only. Until decided, store builds show no Pay button.
2. The refund policy: full refund within 7 days of the first payment, money back in 5–7 working days.
3. D-U-N-S number and the Play Console organisation account.

Backend: 208 passed. App: 28 passed. AI service: 56 passed. Scene engine: 15 passed.

### Learning lens
_Added 15 Dec 2026 in the review catch-up (see `leader-tracker.md`)._
- Built: pressure-free invites; 4 GB budgets; Gate 2 journey with demo content.
- Open: Gate 2 needs real content and the Play Store internal track.
