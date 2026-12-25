<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Models\AccountApplication;
use App\Models\TaxRate;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\Notice;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Certificates, applications, invitations and settings after the first day (docs/05 §6 and §8.3). */
class AccountLifecycleTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        Notification::fake(); // forget the emails of the seeded orders
        $this->admin = $this->user('admin@lumiere.test');
    }

    // --- Certificates -------------------------------------------------------------

    public function test_a_renewed_certificate_is_reviewed_and_makes_orders_tax_free_again(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $company = $buyer->company;
        $company->documents()->update(['expires_at' => now()->subDay(), 'status' => DocumentStatus::Expired]);
        $this->assertFalse($company->isTaxExempt());

        $this->as($buyer)->post('/api/account/documents', ['certificate' => $this->pdf(), 'expires_at' => now()->addYear()->toDateString()], ['Accept' => 'application/json'])->assertOk();
        Notification::assertSentTo($this->admin, Notice::class, fn (Notice $n) => str_contains($n->subject, 'certificate to review'));

        $this->as($this->admin)->getJson('/api/admin/counts')->assertJsonPath('customers', 1);
        $page = $this->getJson('/api/admin/customers?status=review')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.name', $company->display_name)->assertJsonPath('selected', null);
        $id = $this->getJson('/api/admin/customers?selected='.$page->json('rows.0.id'))->json('selected.toReview.0.id');

        $this->postJson("/api/admin/certificates/$id/accept", ['expires_at' => now()->subDay()->toDateString()])->assertJsonPath('toast.type', 'error');
        $this->assertFalse($company->isTaxExempt(), 'an expired one is not accepted');
        $this->postJson("/api/admin/certificates/$id/accept", ['expires_at' => now()->addYears(2)->toDateString()])->assertJsonPath('toast.type', 'success');

        $this->assertTrue($company->isTaxExempt());
        $this->assertSame(now()->addYears(2)->toDateString(), $company->currentCertificate()->expires_at->toDateString());
        $this->getJson('/api/admin/counts')->assertJsonPath('customers', 0);
        Notification::assertSentTo($buyer, Notice::class, fn (Notice $n) => str_contains($n->subject, 'certificate is accepted'));
        $this->postJson("/api/admin/certificates/$id/reject", ['note' => 'Late'])->assertJsonPath('toast.type', 'error');
    }

    public function test_a_rejected_certificate_tells_the_store_why_and_keeps_the_current_one(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $this->as($buyer)->post('/api/account/documents', ['certificate' => $this->pdf()], ['Accept' => 'application/json'])->assertOk();
        $doc = $buyer->company->latestCertificate();

        $this->postJson("/api/admin/certificates/{$doc->id}/accept")->assertForbidden();
        $this->as($this->admin)->postJson("/api/admin/certificates/{$doc->id}/reject")->assertJsonValidationErrorFor('note');
        $this->postJson("/api/admin/certificates/{$doc->id}/reject", ['note' => 'Not signed'])->assertJsonPath('toast.type', 'success');

        $this->assertSame(DocumentStatus::Rejected, $doc->fresh()->status);
        $this->assertTrue($buyer->company->isTaxExempt());
        Notification::assertSentTo($buyer, Notice::class, fn (Notice $n) => in_array('Reason: Not signed', $n->lines, true));
    }

    public function test_when_required_an_account_is_not_approved_without_a_current_certificate(): void
    {
        Settings::set('tax', ['require_certificate_to_approve' => true]);
        $company = $this->user('rose@lumiere.test')->company;
        $application = $company->latestApplication;
        $approve = fn (array $data = []) => $this->as($this->admin)->postJson("/api/admin/applications/{$application->id}/approve", $data)->assertOk();
        $refused = function (TestResponse $r, string $text) use ($company) {
            $r->assertJsonPath('toast.type', 'error')->assertJsonPath('toast.message', fn (string $m) => str_contains($m, $text));
            $this->assertSame(CompanyStatus::Pending, $company->fresh()->status);
        };

        $refused($approve(['certificate_expires' => now()->subMonth()->toDateString()]), 'has expired');
        $company->documents()->update(['expires_at' => now()->subDay()]);
        $refused($approve(), 'has expired');
        $company->documents()->update(['expires_at' => null, 'status' => DocumentStatus::Rejected]);
        $refused($approve(['certificate_expires' => now()->addYear()->toDateString()]), 'was rejected');
        $none = $this->user('kiki@lumiere.test')->company;
        $this->postJson("/api/admin/applications/{$none->latestApplication->id}/approve")->assertJsonPath('toast.message', fn (string $m) => str_contains($m, 'has no resale certificate'));
        $this->getJson('/api/admin/applications')->assertJsonPath('certificateRequired', true);

        // The update of 19 December 2026 turns it off once, also where it was saved as on.
        (require database_path('migrations/2026_12_19_000100_make_certificates_optional.php'))->up();
        app()->forgetScopedInstances(); // the update runs on its own, before the next request
        $this->getJson('/api/admin/applications')->assertJsonPath('certificateRequired', false);

        // Not required: the account opens, but the rejected certificate still makes nothing tax-free.
        $approve()->assertJsonPath('toast.type', 'success');
        $this->assertSame(CompanyStatus::Approved, $company->fresh()->status);
        $this->assertFalse($company->fresh()->isTaxExempt());
    }

    // --- Applying again -----------------------------------------------------------

    public function test_a_declined_store_applies_again_with_the_same_account(): void
    {
        $owner = $this->user('rose@lumiere.test');
        $company = $owner->company;
        $this->as($this->admin)->postJson("/api/admin/applications/{$company->latestApplication->id}/decline", ['note' => 'The certificate is not signed.'])->assertOk();
        Notification::assertSentTo($owner, Notice::class, fn (Notice $n) => $n->actionText === 'Apply again' && str_ends_with((string) $n->actionUrl, '/account'));

        $owner = $owner->fresh();
        $this->as($owner)->getJson('/api/account')->assertJsonPath('status', 'declined')->assertJsonPath('canReapply', true);
        $this->getJson('/api/apply')->assertOk()
            ->assertJsonPath('reapply.store_name', 'Rose Avenue Beauty')->assertJsonPath('reapply.city', 'Shreveport')
            ->assertJsonPath('reapply.note', 'The certificate is not signed.')->assertJsonMissingPath('reapply.ein');

        $form = ['store_name' => 'Rose Avenue Beauty', 'business_type' => 'salon', 'line1' => '20 Rose Ave', 'city' => 'Shreveport', 'state' => 'LA', 'zip' => '71101', 'attest' => '1'];
        $ein = $company->fresh()->ein;
        $this->post('/api/apply', $form, ['Accept' => 'application/json'])->assertOk()->assertJsonPath('redirect', '/account');

        $company->refresh();
        $this->assertSame([CompanyStatus::Pending, $ein, 'salon'], [$company->status, $company->ein, $company->business_type->value]);
        $this->assertSame(['20 Rose Ave'], $company->addresses()->pluck('line1')->all());
        $this->assertSame([ApplicationStatus::Declined, ApplicationStatus::Pending], AccountApplication::where('company_id', $company->id)->orderBy('id')->get()->pluck('status')->all());

        // Once is enough, and now it can be approved.
        $this->as($owner->fresh())->post('/api/apply', $form, ['Accept' => 'application/json'])->assertStatus(409);
        $this->as($this->admin)->postJson('/api/admin/applications/'.$company->latestApplication()->first()->id.'/approve')->assertJsonPath('toast.type', 'success');
        $this->assertSame(CompanyStatus::Approved, $company->fresh()->status);
    }

    public function test_applying_signed_out_with_a_known_email_explains_what_to_do(): void
    {
        $this->postJson('/api/apply', ['email' => 'party@lumiere.test'])->assertJsonPath('errors.email.0', fn (string $m) => str_contains($m, 'Sign in'));
    }

    // --- Team ---------------------------------------------------------------------

    public function test_a_removed_team_member_can_come_back(): void
    {
        $owner = $this->user('buyer@lumiere.test');
        $member = User::factory()->create(['email' => 'sam@lumiere.test', 'company_id' => $owner->company_id, 'company_role' => 'member']);
        $invite = fn (string $email) => $this->as($owner)->postJson('/api/account/team', ['name' => 'Sam', 'email' => $email]);

        $invite('sam@lumiere.test')->assertJsonValidationErrorFor('email');
        $this->deleteJson("/api/account/team/{$member->id}")->assertOk();
        $invite('sam@lumiere.test')->assertOk();
        $invite('glow@lumiere.test')->assertJsonValidationErrorFor('email');

        $this->accept('sam@lumiere.test')->assertOk()->assertJsonPath('redirect', '/');
        $member = $member->fresh();
        $this->assertSame([$owner->company_id, 'member', true], [$member->company_id, $member->company_role->value, $member->canOrder()]);
        $this->assertSame(1, User::where('email', 'sam@lumiere.test')->count());
    }

    public function test_an_invitation_never_takes_over_an_account_in_use(): void
    {
        $this->invitation(['email' => 'glow@lumiere.test', 'company_id' => $this->user('buyer@lumiere.test')->company_id]);

        $this->postJson('/api/invitations/token', ['name' => 'X', 'password' => 'Store-Pass-2026', 'password_confirmation' => 'Store-Pass-2026'])->assertUnprocessable();

        $this->assertSame('Glow Beauty Supply', $this->user('glow@lumiere.test')->company->display_name);
    }

    public function test_pending_invitations_can_be_cancelled(): void
    {
        $owner = $this->user('buyer@lumiere.test');
        $staff = $this->invitation(['email' => 'wrong@example.com', 'role' => 'admin', 'company_role' => null]);
        $boss = $this->invitation(['email' => 'boss@example.com', 'role' => 'super_admin', 'company_role' => null], 'boss');
        $member = $this->invitation(['email' => 'member@example.com', 'company_id' => $owner->company_id], 'member');

        // Stores only reach their own, admins only staff invitations, and the super admin role stays with super admins.
        $this->as($this->user('glow@lumiere.test'))->deleteJson("/api/account/team/invitations/{$member->id}")->assertNotFound();
        $this->as($owner)->deleteJson("/api/account/team/invitations/{$staff->id}")->assertNotFound();
        $this->deleteJson("/api/account/team/invitations/{$member->id}")->assertOk();

        $this->as($this->admin);
        $this->assertSame(['wrong@example.com' => true, 'boss@example.com' => false], collect($this->getJson('/api/admin/settings')->json('invites'))->pluck('canCancel', 'email')->all());
        $this->deleteJson("/api/admin/team/invitations/{$boss->id}")->assertForbidden();
        $this->deleteJson("/api/admin/team/invitations/{$staff->id}")->assertOk();

        $this->assertSame(['boss@example.com'], TeamInvitation::pluck('email')->all());
        $this->signOut();
        $this->getJson('/api/invitations/token')->assertNotFound();
    }

    public function test_inviting_somebody_again_ends_the_older_link(): void
    {
        $this->invitation(['email' => 'sam@example.com', 'role' => 'admin', 'company_role' => null], 'old');
        $invite = fn (string $email, string $role) => $this->postJson('/api/admin/team/invitations', ['name' => 'Sam', 'email' => $email, 'role' => $role]);

        $this->as($this->admin);
        $invite('Sam@example.com', 'packing')->assertOk();
        $this->assertSame([['admin', 'packing']], TeamInvitation::where('email', 'sam@example.com')->get()->map(fn (TeamInvitation $i) => [$i->role->value, $i->admin_scope?->value])->all());

        // An admin cannot replace what a super admin sent. An invitation of a store is another matter.
        $this->invitation(['email' => 'boss@example.com', 'role' => 'super_admin', 'company_role' => null], 'boss');
        $invite('boss@example.com', 'packing')->assertJsonValidationErrorFor('email');
        $this->assertSame(1, TeamInvitation::where('email', 'boss@example.com')->count());

        $this->signOut();
        $this->getJson('/api/invitations/old')->assertNotFound();
        $this->getJson('/api/invitations/boss')->assertOk();
    }

    // --- Settings and sign-in -----------------------------------------------------

    public function test_settings_save_tax_rates_and_refuse_zelle_without_a_payee(): void
    {
        $this->as($this->admin);
        $page = $this->getJson('/api/admin/settings')->assertOk()->assertJsonPath('taxRates.TX', '6.25')->assertJsonPath('taxRates.WA', null)->json();
        $save = fn (array $change) => $this->putJson('/api/admin/settings', array_replace_recursive($page['settings'], $change));

        $save(['payments' => ['zelle_handle' => '']])->assertJsonPath('errors', fn (array $e) => $e['payments.zelle_handle'][0] === 'Add the Zelle email or phone, or turn Zelle off.');
        $save(['payments' => ['zelle_handle' => '', 'zelle_enabled' => false]])->assertOk();
        $save(['order_rules' => ['minimum_enabled' => true, 'minimum_cents' => null]])->assertJsonPath('errors', fn (array $e) => $e['order_rules.minimum_cents'][0] === 'Write an amount, for example 250.00.');
        $save(['tax_rates' => ['WA' => '25']])->assertJsonPath('errors', fn (array $e) => $e['tax_rates.WA'][0] === 'Write the rate in percent, between 0 and 20.');
        $save(['tax_rates' => ['ZZ' => '5']])->assertJsonValidationErrorFor('tax_rates');

        $save(['store' => ['warehouse_state' => 'la'], 'tax_rates' => ['WA' => '6.5', 'OR' => '0', 'TX' => null]])->assertOk();
        $this->assertSame([650, 0, null], array_map(fn (string $s) => TaxRate::where('state', $s)->value('rate_bp'), ['WA', 'OR', 'TX']));
        $this->assertSame('LA', Settings::get('store.warehouse_state'));
    }

    public function test_signing_in_with_a_list_as_email_is_a_validation_error(): void
    {
        $this->postJson('/api/auth/login', ['email' => ['a'], 'password' => 'x'])->assertJsonValidationErrorFor('email');
    }

    // --- Helpers ------------------------------------------------------------------

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    private function signOut(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web'); // earlier requests in this test switched the default guard
        $this->flushSession();
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->create('certificate.pdf', 50, 'application/pdf');
    }

    /** @param array<string, mixed> $data */
    private function invitation(array $data, string $token = 'token'): TeamInvitation
    {
        return TeamInvitation::create($data + ['role' => 'buyer', 'company_role' => 'member', 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay()]);
    }

    /** Opens the link of the latest invitation for this address, signed out. */
    private function accept(string $email): TestResponse
    {
        TeamInvitation::where('email', $email)->latest('id')->firstOrFail()->update(['token_hash' => hash('sha256', 'token')]);
        $this->signOut();

        return $this->postJson('/api/invitations/token', ['name' => 'Sam', 'password' => 'Store-Pass-2026', 'password_confirmation' => 'Store-Pass-2026']);
    }
}
