# Patch notes (UI/UX table fixes)

Run (PHP 8.4+, Composer, Node 20+): `composer install`, `php artisan migrate --force` (2 new migrations), `npm ci && npm run build`, `php artisan serve`, `php artisan test`.
composer.lock uses Symfony 8, so PHP 8.3 will not install it.

## High
- Logout is POST only, asks "Log out?" with Cancel, shows "You have been logged out."
- Private pages send no-store (Back button / reopened tab after logout shows nothing old).
- Room status: Occupied only when full (move-out bug fixed), new "Under Maintenance" (landlord button), full / maintenance rooms refuse applications and tenants, rooms with tenants cannot be deleted.
- Admin: user counts, Accounts list with Suspend / Restore (suspended people are logged out and cannot log in), confirmations on every admin action.
## Medium
- Login "Welcome back" message; logged-in people skip /login and /register; wrong-role pages explain why.
- Payments: method, reference, instructions, duplicate guard, admin Reject with reason, tenant sees "Not accepted".
- Landlord dashboard payment summary; tenant dashboard payment status.
- Contracts: status (Active / Ending soon / Expired / Ended), 5-year limit, download copy (real PDF if barryvdh/laravel-dompdf is installed), confirm before saving.
- Tenant can cancel a Pending repair. Show-password buttons are real buttons.
## Low
- One confirmation dialog for forms and links (no browser pop-ups on contract pages); register "Back to home"; APP_DEBUG note.
## Not done
Contract "terminate" (move-out already ends it), flash-message partial, HTTP 4xx on every JSON endpoint, composer.json PHP version (needs `composer update` online).
