# Update your Windows RSYNC clone

This update is based on GitHub `main` (`4692f75`) with local integration changes. It has **not** been pushed to GitHub or merged into `main`.

## Before updating

1. In your current PowerShell window, stop the running server with **Ctrl+C**.
2. Back up your project folder and database first. Keep your current `.env` and `database/database.sqlite`; this source update does not include either file.
3. Extract the update ZIP into your project folder:
   `C:\Users\Randolf S. Alngag Jr\OneDrive\Documents\GitHub\rsync-laravel-main`
4. If Windows asks whether to replace source files, replace them only after confirming that your backup is complete. Do not overwrite your `.env` or SQLite database.

## Install and run the update

Open PowerShell in that project folder and run these commands one at a time:

```powershell
composer install
php artisan migrate --force
npm.cmd ci
npm.cmd run build
php artisan serve
```

Then open `http://127.0.0.1:8000`.

**Do not run `php artisan migrate:fresh`** on your existing app: it deletes local data. The new migrations add contract fields, admin account controls/audit records, and safe tenancy links for payment and transaction records. Legacy payment/transaction records are linked only when one tenancy clearly matches the tenant and record date; ambiguous or unlinked records are not exposed in a landlord's reports.

## What changed

- Tenants have separate pages for their room, payments and payment history, repair requests, repairs, and applications, with shared tenant navigation.
- Tenants can submit payments; the relevant landlord can confirm a payment from **Payments & reports**. Each payment is tied to its tenancy so a landlord cannot see a different landlord's payment record.
- Landlords can add utility bills and review maintenance requests. Tenants can attach a private repair photo (JPG, PNG, or WebP, up to 2 MB) visible only to that tenant, their landlord, and platform admins.
- Landlords configure a long-term lease template before assigning a tenant. Advance rent and security deposit are **separate required choices**, including explicit “none” options. Deposit money is calculated from the actual monthly rent and saved on the tenancy. Landlords also choose payment timing, grace period, any late charge, deposit-accounting deadline, and requested early-termination notice.
- Tenant assignment is blocked until all required contract choices are saved. Existing contracts keep their saved snapshot; older records with missing values show “not recorded” instead of guessing a policy.
- Landlords can review payment records and create, filter, print, and download their own transaction reports (PDF/CSV). Reports are scoped to the landlord's rooms and linked tenancies.
- Admin is now for platform operations: system/configuration status checks, **landlord/sublessor document verification only**, non-admin account suspension/restoration, reported-message moderation, and a short audit log. Tenants are not manually approved by Admin; they verify their email from the link sent to them.
- Admin no longer exposes landlord financial summaries, transaction reports, tenant/contract administration, or property-maintenance reporting. Old Admin report URLs redirect to the platform overview; landlord tools live in the landlord area.

## Contract/legal note

The generated agreement is a configurable draft template, not legal advice or a guarantee of compliance. Philippine rent-control coverage and rules depend on the unit and current law. Review advance/deposit amounts, charges, deposit accounting, termination provisions, and the complete agreement with a qualified Philippine professional before signing.

## Demo logins

- Admin: `admin@rsync.test` / `admin123`
- Landlord: `landlord@rsync.test` / `landlord123`
- Tenant: `tenant2@rsync.test` / `tenant123`

The bundle must not include `.env`, the local SQLite database, `vendor`, or `node_modules`.
