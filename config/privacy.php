<?php

/*
| Data Privacy Act (RA 10173) settings: the version of the Terms and Privacy notice a new account agrees to
| (saved on users.consent_version), and the contact shown on /privacy and /terms.
| Change notice_version when the text of /terms or /privacy changes in a way people must agree to again.
*/
return [
    'notice_version' => env('PRIVACY_NOTICE_VERSION', '2026-12-06'),
    'contact_email' => env('PRIVACY_CONTACT_EMAIL') ?: 'privacy@rsync.app',
    'notice_date' => 'December 6, 2026',
];
