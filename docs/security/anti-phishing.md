# Anti-phishing: messages, email and look-alike domains (Sprint 26B)

People pretend to be MVA to steal accounts (by asking for the sign-in code) and money (fake fees, scholarships and "rank guarantees"). This page lists what MVA does about it and what HQ sets up after deployment.

## In the product
- **Every sign-in code message** says MVA never asks for it. Register the templates with exactly these words (below).
- **Stay safe:** a one-time card on Today, a screen under Me → Stay safe (English and Kannada), the page `/stay-safe` on the website (linked in the footer), and one line in the night tip on the first Sunday of every month.
- **Staff sign in with passkeys** (Settings → Passkeys), which a fake sign-in page cannot capture. HQ can require them for HQ admins (HQ → Security).
- **Payments** only through Razorpay inside the app or on MVA's own domain. Payment links are signed, expire in 7 days and work for one student only.
- **The human check (Turnstile)** on website forms keeps bots from using MVA's own forms to send messages.

## Message templates to register
**WhatsApp (Meta), authentication template `mva_otp`:**
- category Authentication, with "copy code" button
- tick "Add security recommendation"; Meta adds "For your security, do not share this code."
- code expiry 5 minutes

**SMS (DLT, sender `MAYURA`), Service Implicit:**
> {#var#} is your MVA sign-in code. MVA never asks for this code: do not share it with anyone. Valid 5 minutes. -MAYURA

Register the template ID in HQ → Integrations → SMS.

**WhatsApp (Meta), utility template `mva_payout_details_changed` (Sprint 26C):**
> The payout details for {{1}} on Mayura Virtual Academy were changed to the {{2}}. For your safety, payouts wait {{3}} hours after any change. If you did not make this change, reply to this message or write to HQ straight away.

**WhatsApp business profile:**
- apply for the verified business badge (Meta Verified for Business) once the number is live
- set the display name to "Mayura Virtual Academy", with a description that links to `/stay-safe`

## Email domain (set at the DNS host after deployment)
| Record | Value | Why |
| --- | --- | --- |
| SPF (TXT on the domain) | `v=spf1 include:<your mail provider> -all` | Only your mail provider may send as @mayuravirtualacademy.in |
| DKIM | The key your mail provider gives you | Mail is signed, so changes and fakes are detectable |
| DMARC (TXT on `_dmarc`) | Start with `v=DMARC1; p=quarantine; rua=mailto:dmarc@mayuravirtualacademy.in; adkim=s; aspf=s`. After 4 clean weeks, move to `p=reject` | Mail providers send fakes of your domain to spam, then refuse them |
| MTA-STS and TLS-RPT | Optional | Mail to you is always encrypted |
| CAA | `0 issue "letsencrypt.org"` (or your certificate provider) | Only your provider may issue certificates for the domain |

Also:
- turn on registrar lock and two-step sign-in at the domain registrar, the DNS host and the email provider
- use passkeys there too where offered

## Look-alike domains
A scheduled GitHub workflow (`.github/workflows/lookalike-domains.yml`) runs every Monday:
1. It checks registered domains that look like ours (typos, swapped letters, other endings such as `.co.in` and `.online`) with dnstwist.
2. It fails, which makes GitHub email the repository owner, when a new one appears that is not listed in `docs/security/known-domains.txt`.

Set the repository variable `MVA_DOMAIN` (Settings → Secrets and variables → Actions → Variables) to switch it on.

When it flags one:
1. Check whether the domain is live and imitating MVA.
2. If it is, report it to the registrar's abuse contact and to CERT-In (incident@cert-in.org.in).
3. Add a warning to `/stay-safe`.
4. Once handled, add the domain to `known-domains.txt`.

## What staff never do
- Never ask a student or parent for a code, a password, a bank PIN or a payment to a personal account.
- Never send a payment link by hand. Students pay in the app or through the signed link MVA sends.
- Never sign in to HQ from a link in an email; type the address or use a bookmark.
