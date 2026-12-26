# Security audit before v1.0 (Sprint 25B, 27 Dec 2026)

Done against OWASP ASVS 4 level 2 (web and API) and MASVS 2 (the app). The running checklist is
`docs/security/checklist.md`; this page records what the audit found and what was done about it.

## Findings and what was done
| # | Finding | Risk | Done |
| --- | --- | --- | --- |
| 1 | The portals' own npm lock file (`backend/`) was not checked by CI. It held three critical and eight high advisories in build tools (Vite, Rollup, PostCSS, form-data, axios and others) | High: build tools run on the build server, and some ship code in the portal bundle | Updated (`npm audit fix`, no breaking changes; the portal build, types and lint pass). CI now audits both lock files (`scripts/check_audit.py`) |
| 2 | Student API tokens never expired | Medium: a lost phone stayed signed in | Phone sign-ins expire after 180 days (tested). Shared tablets (30 days) and lab computers (3 hours) already expired |
| 3 | No single test held role separation across the portals | Medium: a future route could slip | `Security/RoleAccessTest`: each role opens only its own portal; a student cannot open another student's practice or test; staff cannot use the student API (staff accounts cannot even hold API tokens) |
| 4 | `react-native-svg` pulls `css-select` and `domutils` with a high advisory (regular-expression slowdown when parsing hostile SVG) | Low: the app draws only MVA's own SVGs, never user SVG | Accepted in `audit-allowlist.json` with a review date; the "fix" npm offers is a downgrade that would break the app |
| 5 | One request read HQ settings up to 139 times | Availability under load (found by 25A) | Cached for 10 seconds per process, cleared on change |

## Controls confirmed (unchanged)
- **Staff sign-in:** two-step codes for staff, HQ-only accounts and password rules.
- **Student sign-in:** codes with attempt limits, plus device binding.
- **Requests and pages:** rate limits on every write, security headers with a script nonce, CSRF, and escaped output.
- **Files:** SVG cleaning, private uploads, and signed short-lived file links.
- **Money:** Razorpay signatures and HMAC-checked webhooks.
- **Secrets and data:** keys encrypted and never shown again, an audit log of staff changes without secrets, AES-GCM for downloaded lessons, and wellbeing data kept from lecturers, partners and parents.

## Before scale (Srini's decision; costs money)
- **An outside penetration test** of the API, portals and the Android build by a CERT-In empanelled auditor. It is recommended before opening beyond the pilot colleges; the checklist marks what it should check.
- **A web application firewall** at the host (Cloudflare or the cloud provider's), with the rate limits above as the second line.
