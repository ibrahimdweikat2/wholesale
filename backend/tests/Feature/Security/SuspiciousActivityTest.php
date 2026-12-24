<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\Order;
use App\Support\Suspicious;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\FakesStripe;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

class SuspiciousActivityTest extends TestCase
{
    use FakesStripe, RefreshDatabase, SeedsDemo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
    }

    /** @return array<string, int> kind => how many lines */
    private function written(): array
    {
        return AuditLog::where('action', 'like', Suspicious::PREFIX.'%')->pluck('action')
            ->countBy(fn (string $a) => substr($a, strlen(Suspicious::PREFIX)))->all();
    }

    public function test_a_store_that_tries_the_back_office_is_written_down(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $this->actingAs($buyer)->getJson('/api/admin/customers?q=secret-words')->assertForbidden();

        $this->assertSame(['admin_area' => 1], $this->written());
        $line = AuditLog::latest('id')->first();
        $this->assertSame([$buyer->id, 'GET /api/admin/customers', 1], [$line->actor_id, $line->changes['page'], $line->changes['times']]);
        $this->assertStringNotContainsString('secret-words', json_encode($line->getAttributes()));
    }

    public function test_the_number_of_another_stores_order_is_written_down_and_a_typing_mistake_is_not(): void
    {
        $buyer = $this->user('buyer@lumiere.test');
        $theirs = Order::where('company_id', '!=', $buyer->company_id)->firstOrFail();

        $this->actingAs($buyer)->getJson('/api/account/orders/AW-999999')->assertNotFound();
        $this->assertSame([], $this->written());

        $this->getJson('/api/account/orders/'.$theirs->number)->assertNotFound();
        $this->assertSame(['other_store' => 1], $this->written());
    }

    public function test_our_own_team_and_ordinary_mistakes_are_not_suspicious(): void
    {
        $this->getJson('/api/account/orders')->assertUnauthorized();
        $this->getJson('/api/nothing')->assertNotFound();
        $this->postJson('/api/apply', [])->assertUnprocessable();
        $this->actingAs($this->user('warehouse@lumiere.test'))->getJson('/api/admin/customers')->assertForbidden();

        $this->assertSame([], $this->written());
    }

    public function test_a_changed_link_is_written_down_and_an_old_one_is_not(): void
    {
        $this->actingAs($this->user('admin@lumiere.test'));
        $document = Order::firstOrFail()->company->documents()->firstOrFail();
        $link = URL::temporarySignedRoute('documents.file', now()->addMinutes(5), ['document' => $document->id]);

        $this->get($link.'0')->assertForbidden();
        $this->assertSame(['changed_link' => 1], $this->written());

        $this->travel(6)->minutes();
        $this->get($link)->assertForbidden();
        $this->assertSame(['changed_link' => 1], $this->written(), 'a link that is only too old is normal');
    }

    public function test_a_payment_message_that_stripe_did_not_sign_is_written_down(): void
    {
        config(['cashier.webhook.secret' => 'whsec_fake']);
        $this->postJson('/stripe/webhook', ['type' => 'payment_intent.succeeded'], ['Stripe-Signature' => 't=1,v1=wrong'])->assertForbidden();

        $this->assertSame(['stripe_signature' => 1], $this->written());
    }

    public function test_many_wrong_passwords_from_one_address_are_written_down_without_what_was_typed(): void
    {
        for ($i = 1; $i <= 9; $i++) {
            $this->travel(1)->minutes();
            $this->postJson('/api/auth/login', ['email' => "person$i@example.com", 'password' => 'Typed-Secret-1']);
        }
        $this->assertSame([], $this->written(), 'people forget passwords');

        $this->travel(1)->minutes();
        $this->postJson('/api/auth/login', ['email' => 'person10@example.com', 'password' => 'Typed-Secret-1']);
        $this->assertSame(['sign_in' => 1], $this->written());

        $all = json_encode(AuditLog::where('action', Suspicious::PREFIX.'sign_in')->get()->toArray());
        $this->assertStringNotContainsString('Typed-Secret-1', $all);
        $this->assertStringNotContainsString('person10', $all);
    }

    public function test_an_attack_cannot_fill_the_table(): void
    {
        $this->actingAs($this->user('buyer@lumiere.test'));
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/admin/orders')->assertForbidden();
        }

        $this->assertSame(['admin_area' => 2], $this->written(), 'the 1st and the 10th time');
    }

    public function test_the_report_shows_one_line_for_each_attacker_and_the_old_lines_go(): void
    {
        $this->artisan('security:report')->expectsOutputToContain('Nothing suspicious')->assertSuccessful();

        $this->actingAs($this->user('buyer@lumiere.test'));
        for ($i = 0; $i < 12; $i++) {
            $this->getJson('/api/admin/orders');
        }
        Artisan::call('security:report');
        $report = Artisan::output();
        $this->assertSame(1, substr_count($report, Suspicious::KINDS['admin_area']));
        $this->assertStringContainsString('10+', $report);
        $this->assertStringContainsString('buyer@lumiere.test', $report);

        $forget = collect(app(Schedule::class)->events())->first(fn (Event $e) => $e->description === 'forget-suspicious');
        $others = AuditLog::where('action', 'not like', Suspicious::PREFIX.'%')->count();
        $this->travel(Suspicious::DAYS - 1)->days();
        $forget->run(app());
        $this->assertSame(['admin_area' => 2], $this->written());
        $this->travel(2)->days();
        $forget->run(app());
        $this->assertSame([], $this->written());
        $this->assertSame($others, AuditLog::where('action', 'not like', Suspicious::PREFIX.'%')->count(), 'the log of our own work stays');
    }
}
