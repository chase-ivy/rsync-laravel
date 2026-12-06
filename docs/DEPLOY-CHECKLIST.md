# Deploy checklist (Render + Supabase)

Before anything: take a Supabase backup. `php artisan migrate --force` runs on each deploy (docker/start.sh) and applies every migration your database has not run yet, including the ones from earlier updates (repair photos, bills, team features, privacy, contracts and checklists). All of them only add tables/columns, except the one-time landlord approval described below.


### Environment variables to add or check (Render)
- `PRIVACY_CONTACT_EMAIL`: a real mailbox. The default is `privacy@rsync.app`.
- `SESSION_SECURE_COOKIE=true` and `SESSION_ENCRYPT=true`, as in `render.yaml`. Everyone is logged out once.
- `APP_ENV=production` and `APP_DEBUG=false`. A critical log line appears if debug is on. HSTS is sent only in production.
- The Supabase photo URL (`config('services.photos.supabase_url')`) must be set. Otherwise the CSP `img-src` blocks room photos.
- `BILLS_CRON_TOKEN`: needed for `POST /cron/bills`, which now also runs the retention purge.
- `PRIVACY_NOTICE_VERSION`, if it is used for `consent_version`. Check `config/privacy.php`.
- Rebuild the Docker image: the Dockerfile now installs `gd` (jpeg/webp) and `exif`. Without gd, the EXIF stripping is silently skipped.

### Migrations that will run (in order)
1. `2026_12_06_100000_add_privacy_and_security_fields`:
   - new columns on users, password_resets and tenants
   - new `account_deletion_requests` table (RLS on)
2. `2026_12_06_100100_approve_landlords_already_listing`: a **data change**, see D1.
3. `2026_12_07_100000_add_phase_b_contract_consents_and_move_in_checklists`:
   - tenants acceptance columns
   - 3 checklist tables (RLS on)

All three are additive and guarded, and they were tested on Postgres 16 (run twice, roll back, run again). Take a Supabase backup first anyway.

### Manual checks after deploy
1. Admin > Verifications, "Approved before document checks": review each landlord and take back approvals that look fake (D1).
2. Open home, `/rooms` and a room page logged out:
   - photos load (CSP img-src)
   - no CSP errors in the browser console
   - response headers present (`curl -I`)
3. Sign up a test tenant: the consent checkbox is required, and `consented_at` is saved.
4. Forgot password with a real email: the code arrives (Brevo), the 6th wrong code is refused, the reset works and other sessions log out.
5. Tenant: upload a repair photo from a phone, download it as the landlord, and check that it has no EXIF GPS data (shows gd works in the image).
6. Run `POST /cron/bills` once with the token: the JSON has `removed` and `contracts_ended`, and no errors in the log.
7. Account, Your data: download the JSON as a tenant and as a landlord, and check that it holds only their own records.
8. Old admin URLs (`/admin/finance`, `/admin/tenants`, `/admin/maintenance`) return 404, and `/contracts/1` gives the admin 403.
9. Rate limit: the 11th login POST in one minute is refused (429). Run this from a test IP, not the office one.


### Also add (bills daily job)
- `BILLS_CRON_TOKEN` plus a free daily job on cron-job.org: POST `https://<your-app>.onrender.com/cron/bills` with header `Authorization: Bearer <token>` at 8:00 AM Manila (00:00 UTC). See docs/BILLS.md.
