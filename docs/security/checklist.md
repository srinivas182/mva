# Security checklist (Sprint 8C, 14 Dec 2026)

Measured against OWASP ASVS 4 level 2 (web and API) and OWASP MASVS 2 (the Android and iPhone app). Each line says where MVA stands and where it is enforced. Kept up to date every sprint; the outside penetration test before launch (Sprint 25) checks it independently.

Status: ✅ done · 🟡 partly, with what is left · ⏳ planned (sprint)

## Sign-in and sessions (ASVS V2, V3)
| Requirement | Status | Where |
| --- | --- | --- |
| Staff (HQ, experts) use two-step sign-in: authenticator code after the password | ✅ Required in production (`REQUIRE_TWO_FACTOR`); a code works once; 8 hashed recovery codes, each usable once | `Services/Security/TwoFactor`, `RequireTwoFactor` |
| Staff accounts only from HQ; no public sign-up | ✅ HQ → Team gives a one-time set-password link (60 minutes); public registration is off outside local development | `Hq/TeamController`, `mva.open_registration` |
| Removing a person signs them out everywhere | ✅ | `TeamController::destroy` |
| Password rules | ✅ 10+ characters with letters and numbers, never a leaked password (checked in production) | `AppServiceProvider` |
| Phishing-proof staff sign-in (Sprint 26B) | ✅ Passkeys (WebAuthn) in Settings → Passkeys; HQ can require them for HQ admins | `Services/Security/Passkeys` |
| Guessing spread over many networks (Sprint 26A) | ✅ 10 wrong passwords in 15 minutes lock the account for 15 minutes, with emails to the owner and HQ; a new-browser sign-in emails the person | `StaffSignIns` |
| OTP pumping (Sprint 26A) | ✅ per-network and nationwide code limits, Turnstile on the web, Play Integrity on Android; alerts in HQ → Security | `SignInGuard`, `BotCheck` |
| Sign-in attempts limited | ✅ password 5 a minute per email and IP; two-step 5 a minute; student codes by number and IP | `LoginRequest`, routes |
| Students sign in with a WhatsApp or SMS code, never a password | ✅ codes expire, attempts are counted, devices are bound | `OtpService`, `DeviceService` |
| Session cookies are HTTP-only, SameSite=Lax, HTTPS-only in production | ✅ | `config/session.php` |
| Student API tokens | ✅ Kept in the phone's secure storage; revoked on sign-out, device switch and consent withdrawal. Phone sign-ins expire after 180 days, shared tablets after 30, lab computers after 3 hours (Sprints 23F, 25B) | `Sanctum`, `DeviceService`, `SharedDevices` |

## Access control (ASVS V4)
| Requirement | Status | Where |
| --- | --- | --- |
| Every HQ page checks the role; experts see only review pages | ✅ `can:manage-content`, `can:review-content` on every group | `routes/content.php` |
| A student sees only their own records (doubts, photos, tests, invoices, payments) | ✅ checked in every controller; tested | Feature tests |
| Wellbeing messages never reach lecturers, partners or parents | ✅ kept private; parent bot never sends them; photos deleted | `Doubts`, `AskMayura`, `ParentBot` |
| Each portal admits only its own role; a student cannot open another student's practice or test; staff sessions cannot use the student API (Sprint 25B) | ✅ tested | `Security/RoleAccessTest` |
| Signed, short-lived links for files the app cannot send a token with | ✅ 3D models, checkout (30 minutes), invoices (10 minutes) | `URL::temporarySignedRoute` |

## Input, output and files (ASVS V5, V12)
| Requirement | Status | Where |
| --- | --- | --- |
| All input validated on the server | ✅ Laravel validation on every endpoint | Controllers |
| Output escaped; no raw HTML from users | ✅ Blade escapes; page builder text is plain; links limited to https, paths, mailto and tel | `Site/Blocks` |
| SVG illustrations cleaned | ✅ only drawing elements; no scripts, handlers, links, external references or entities | `Site/Svg` |
| Uploads: type, size and random names; private where personal | ✅ question photos private; website pictures public with random names | `AskMayura`, `SiteBuilderController` |
| Uploads scanned for malware (Sprint 26C) | ✅ ClamAV scan of every upload before any controller; infected refused, scanner down means wait (fail closed) | `ScanUploads`, `MalwareScanner` |
| Database queries parameterised | ✅ Eloquent and the query builder only | — |

## Payments and money (ASVS V11)
| Requirement | Status | Where |
| --- | --- | --- |
| A payment counts only with Razorpay's signature; webhooks are HMAC-checked and safe to receive twice | ✅ | `Billing/Checkout`, `Billing/Webhooks` |
| Card and UPI details never touch MVA | ✅ hosted Razorpay checkout | `billing/checkout.blade.php` |
| Commission and cashback never above the margin floor | ✅ | `Billing/Referrals`, `Hq/ReferralController` |
| Partner payout details encrypted | ✅ PAN, bank account and UPI ID encrypted; shown masked to the partner; cheque images on the private disk, HQ only | `Partner` model, `Kyc` |
| Partner sign-ins | ✅ same two-step sign-in as staff; owner and staff roles (staff never see money); partner terms accepted per version | `EnsurePartner`, gates `partner`, `partner-money` |
| Partner payouts | ✅ bank check (penny drop) or HQ document check before any payout; two HQ approvals above ₹1 lakh; RazorpayX webhooks HMAC-checked; idempotent payout references | `Payouts`, `RazorpayX` |
| Payout details changed (Sprint 26C) | ✅ 48-hour wait, WhatsApp and email to the partner, HQ alert; checked again when paying | `Kyc`, `Payouts::holdReason` |
| Misuse | ✅ nightly checks; automatic earnings holds only for clear cases; never cuts off students; every action in the audit log | `Misuse` |
| Website payment links | ✅ signed, 7 days, for one student only; first name only on the page | `PayPlansController` |

## Secrets and data (ASVS V6, V8, V9)
| Requirement | Status | Where |
| --- | --- | --- |
| Outside-service keys entered in HQ, encrypted, never shown again, never in chat or Git | ✅ | `Integration` model |
| HTTPS everywhere; HSTS once served over HTTPS | ✅ (deployment: TLS at the load balancer) | `SecurityHeaders`, `ApiHeaders` |
| Personal API responses never cached | ✅ `no-store` for signed-in API calls | `ApiHeaders` |
| Backups encrypted, with a restore test | ✅ Sprint 26D: own key (XChaCha20-Poly1305), off-site copy with Object Lock, the weekly drill decrypts | `Backups`, `BackupCrypto` |
| Server hardening | ✅ Sprint 26D: non-root, read-only file system, no capabilities, no-new-privileges, no composer in the image; checked in CI | `Dockerfile.prod`, `docker-compose.prod.yml` |
| Secrets and insecure code in CI | ✅ Sprint 26D: gitleaks (whole history) and Semgrep (`.semgrep/mva.yml`) | CI `code-scan` |
| AI guardrails (OWASP LLM Top 10) | ✅ Sprint 26D: instruction-override refused, personal data removed, links filtered, no help in scored tests, daily spend cap | `AiGuard` |

## Browser protections (ASVS V14)
| Requirement | Status | Where |
| --- | --- | --- |
| Content Security Policy | ✅ scripts only from MVA (one-time nonce on every inline script) and Razorpay; no `eval` (WebAssembly only, for 3D decoders); `object-src 'none'`; no framing by other sites | `SecurityHeaders` |
| Other headers | ✅ nosniff, X-Frame-Options, Referrer-Policy, Permissions-Policy (no camera, microphone or location on the website), COOP | `SecurityHeaders` |
| Student web app headers | ⏳ the same policy set at the web host when deploying | deployment |

## Logging (ASVS V7)
| Requirement | Status | Where |
| --- | --- | --- |
| Every staff change recorded: who, what, when, from where | ✅ route, records touched, field names; secret and personal values replaced by "(changed)"; refused changes not recorded | `AuditStaffChanges`, HQ → Audit log |
| Sign-ins, two-step events, device switches, consent events recorded | ✅ | `AuditLog::record` |
| The log cannot be edited or deleted in the app | ✅ append-only, no update or delete routes | — |

## Dependencies (ASVS V14.2)
| Requirement | Status | Where |
| --- | --- | --- |
| Known holes fail the build | ✅ CI `dependencies` job: `composer audit`, `npm audit --omit=dev --audit-level=high`, `pip-audit` | `.github/workflows/ci.yml` |
| Today | ✅ PHP 0, Python 0, npm 0 high (6 moderate inside Expo's tooling, watched) | — |

## The app on the phone (MASVS)
| Requirement | Status | Where |
| --- | --- | --- |
| STORAGE: the token in the Android Keystore or iOS Keychain; offline packs encrypted | ✅ | `lib/storage.ts`, offline packs |
| CRYPTO: platform crypto only | ✅ | `expo-crypto` |
| AUTH: answers never reach the phone before the student answers | ✅ for tests and the starting check. Offline practice packs carry answers so practice works without data; they are encrypted on the phone and only for chapters the student opens | Practice and test APIs |
| NETWORK: HTTPS only | ✅ Android cleartext off in release builds (check in the EAS build) | `app.json` |
| PLATFORM: screen capture blocked during lessons and tests | ✅ | `components/lesson/Protect.tsx` |
| RESILIENCE: rooted phones are not blocked (rural students often use older phones); content protection relies on the server | ✅ by decision | — |
| PRIVACY: no ads, no trackers, Play target audience 16–17 and 18+ | ✅ | 8E |
| PRIVACY: account deletion in the app and on the web; learning data erased, legal records kept without identity | ✅ | `AccountDeletion`, `/delete-account` |
| PLATFORM: only the permissions the app uses (camera, microphone, notifications); storage, media and overlay blocked | ✅ | `app.json` |
| Store reviewers' sign-in: one dedicated number, fixed code, off unless both settings are present; no message sent | ✅ | `OtpService::isReviewPhone` |

## Still to do
- Outside penetration test before launch (Sprint 25).
- Expiry and rotation policy for student API tokens, reviewed with the pen test.
- Backups (encrypted, with a tested restore), web host headers for the student web app, and TLS: at deployment.
