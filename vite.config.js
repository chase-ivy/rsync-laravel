import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/auth.css',   // RSYNC sign-in pages
                'resources/js/auth.js',     // RSYNC sign-in pages
                'resources/css/home.css',   // RSYNC home page
                'resources/js/home.js',
                'resources/css/rooms.css',  // RSYNC rooms page
                'resources/js/rooms.js',
                'resources/css/room-detail.css', // RSYNC one-room page
                'resources/js/room-detail.js',
                'resources/css/tenant-dashboard.css', // RSYNC tenant dashboard
                'resources/js/tenant-dashboard.js', // RSYNC tenant pages: My room, Payments, Repairs, Applications
                'resources/css/landlord-dashboard.css', // RSYNC landlord dashboard
                'resources/js/landlord-dashboard.js',
                'resources/css/maintenance.css',  // RSYNC maintenance page
                'resources/css/admin.css',        // RSYNC admin pages
                'resources/css/account.css',   // RSYNC Account page (tabs)
                'resources/js/account.js',     // RSYNC Account page: tabs + file buttons
                'resources/css/contract.css',  // RSYNC printable rental agreement
                'resources/css/info.css',      // RSYNC How it works page (top bar + steps)
                'resources/js/public-nav.js',  // RSYNC top bar on pages without their own script
                'resources/js/landlord-applicants.js', // RSYNC landlord Applicants page
                'resources/css/chat.css',      // RSYNC messages window (landlord pages + tenant dashboard)
                'resources/css/landlord-tenants.css', // RSYNC landlord Tenants page (grouped by room)
                'resources/js/landlord-tenants.js',
                'resources/js/landlord-repairs.js',   // RSYNC landlord Repairs page (one status at a time)
                'resources/css/bills.css',            // RSYNC landlord Bills page
                'resources/js/landlord-bills.js',
                'resources/css/reviews.css',   // RSYNC ratings and feedback (room page, /feedback, landlord Ratings)
                'resources/css/feedback.css',  // RSYNC /feedback page
                'resources/css/subscription.css',   // RSYNC landlord Subscription page
                'resources/css/finance.css',   // RSYNC landlord Money page (payments, transactions)
                'resources/css/landlord-contracts.css',   // RSYNC landlord All contracts page
                'resources/js/page.js',        // RSYNC every page: broken pictures, Print, confirm, font swap (no inline handlers)
                'resources/js/contract-format.js',   // RSYNC landlord contract format: legal hints while typing
                'resources/js/checklist.js',   // RSYNC move-in checklist: photo picks
                
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});