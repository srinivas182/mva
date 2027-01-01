# Release runbook: v1.0 and every release after (Sprint 25E)

MVA runs as Docker containers: `web`, `worker`, `worker-media`, `scheduler` and `ai-media`. The
first four use one image (`backend/Dockerfile.prod`), with PostgreSQL 17 and Redis as managed
services in an Indian region. Lessons, videos and 3D models are served by the CDN and video host.

## 1. First deployment
1. **Accounts:** go through `docs/setup/accounts-checklist.md` (hosting, database, Redis, S3 in Mumbai, WhatsApp, SMS DLT, Razorpay, Firebase, Sentry, video host).
2. **Servers:** size them from `docs/ops/load-test.md` (year 1: 2 × 2 vCPU behind a load balancer, managed PostgreSQL 2 vCPU / 4 GB).
3. **Environment:** copy `backend/.env.example` to `backend/.env` and set:
   - `APP_KEY` (generate once and keep it in the password manager; encrypted keys cannot be read without it)
   - `APP_URL`, `DB_*`, `REDIS_*`, `BACKUP_DISK`
   - `MVA_GRIEVANCE_CONTACT`, `REQUIRE_TWO_FACTOR=true`
   - `SESSION_SECURE_COOKIE=true`, `APP_ENV=production`, `APP_DEBUG=false`
   - `BACKUP_KEY` (`php artisan mva:backup-key`, kept in the password manager), plus `BACKUP_OFFSITE_DISK=offsite` and the `OFFSITE_*` bucket settings (Sprint 26D; see `docs/setup/backup-and-restore.md`)
4. **Build:**
   `docker build -f backend/Dockerfile.prod -t mva-backend:1.0.0 .`
   `docker build -f services/ai-media/Dockerfile -t mva-ai-media:1.0.0 .`
5. **Database:** `docker compose -f docker-compose.prod.yml run --rm web php artisan migrate --force`, then `php artisan db:seed --force` (exams, admission events, scholarships; never the demo seeders in production).
6. **Start:** `docker compose -f docker-compose.prod.yml up -d`. Check `GET /api/v1/health` returns `"status":"ok","version":"1.0.0"`.
7. **First HQ account:** `php artisan mva:portal-user <email> hq_admin --name="…"` prints a one-time password; sign in, change it and set up two-step sign-in.
8. **HQ → Integrations:** enter every key there, never in chat or `.env`. Keys are stored encrypted and never shown again: AI, voice (Sarvam first, in HQ → Voice), WhatsApp, SMS, Razorpay, RazorpayX, Firebase, Sentry DSN, video host.
9. **WhatsApp templates:** register them with Meta, including `mva_account_retention` and `mva_breach_notice` (25C).
10. **Student app:** set `apiBaseUrl` for production, then
    `npx eas-cli@latest build --platform android --profile production` and
    `npx eas-cli@latest submit --platform android` (internal track first).
11. **Web app:** `npx expo export --platform web` and serve `dist/` behind the same security headers as the portals. Its Content-Security-Policy must allow `https://challenges.cloudflare.com` in `script-src` and `frame-src` for the human check (Sprint 26A).
13. **HQ behind Cloudflare Access (free for up to 50 people):**
    - Zero Trust → Access → Applications → Self-hosted.
    - Paths `/hq*`, `/review*`, `/contribute*`, `/partner*`, `/faculty*`, `/mentor*`, `/counsellor*` and `/login`.
    - Policy: allow only the team's email addresses, signing in with a one-time PIN or Google.
    - This keeps the staff sign-in page itself hidden from the internet. Leave the student API (`/api/*`), the website, `/pay*` and the signed parent links outside it.
15. **Upload scanner:** the `clamav` service starts with the others and downloads its signatures on first start (allow 10 minutes). Uploads wait until it answers, so check HQ → System health → Upload scanner is green before opening to students. Give the server about 1.5 GB more memory for it.
14. **Anti-phishing:** register the code templates with the wording in `docs/security/anti-phishing.md`. Set SPF, DKIM, DMARC and CAA. Set the `MVA_DOMAIN` variable for the look-alike domain watch.
12. **Security (Sprint 26):** connect Cloudflare Turnstile and Google Play Integrity in HQ → Integrations (both free). Once the Play build with the app check is live, switch "Require the genuine Android app" on in HQ → Security.

## 2. Every release
1. All sub-sprints merged with CI green.
2. On staging: re-run the load tests (`tests/load`) and `php artisan mva:profile`, then walk through the changed screens.
3. Back up: `php artisan mva:backup`. The nightly job runs too, but take one just before.
4. Build the images tagged with the version and set `MVA_VERSION`.
5. **Migrate first:** `docker compose -f docker-compose.prod.yml run --rm web php artisan migrate --force`. Migrations are written to work with the previous code still running.
6. **Restart:** `docker compose -f docker-compose.prod.yml up -d`. Workers finish their current job (`--max-time`), then restart on the new code.
7. **Check:** health shows the new version, HQ → System health is green, and the Sentry error rate stays flat for 30 minutes.

## 3. Rolling back
- **Code:** set `MVA_VERSION` to the previous tag and run `up -d`.
- **Database:** only if a migration damaged data. Restore by `docs/setup/backup-and-restore.md` (managed point-in-time first), then run the previous code.
- **App:** EAS update channel back to the previous update; store builds stay as they are.

## 4. Monitoring and alerts
- **Uptime:** monitor `/api/v1/health` every minute from outside India and inside; alert on 2 failures.
- **Errors:** Sentry for the API, portals and app crashes (no personal data in reports, Sprint 15A).
- **HQ → System health:** queues, failed jobs, backups and the restore drill, disk, video host balance and the cost card.
- **Morning tips:** check at 06:45 IST that the tip run finished, using the scheduler log and HQ → Tips sent today.

## 5. After v1.0: expert accounts (agreed 25 Dec 2026)
1. Add each subject expert to the portal: `php artisan mva:portal-user <email> subject_expert --name="…" --subjects=physics` (one or more `--subjects`). They sign in with the one-time password and set up two-step sign-in.
2. Each expert also signs in to the **student app** on their own phone number. HQ → Question quality → Expert learners adds that phone, which shows "Looks right" next to "Report a problem". The expert then studies the whole journey as a learner: sign-in, starting check, lessons, practice up to L7, tests and mocks, Ask Mayura and wellbeing. They use "Looks right" and "Report a problem".
3. HQ switches on "expert approval before publishing" (HQ → Student reports) while experts review. Content that fails a check always waits for HQ.
4. Their reports and the walkthrough scores go into the pilot plan (HQ → Outcomes and pilots).
