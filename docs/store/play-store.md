# Google Play: listing, Data safety and release checklist (Sprint 8E)

Everything Google Play asks for, ready to paste into Play Console. The answers match the privacy notice
version `2026-12-v2` (`/privacy`). If the privacy notice changes, change the Data safety answers too.

## Store listing

| Field | Text |
|---|---|
| App name (30) | Mayura Virtual Academy |
| Short description (80) | NEET and JEE practice that adapts to you, with AI teachers, on any phone. |
| Category | Education |
| Tags | Education, Exam preparation, Science |
| Contact email | hello@mayuravirtualacademy.in |
| Website | https://mayuravirtualacademy.in |
| Privacy policy | https://mayuravirtualacademy.in/privacy |
| Account deletion | https://mayuravirtualacademy.in/delete-account |

### Full description (4000)

From your village to your dream college.

Mayura Virtual Academy helps Class 11 and 12 students prepare for NEET UG, JEE Main and JEE Advanced.
Pick NEET, JEE or both. It works on ordinary phones and slow networks, and lessons can be downloaded
to study without data.

What you get
• A study plan for every day, built from a short first test and adjusted as you go.
• Short animated lessons from AI teachers named after India's first scientists: Kanad (Physics),
  Nagarjuna (Chemistry), Sushruta (Biology) and Bhaskara (Maths).
• Practice that gets tougher as you get answers right, covering every type of question the exam asks,
  with the traps students fall into explained.
• Full mock tests in the real exam pattern, with marking and time per question.
• Past papers, solved step by step.
• Ask Mayura: type, speak or take a photo of a doubt and get a worked answer.
• A mistakes notebook and flashcards so you do not repeat the same error.
• Morning and night tips from Gargi, your AI coach, and a cheer when a day goes badly.
• A weekly summary for your parent on WhatsApp (effort only; marks only if you choose).

Made for students, not for ranking them: no leaderboards, no pressure messages, no advertising.

Try it free for 7 days. Plans are priced in rupees with GST invoices.

The AI teachers are AI, named in honour of the scholars; they are not the scholars.
Demo content is marked as demo until each chapter is published.

### Graphics

| Asset | File |
|---|---|
| App icon 512×512 | `apps/student/assets/icon.png` (export at 512) |
| Feature graphic 1024×500 | `docs/store/feature-graphic-1024x500.png` |
| Phone screenshots 1080×1920 | `docs/store/screenshots/01-welcome … 06-tips` (6) |

Before production, retake the screenshots with real (non-demo) chapters; the "Demo" badges are honest for the
beta but should not appear on the public listing.

## Content rating (IARC questionnaire)

Category: Reference, News or Educational. No violence, sexual content, language, controlled substances,
gambling or horror. Users interact: **yes, with AI only** (Ask Mayura); no user-to-user chat, no sharing of
location. Digital purchases: **yes**. Expected rating: Everyone / 3+ (PEGI 3, IARC 3+).

## Target audience and content

- Target age groups: **16–17** and **18 and over** (decided at the Sprint 8 start). No group under 13 is
  declared, so the Families programme does not apply, but the app still behaves as one for teens: no ads, no
  advertising SDKs, no third-party analytics identifiers, and a parent's consent before a student under 18
  starts (DPDP Rules, verifiable parental consent). Class 9–10 early starters are not targeted at launch.
- Ads: **No**.
- Government app: No. Financial features: No (payments for our own plans only).
- Health app: No. Wellbeing chats are study-stress support, not medical; the app does not claim to treat.
- News app: No.

## Data safety

Encryption in transit: **Yes** (HTTPS only; the app refuses non-https servers in release builds).
Users can request deletion: **Yes** (in the app: Me → Delete my account; on the web: `/delete-account`).
Data shared with third parties: **No** for sharing in Google's sense. Service providers that process data
for us (Razorpay, WhatsApp and SMS providers, the AI provider, cloud hosting) are "processing on behalf of the
developer", which Google does not count as sharing.

| Data type (Play category) | Collected | Optional? | Purposes |
|---|---|---|---|
| Personal info → Name | Yes | Required | App functionality, Account management |
| Personal info → Phone number | Yes | Required | Account management (sign-in), App functionality |
| Personal info → Other info (month and year of birth; parent's name and number for under-18s) | Yes | Required | App functionality, Account management (consent) |
| Personal info → Address (state only, for GST) | Yes | Optional (only when paying) | App functionality |
| Financial info → Purchase history | Yes | Optional (only when paying) | App functionality, Account management |
| Photos | Yes | Optional (only photos the student sends to Ask Mayura) | App functionality |
| Audio | **No** — speech is turned into text on the phone; no recording leaves it | — | — |
| App activity → App interactions, other user-generated content (answers, notes, questions to Ask Mayura) | Yes | Required | App functionality, Personalisation |
| App info and performance → Crash logs, diagnostics (frame rate step-down) | Yes | Required | App functionality, Analytics (own, first-party) |
| Device or other IDs (random install ID for one-active-phone rule; push token) | Yes | Required (push token optional) | App functionality, Fraud prevention and security |
| Location, contacts, calendar, messages, files, web history, health, email | **No** | — | — |

Card and UPI details are entered on Razorpay's page and never reach MVA, so "Financial info → Payment info" is **No**.

Permissions the release build asks for: INTERNET, CAMERA (Ask Mayura photo), RECORD_AUDIO (speak a question;
transcribed on the phone), POST_NOTIFICATIONS (tips), VIBRATE. Storage, media, overlay and media-location
permissions are blocked in `app.json`.

## App access (for Google's reviewers)

The app signs in with a one-time code by WhatsApp or SMS, which reviewers cannot receive. While a review is
open, set on the server:

```
STORE_REVIEW_PHONE=<a dedicated number that belongs to no real person>
STORE_REVIEW_CODE=<six digits>
```

and give both in Play Console → App content → App access. No message is sent to that number; its code is the
fixed one. Remove both settings when the review closes. It is off whenever either is empty or the code is not
six digits (tested in `AccountDeletionTest`).

## Release checklist (internal testing track)

Company and accounts (Srini)
- [ ] D-U-N-S number for MCSpoorthi IT Solutions Pvt Ltd (free, about 5–10 working days).
- [ ] Google Play Console **organisation** account in the company name (one-time US$25), verified with D-U-N-S.
- [ ] Expo account and EAS project for `apps/student`; note the project ID (needed for push notifications).
- [ ] **Decide how plans are bought in the Android app** (Sprint 9 start review). Google Play's Payments policy
      requires Play billing for digital content bought inside a Play app, and the app may not link to a web
      checkout or tell students to buy elsewhere. In India, developers may offer their own billing (Razorpay)
      **alongside** Play billing through the user choice billing APIs; Google's fee is then 4% lower on those
      purchases and the transactions are reported to Google within 24 hours. Options:
      1. Play billing only (simplest; Google's fee on every app purchase).
      2. Play billing + Razorpay through user choice billing (students pick; more work).
      3. No buying in the app; plans bought on the website, and the app only shows the plan and codes.
      Until then store builds are built with `IN_APP_PAYMENTS=off` (the default outside development): the Plans
      screen shows no prices or Pay button and does not mention the website. Codes and invites still work.
      The website (`/plans` on the web app) keeps Razorpay checkout.

Build (developer)
- [ ] `eas env:create --name API_BASE_URL --value https://api.mayuravirtualacademy.in --environment production`
      (and staging). The build stops if it is missing or not https.
- [ ] `eas build -p android --profile production` (AAB); Google Play app signing on (Google holds the app key;
      we keep the upload key in EAS).
- [ ] Upload to the **internal testing** track; add up to 100 testers (team, a few students and parents).
- [ ] Read the pre-launch report (crashes, accessibility, screenshots on Google's test phones).

On a real 4 GB Android phone (budgets in `packages/shared/src/budgets.ts`)
- [ ] Download size under 40 MB; cold start under 3 s.
- [ ] Sign-in by WhatsApp and SMS; one-active-phone switch.
- [ ] A lesson plays smoothly; Light mode steps down on its own when frames are slow.
- [ ] Offline: download a chapter, turn data off, study, turn data on and it syncs.
- [ ] Tips notifications arrive in the morning and at night.
- [ ] Ask Mayura: typed, spoken and photo doubts.
- [ ] Payment in Razorpay test mode, invoice issued, invite reward applied.
- [ ] Delete my account works and the number can sign up again.

Server (after deployment, in HQ → Integrations; never in chat)
- [ ] Razorpay keys and webhook secret, WhatsApp templates and secrets, SMS provider, AI provider keys.
- [ ] GSTIN and registered address on invoices.
- [ ] `STUDENT_WEB_ORIGINS`, gzip and caching on the web server, daily backups.
- [ ] Refund policy confirmed by Srini; privacy, terms and refunds reviewed by a lawyer (Sprint 25).
