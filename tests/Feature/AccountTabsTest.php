<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The Account page as one card with tabs (Option B): Profile, Personal details, Documents or Valid ID, Password.
 */
class AccountTabsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'tenant', array $extra = []): User
    {
        $u = User::create(['name' => 'Kenneth Dela Cruz', 'age' => 21, 'email' => $email, 'password' => Hash::make('secret123'), 'role' => $role]);
        $u->forceFill($extra)->save();
        $u->markEmailAsVerified();

        return $u;
    }

    /** The tab names in order, and which one is open. */
    private function tabs(string $html): array
    {
        preg_match_all('~<a class="st-tab" role="tab" id="tab-([a-z-]+)"[^>]*aria-selected="(true|false)"~s', $html, $m);

        return [$m[1], $m[1][array_search('true', $m[2], true)] ?? null];
    }

    private function openPanel(string $html): string
    {
        preg_match_all('~<section class="tab-body" role="tabpanel" id="panel-([a-z-]+)"[^>]*?(hidden)?\s*>~', $html, $m);
        $open = [];
        foreach ($m[1] as $i => $id) {
            if ($m[2][$i] === '') {
                $open[] = $id;
            }
        }
        $this->assertCount(1, $open, 'exactly one panel is shown');

        return $open[0];
    }

    public function test_each_role_gets_its_own_tabs_and_top_bar(): void
    {
        $cases = [
            // Phase A: everyone but admins also gets "Your data" (download, delete).
            'tenant' => [['profile', 'details', 'valid-id', 'password', 'data'], 'tenant.payments'],
            'landlord' => [['profile', 'details', 'documents', 'password', 'data'], 'landlord.applicants'],
            'sublessor' => [['profile', 'details', 'documents', 'password', 'data'], 'landlord.applicants'],
            'admin' => [['profile', 'details', 'password'], 'admin.verifications'],
        ];
        foreach ($cases as $role => [$tabs, $navRoute]) {
            $html = $this->actingAs($this->user($role . '@gmail.com', $role))->get('/account')->assertOk()
                ->assertSee('role="tablist" aria-label="Account sections"', false)
                ->assertSee('href="' . route($navRoute) . '"', false)
                ->assertDontSee('Back to Dashboard')
                ->assertDontSee('class="nav-actions"', false)   // the old black header
                ->getContent();
            [$names, $open] = $this->tabs($html);
            $this->assertSame($tabs, $names, $role);
            $this->assertSame('profile', $open);
            $this->assertSame('profile', $this->openPanel($html));
            // Every tab is a real link that names its panel; only the open one is in the Tab order.
            foreach ($tabs as $t) {
                $this->assertMatchesRegularExpression('~id="tab-' . $t . '" href="' . preg_quote(route('account', ['tab' => $t]), '~') . '" data-tab="' . $t . '"\s+aria-controls="panel-' . $t . '"~', $html);
            }
            $this->assertSame(1, substr_count($html, 'tabindex="0">'), 'one tab in the Tab order');
            // Everyone gets the shared bar (Phase A: admins too); landlords and tenants also get the bell.
            $this->assertStringContainsString('data-public-nav', $html);
            $this->assertStringContainsString('<form method="POST" action="' . route('logout') . '"', $html);
            if ($role === 'admin') {
                $this->assertStringNotContainsString('class="adm-bar"', $html);
                $this->assertStringNotContainsString('pn-bell', $html);
            } else {
                $this->assertStringContainsString('class="pn-bell"', $html);
            }
        }
    }

    public function test_a_tab_can_be_opened_by_its_address(): void
    {
        $me = $this->user('l@gmail.com', 'landlord');
        foreach (['documents', 'password', 'details'] as $t) {
            $html = $this->actingAs($me)->get('/account?tab=' . $t)->getContent();
            $this->assertSame($t, $this->tabs($html)[1]);
            $this->assertSame($t, $this->openPanel($html));
        }
        // A tab the role does not have, or nonsense: Profile.
        $this->assertSame('profile', $this->tabs($this->get('/account?tab=valid-id')->getContent())[1]);
        $this->assertSame('profile', $this->tabs($this->get('/account?tab[]=x')->getContent())[1]);
    }

    public function test_an_error_reopens_the_tab_of_the_form_that_was_sent(): void
    {
        $me = $this->user('t@gmail.com');

        // Personal details with a bad number: back with the Personal details tab open and the error under the field.
        $this->actingAs($me)->from('/account')->post('/account/profile', ['name' => 'Kenneth', 'birthday' => '2005-06-02', 'contact_number' => '123'])->assertRedirect('/account');
        $html = $this->get('/account')->getContent();
        $this->assertSame('details', $this->openPanel($html));
        $this->assertStringContainsString('aria-invalid="true" aria-describedby="err-contact_number"', $html);
        $this->assertStringContainsString('id="err-contact_number">Enter a mobile number like 09171234567 or +639171234567.</p>', $html);

        // Password: the Password tab, even when the address asked for another one.
        $this->from('/account?tab=details')->post('/account/password', ['current_password' => 'wrong', 'password' => 'NewPass456', 'password_confirmation' => 'NewPass456']);
        $html = $this->get('/account?tab=details')->getContent();
        $this->assertSame('password', $this->openPanel($html));
        $this->assertStringContainsString('Your current password is incorrect.', $html);

        // Valid ID: the Valid ID tab.
        $this->from('/account')->post('/account/valid-id', ['valid_id' => UploadedFile::fake()->create('x.exe', 1, 'application/x-msdownload')]);
        $this->assertSame('valid-id', $this->openPanel($this->get('/account')->getContent()));

        // Profile picture: the Profile tab.
        $this->from('/account?tab=password')->post('/account/photo', []);
        $this->assertSame('profile', $this->openPanel($this->get('/account?tab=password')->getContent()));
    }

    public function test_a_landlord_document_error_reopens_documents(): void
    {
        $me = $this->user('l@gmail.com', 'landlord');
        $this->actingAs($me)->from('/account')->post('/account/documents/sanitary_permit', ['document' => UploadedFile::fake()->create('x.exe', 1, 'application/x-msdownload')]);
        $html = $this->get('/account')->getContent();
        $this->assertSame('documents', $this->openPanel($html));
        $this->assertStringContainsString('id="err-doc-sanitary_permit"', $html);
        $this->assertStringContainsString('aria-invalid="true" aria-describedby="err-doc-sanitary_permit"', $html);
    }

    public function test_after_saving_the_same_tab_opens_again(): void
    {
        $me = $this->user('t@gmail.com');
        $this->actingAs($me)->from('/account')->post('/account/profile', [
            'name' => 'Kenneth Dela Cruz', 'birthday' => '2005-06-02', 'contact_number' => '09171234567',
            'emergency_contact_name' => 'Rosa Dela Cruz', 'emergency_contact_relationship' => 'Mother', 'emergency_contact_number' => '09187654321',
        ])->assertRedirect('/account')->assertSessionHas('account_tab', 'details');
        $html = $this->get('/account')->getContent();
        $this->assertSame('details', $this->openPanel($html));
        $this->assertStringContainsString('Your details were saved.', $html);

        $this->from('/account')->post('/account/password', ['current_password' => 'secret123', 'password' => 'NewPass456', 'password_confirmation' => 'NewPass456'])
            ->assertSessionHas('account_tab', 'password');
        // The tab is for the next page only.
        $this->get('/account');
        $this->assertSame('profile', $this->openPanel($this->get('/account')->getContent()));
    }

    public function test_missing_markers_on_the_tabs(): void
    {
        // A new landlord: details and three required documents missing.
        $l = User::create(['name' => '', 'email' => 'new@gmail.com', 'password' => Hash::make('x'), 'role' => 'landlord']);
        $l->markEmailAsVerified();
        $html = $this->actingAs($l)->get('/account')->getContent();
        $this->assertMatchesRegularExpression('~id="tab-details".*?<small class="tab-miss"><span>3 missing</span></small>\s*</a>~s', $html);
        $this->assertMatchesRegularExpression('~id="tab-documents".*?<small class="tab-miss"><span>3 missing</span></small>\s*</a>~s', $html);
        $this->assertDoesNotMatchRegularExpression('~id="tab-password"[^<]*<i[^>]*></i><span class="st-label">Password</span>\s*<small~', $html);

        // Everything there: no markers.
        $full = $this->user('full@gmail.com', 'landlord', [
            'birthday' => '1988-03-14', 'contact_number' => '09175552301',
            'business_permit' => 'a.pdf', 'fire_safety_certificate' => 'b.pdf', 'sanitary_permit' => 'c.pdf',
        ]);
        $this->actingAs($full)->get('/account')->assertDontSee('class="tab-miss"', false);

        // A tenant with only the emergency contact missing.
        $t = $this->user('t@gmail.com', 'tenant', ['birthday' => '2005-06-02', 'contact_number' => '09171234567']);
        $html = $this->actingAs($t)->get('/account')->getContent();
        $this->assertMatchesRegularExpression('~id="tab-details".*?<span>3 missing</span>~s', $html);
        preg_match('~id="tab-valid-id".*?</a>~s', $html, $idTab);
        $this->assertStringNotContainsString('tab-miss', $idTab[0]);   // a valid ID is optional

        // Not verified yet: the Profile tab says so, and the other tabs ask to verify first.
        $u = User::create(['name' => 'Ana', 'email' => 'ana@gmail.com', 'password' => Hash::make('x'), 'role' => 'tenant']);
        $this->actingAs($u)->get('/account')
            ->assertSee('<small class="tab-miss"><span>Not verified</span></small>', false)
            ->assertSee('Resend verification link')
            ->assertSee('Verify your email to fill in your name');
    }

    public function test_landlord_documents_tab_lists_every_document(): void
    {
        $me = $this->user('l@gmail.com', 'landlord', ['business_permit' => 'p.pdf', 'business_permit_uploaded_at' => '2026-11-20 10:00:00', 'verified' => false]);
        $html = $this->actingAs($me)->get('/account?tab=documents')->assertOk()
            ->assertSee('Waiting for review.')
            ->assertSee('Still needed: Fire Safety Inspection Certificate (FSIC), Sanitary Permit.')
            ->assertSee('Uploaded Nov 20, 2026')
            ->assertSee(route('account.documents.show', [$me->user_id, 'business_permit']), false)
            ->assertSee('Upload new copy')
            ->getContent();
        foreach (array_keys(User::OWNER_DOCUMENTS) as $key) {
            $this->assertStringContainsString('action="' . route('account.documents.upload', $key) . '"', $html);
        }
        $this->assertSame(4, substr_count($html, 'name="document"'));
        $this->assertStringNotContainsString('REQUIRED', $html);
    }

    public function test_tenant_valid_id_tab(): void
    {
        $me = $this->user('t@gmail.com', 'tenant', ['valid_id' => 'id.jpg', 'valid_id_uploaded_at' => '2026-11-10 09:00:00']);
        $this->actingAs($me)->get('/account?tab=valid-id')->assertOk()
            ->assertSee('Uploaded Nov 10, 2026')
            ->assertSee(route('account.valid-id.show', $me->user_id), false)
            ->assertSee('action="' . route('account.valid-id') . '"', false)
            ->assertSee('Upload new copy');
    }
}
