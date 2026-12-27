# Sprint 26 — Security hardening: OTP pumping, phishing-proof staff sign-in, malware scanning, payout fraud, hardened servers, AI guardrails

Status: **done** (end review posted 27 Dec 2026 after the last merge). Asked for by Srini on 27 Dec 2026 ("security cannot be compromised…"), and he approved items 1–10 the same day ("Yes proceed and complete it"). Everything here is free to run apart from small backup-storage costs. The outside penetration test still needs his yes because it costs money.

## Start-of-sprint review

### Requirement
Make MVA as hard to attack as we can before launch, and limit the damage if an attack succeeds. That covers phishing, brute-force sign-in, SQL injection and every other common attack, plus misuse by people.

The 25B audit's controls stay in place: parameterised queries, rate limits, two-step staff sign-in, device binding, strict browser security rules, signed payments, an audit log, and dependency audits in CI. This sprint closes the ten gaps found on 27 Dec 2026.

### What the leaders do (checked 27 Dec 2026)
- **Indian edtech breaches** have exposed student records at scale. Unacademy (2020) is reported at about 22 million accounts, and Vedantu (2021) at hundreds of thousands. Leaders publish little about their controls after a breach.
- **OTP sign-in everywhere:** most apps sign students in with a code. Few say how they stop bots from requesting codes to premium numbers (SMS pumping). Large platforms have reported heavy losses from it.
- **Staff sign-in:** password plus SMS or authenticator code. Both can be phished through a fake sign-in page that relays the code.
- **Parents and students** get fake "fee due" and "scholarship" messages using coaching brands. Leaders mostly put out a warning after the fact.

### Their gaps
- No bot check before sending a code, so attackers can drive up SMS costs and pick numbers to target.
- Staff second factors can be phished.
- Uploads are stored without a malware scan.
- No hold after a change to payout bank details, which is the common way payouts get stolen.
- Servers run as root, backups can be deleted along with the database, and code is not scanned for secrets.
- AI tutors can be tricked into off-topic or unsafe answers and into running up costs.

### Our recommendations
| For whom | What we build |
| --- | --- |
| Everyone (MVA's SMS bill, students' numbers) | **26A Stop OTP pumping and password guessing.** Cloudflare Turnstile on web sign-in, website forms and partner applications. A check that app requests come from the genuine MVA app (Play Integrity, App Attest), switchable in HQ. Code limits per IP and nationwide per day, with an HQ alert when crossed. Staff accounts lock after repeated failures from any IP, with an alert on sign-in from a new device or place |
| HQ, experts, partners | **26B Phishing-proof sign-in.** Passkeys (WebAuthn: a fingerprint, face or security key) for staff, which a fake site cannot relay. A guide to putting `/hq` behind Cloudflare Access |
| Students and parents | **26B Anti-phishing.** Every code message says MVA never asks for it. A "Stay safe" card in the app and on the website (MVA's only domain and WhatsApp number; never pay through a link someone sends you). An email-domain setup guide (SPF, DKIM, DMARC) and look-alike domain watch |
| HQ | **26C Malware scanning.** Every upload (question photos, contributor files, KYC cheques, past papers, site images) is scanned with ClamAV before it is stored. Infected files are refused, and an unavailable scanner holds files rather than letting them through |
| Partners and MVA's money | **26C Payout bank-change hold.** Payouts stop for 48 hours after bank, UPI or PAN details change, with a WhatsApp and email alert to the partner and a line in the audit log |
| Everyone | **26D Hardened servers and recovery.** The container runs as a normal user with a read-only file system. Backups are encrypted and copied to a separate account where they can't be changed or deleted, with a monthly restore drill. CI scans for leaked secrets (gitleaks) and for insecure code (Semgrep) |
| Students | **26D AI guardrails.** Ask Mayura checks what goes in (attempts to override its instructions, personal data, abuse) and what comes out (off-topic, unsafe, or a full answer during a scored test). A daily AI spend cap per student, set in HQ |

### Learning lens
- **Safety never gets in the way of learning.** The bot check runs in the background, a passkey is one tap, and a held upload just says "checking". A student never loses practice to a security step.
- **Coach first stays intact:** the AI guardrails also enforce "what did you try?" and no help during a scored test.

### Learner promises
- **Adaptive toughness, cheering, morning and night tips:** unchanged. The "Stay safe" card shows once and is never a pressure message, and safety tips can join the night tip rotation once a month.

### Proposed sub-sprints
- **26A** Stop OTP pumping and password guessing
- **26B** Passkeys for staff, and anti-phishing for students and parents
- **26C** Malware scanning of uploads, and the payout bank-change hold
- **26D** Hardened image, immutable backups, CI secret and code scanning, AI guardrails
- **26E** End review, walkthrough of the changed screens, checklist update

## End-of-sprint review (27 Dec 2026)

### Requirements status
| Requirement and agreed addition | Status |
| --- | --- |
| 1. Stop OTP pumping | Built: 26A (#141). Per-network and nationwide limits, Turnstile on the web, Play Integrity on Android, alerts |
| 2. Phishing-proof staff sign-in | Built: 26B (#142). Passkeys (WebAuthn), tested end to end in Chrome with a virtual authenticator. HQ can require them; Cloudflare Access steps are in the runbook |
| 3. Anti-phishing for students and parents | Built: 26B. Code wording, the Stay safe card, screen, page and monthly tip, the email-domain guide and the look-alike domain watch |
| 4. Password guessing from many networks | Built: 26A. Account lock and new-browser alerts |
| 5. Malware in uploads | Built: 26C (#143). ClamAV scan of every upload, fail closed |
| 6. Payout fraud | Built: 26C. 48-hour safety wait and alerts. **Gap closed:** an approved run could have paid to details changed after approval |
| 7. Server runs as root | Built: 26D (#144). Non-root, read-only file system, no capabilities, checked in CI. **Gaps closed:** the image had no `pg_dump` (backups would have failed), and uploads would have been lost on redeploy |
| 8. Ransomware or a deleted database | Built: 26D. Encrypted backups, an Object Lock off-site copy, a drill that decrypts |
| 9. AI misuse | Built: 26D. `AiGuard`: no AI during scored tests (now server-enforced), a spend cap, override attempts refused, personal data removed, links filtered |
| 10. Code-level holes | Built: 26D. gitleaks (whole history clean) and Semgrep with 15 MVA rules in CI. One SQL statement was rewritten |
| Outside penetration test, web firewall | **Waiting** for Srini's yes (costs money). Cloudflare's free plan covers the DDoS layer |
| After deployment | Connect Turnstile and Play Integrity; set `BACKUP_KEY` and the off-site bucket; run ClamAV; register the template wording; set SPF, DKIM and DMARC; set `MVA_DOMAIN`; put staff pages behind Cloudflare Access; HQ admins add passkeys |

### Where MVA stands against the leaders
- **Leaders** have had breaches of millions of student records, publish little about their controls, and sign staff in with phishable codes.
- **MVA** now has published controls on HQ → Security, phishing-proof staff sign-in, OTP pumping limits, malware scanning, payout safety waits, a hardened server, undeletable encrypted backups, code scanning on every change and server-side AI guardrails.
- **No system is 100% safe.** These layers make attacks hard, catch them early and limit the damage. The outside penetration test remains the independent check before scale.

### Learning lens
- Security never takes learning away. The human check is quiet, a passkey is one tap, a guardrail reply is a calm note (not a red error) that points back to the topic, and an outage at Cloudflare or Google never locks a student out.
- Coach first is now enforced by the server during scored tests, and a student's own phone number or Aadhaar never reaches the AI provider.

### Learner promises
- Adaptive toughness, cheering, and morning and night tips are unchanged. The monthly safety line joins the night tip on the first Sunday; it is advice, never a pressure message.

### Gap scorecard
0–10: how well a rural student (and MVA) is protected.

| Gap | Leaders | MVA now | What MVA added |
| --- | --- | --- | --- |
| OTP pumping and code floods | 3 | 9 | Network and national limits, human and app checks, alerts |
| Phishable staff sign-in | 3 | 9 | Passkeys, Cloudflare Access steps |
| Students and parents phished | 3 | 8 | Code wording, Stay safe everywhere, DMARC, look-alike watch (verified badge after launch) |
| Malware in uploads | 3 | 9 | ClamAV before storing, fail closed |
| Payout theft by changed details | 4 | 9 | 48-hour wait, alerts, re-check at paying time |
| Servers, backups, ransomware | 4 | 9 | Non-root read-only image, encrypted off-site immutable backups, decrypting drill |
| AI misuse | 3 | 9 | `AiGuard` on MVA's side |
| **Average** | **3.3** | **8.9** | |

### Learner walkthrough
Walked on 27 Dec 2026: the student app's web build (390 × 844) as Ravi, and the staff portal (1280 × 900) as an HQ admin in Chrome, with a virtual passkey authenticator. Screenshots are in `docs/sprints/walkthroughs/sprint-26/`.

| Step | Learner | Before | What was wrong | Fix | After |
| --- | --- | --- | --- | --- | --- |
| Today: Stay safe card | Ravi | 9 | – | – | 9 |
| Stay safe screen | Ravi | 9 | – | – | 9 |
| Ask Mayura refuses an override attempt | Ravi | 7 | The refusal showed as a red error, which feels like a telling-off | Guardrail replies carry code `ai_guardrail` and show as a calm note (Ask Mayura and the lesson teacher) | 9 |
| Staff login | HQ admin | 7 | The passkey button sat below "Sign up", and "Sign in" was mixed with "Log in" | Passkey button right under Log in; "Log in with a passkey" everywhere | 9 |
| Settings → Passkeys (added in real Chrome, then used to log in) | HQ admin | 8 | "last used Not yet"; "Sign in" wording | "not used yet"; "Log in" wording | 9 |
| HQ → Security | HQ admin | 8 | "Requests blocked" counted a new-device alert as a block | Only refusals count (`SecurityEvents::BLOCKS`) | 9 |
| **Average** | | **8.0** | | | **9.0** |

### Tracker
`docs/sprints/leader-tracker.md`: Sprint 26 rows marked Built, and the running totals row.

## Sources
- OWASP ASVS 4.0.3 and MASVS 2; OWASP Top 10 for LLM applications (prompt injection).
- Cloudflare Turnstile, Google Play Integrity and Apple App Attest documentation; W3C WebAuthn Level 2.
- Public reports of the Unacademy (2020) and Vedantu (2021) breaches.

## Progress

### 26A — Stop OTP pumping and password guessing (done)
- **Before a sign-in code is sent** (`Services/Security/SignInGuard`):
  - **Per-network limits:** 60 an hour and 300 a day (a college lab shares one address).
  - **Nationwide daily ceiling:** 20,000, editable. HQ is emailed at 80%. Above the ceiling, only numbers already registered get codes, and new numbers see "New sign-ups are paused for a short while".
  - **Web:** a human check (Cloudflare Turnstile).
  - **Android:** a genuine-app check (Google Play Integrity, standard request). The request hash binds the token to this number and install. The check only asks "MVA from Play?": rooted and older phones still work. It is enforced only once HQ switches it on, so older app builds keep signing in until the new one is live.
  - **iPhone:** App Attest arrives with the iOS release; HQ can refuse unattested iPhones.
  - **If Cloudflare or Google can't be reached,** codes still go out and the limits still apply, so students are never locked out.
  - **Per number (unchanged):** 5 codes an hour and 10 a day, Indian mobile numbers only.
- **Staff sign-in:**
  - 10 wrong passwords for one account in 15 minutes, from any networks, lock it for 15 minutes; the owner and HQ are emailed.
  - A sign-in from a new browser emails the person, and HQ for HQ admins.
  - The human check is on staff sign-in, password reset and partner applications.
- **HQ → Security** (new):
  - every protection with its state and what to set up
  - the last 24 hours (codes sent, blocked, alerts)
  - limits and switches
  - 30 days of events
- **Alerts:** emailed to every HQ admin, at most one an hour per kind, and shown in HQ → System health.
- **HQ → Integrations:** new entries for "Human check (Cloudflare Turnstile)" and "Genuine app check (Google Play Integrity)", both free.
- **App:** the sign-in screen shows the Turnstile tick on the web and asks Play Integrity on Android (`@expo/app-integrity`). The website and portals allow `challenges.cloudflare.com` in their security rules.
- **Tests:** `Security/SignInProtectionTest` (10 tests) and a shared client test.

### 26B — Passkeys for staff, and anti-phishing for students and parents (done)
- **Passkeys:** Settings → Passkeys lets staff add a fingerprint, face, phone screen lock or security key, after confirming their password. The sign-in page gets "Sign in with a passkey" (WebAuthn, library `lbuchs/webauthn`). A passkey is bound to MVA's domain, so a look-alike page cannot ask for it or relay it. The tests show a fake site's answer, a cloned key (counter going back) and a replayed answer are all refused.
  - A passkey is both steps of sign-in, and it meets the two-step requirement.
  - An account with a passkey but no authenticator app cannot sign in with its password alone.
  - HQ → Security can require HQ admins to use their passkey; the protections list shows how many have one.
- **Anti-phishing:**
  - Every code message says "MVA never asks for this code: do not share it with anyone". The template wording to register is in `docs/security/anti-phishing.md`.
  - **Stay safe:** a one-time card on Today, a Me → Stay safe screen (English and Kannada), a `/stay-safe` website page linked from every footer, and a line in the night tip on the first Sunday of every month.
  - The advice: never share the code; real messages come only from the verified WhatsApp account and the MAYURA SMS sender; pay only in the app or on the website; and 1930 or cybercrime.gov.in if money was lost.
- **Domains and email:**
  - a guide to SPF, DKIM, DMARC (quarantine, then reject) and CAA
  - a weekly look-alike domain watch (dnstwist), switched on by the `MVA_DOMAIN` variable
  - the runbook steps for putting staff pages behind Cloudflare Access
- **Tests:** `Security/PasskeyTest` (a full WebAuthn registration and sign-in with a P-256 key) and `Security/AntiPhishingTest`.

### 26C — Malware scanning of uploads, and the payout safety wait (done)
- **Every upload is scanned with ClamAV before any controller sees it** (`ScanUploads` on the web and API groups, `MalwareScanner` speaking clamd's INSTREAM protocol). That covers question photos, OMR sheets, contributor files and figures, KYC documents, past papers, syllabus files, site pictures and 3D models.
  - **Infected file:** refused ("contains harmful software") and deleted from the temporary folder. HQ gets an alert with the signature name, never the file.
  - **Scanner down:** uploads wait ("paused for a few minutes"), so an unscanned file is never stored. Requests without files are untouched.
- **Setup:** `docker-compose.prod.yml` gains a `clamav` service (free, updates its signatures itself, about 1.5 GB of memory) and `docker/clamav/clamd.conf` (120 MB streams; scans inside PDFs, Office files and archives). HQ → System health and HQ → Security show whether the scanner answers.
- **Payout safety wait:** when a partner changes bank, UPI or PAN details (not on first entry):
  - payouts wait 48 hours (HQ → Security, 24–720)
  - the partner's owners are told by WhatsApp (template `mva_payout_details_changed`) and email
  - HQ is alerted
- **Gap closed:** payouts are now checked again at the moment of paying. Before, details changed after HQ approved a run could have sent that run's money to the new, unchecked account; the test shows it is now held.
- **Also fixed:** saving payout settings in HQ → Payouts no longer erases the safety-wait setting.
- **Tests:** `Security/MalwareScannerTest` (a stand-in clamd and the EICAR test file) and a new payout test in `Partners/PayoutsTest`.

### 26D — Hardened image, undeletable encrypted backups, CI scanning, AI guardrails (done)
- **Hardened production image:**
  - runs as `www-data`, not root
  - composer is removed from the final image
  - `pg_dump`/`pg_restore` 17 are installed. Before this, MVA's own nightly backup could not have run in production: the image had no `pg_dump`.
  - `docker-compose.prod.yml` makes the file system read-only, uses tmpfs for temporary files, drops all Linux capabilities and blocks privilege escalation
  - private uploads and logs now live in an `app-storage` volume; before, they would have been lost on every redeploy
  - CI checks the user, the absence of composer and the `pg_dump` version, and boots the image read-only with no capabilities
- **Backups:**
  - encrypted with their own key (`BACKUP_KEY`, XChaCha20-Poly1305 secretstream), so a cut-short or altered file never opens
  - copied to an off-site bucket in a separate account with Object Lock, which this server cannot delete
  - the weekly restore drill also decrypts, proving the key works
  - a failed off-site copy alerts HQ
  - new commands: `mva:backup-key`, `mva:backup-decrypt`
- **CI `code-scan` job:**
  - gitleaks over the whole git history: 300 commits, no leaks
  - Semgrep with MVA's own rules in `.semgrep/mva.yml`, 15 rules: raw SQL from variables, code execution, unserialize, weak hashes or random for secrets, mass assignment, CSRF off, TLS checks off, unescaped Blade, `dangerouslySetInnerHTML`, eval, tokens in localStorage, and Python `shell=True`, unsafe YAML and pickle
  - the first run found 8 findings: 5 were content hashes or reviewed safe HTML (marked with reasons), and one concatenated SQL update was rewritten with a binding
- **AI guardrails** (`AiGuard`, in Ask Mayura and the lesson teachers):
  - no AI help while a scored test or mock is running. This was only a prompt rule before; now the server enforces it.
  - a daily AI spend cap per student (₹10, HQ → Security; 0 turns it off)
  - attempts to override the teacher's instructions are refused before reaching the AI
  - phone numbers, emails, Aadhaar, PAN and UPI IDs are removed before a question leaves MVA, and they are not stored
  - answers lose links to sites other than MVA's or official exam bodies, and any contact details
  - an answer that talks about its own instructions is replaced and sent to an expert
- **Tests:** `Ops/BackupEncryptionTest` and `Security/AiGuardTest`.

### 26E — End review and walkthrough (done)
- Walked the changed screens and fixed every step below 9:
  - guardrail replies show as calm notes
  - passkey button placement and "Log in" wording
  - "not used yet"
  - "Requests blocked" counts only refusals

