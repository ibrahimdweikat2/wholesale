<?php

namespace Tests\Feature;

use App\Models\SiteVisit;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Visitors per month for the super admin: everybody counts once a day (docs/05 §9). */
class VisitorCountTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private const HOME = '203.0.113.10';

    private const PHONE = '198.51.100.20';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        Settings::set('store', ['timezone' => 'America/Chicago']);
        $this->travelTo('2026-12-19 18:00:00'); // noon in Chicago
    }

    /** Somebody opens the site: a guest, or the account that is signed in. */
    private function visit(string $ip, ?string $email = null): void
    {
        if ($email) {
            $this->actingAs($this->user($email));
        } else {
            $this->signOut();
        }
        $this->at($ip)->getJson('/api/session')->assertOk();
    }

    private function signOut(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    private function at(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    /** @return array{buyers: int, guests: int, total: int} */
    private function today(): array
    {
        return $this->report()['today'];
    }

    /** @return array<string, mixed> What the super admin sees. */
    private function report(): array
    {
        $this->actingAs($this->user('owner@lumiere.test'));

        return $this->getJson('/api/admin/visitors')->assertOk()->json();
    }

    public function test_a_guest_counts_once_a_day_per_address(): void
    {
        $this->visit(self::HOME);
        $this->visit(self::HOME);
        $this->travel(3)->hours();
        $this->visit(self::HOME);
        $this->assertSame(['buyers' => 0, 'guests' => 1, 'total' => 1], $this->today());

        $this->visit(self::PHONE);
        $this->assertSame(2, $this->today()['total']);

        $this->travel(1)->days();
        $this->visit(self::HOME);
        $this->assertSame(1, $this->today()['total']);
        $this->assertSame(3, $this->report()['months'][0]['total']);
    }

    public function test_an_account_counts_once_a_day_on_all_its_devices(): void
    {
        $this->visit(self::HOME, 'buyer@lumiere.test');
        $this->visit(self::HOME, 'buyer@lumiere.test');
        $this->visit(self::PHONE, 'buyer@lumiere.test');
        $this->assertSame(['buyers' => 1, 'guests' => 0, 'total' => 1], $this->today());

        // Another account at the same address is another visitor.
        $this->visit(self::HOME, 'glow@lumiere.test');
        $this->assertSame(2, $this->today()['total']);

        $this->travel(1)->days();
        $this->visit(self::PHONE, 'buyer@lumiere.test');
        $this->assertSame(3, $this->report()['months'][0]['total']);
    }

    public function test_a_guest_who_signs_in_is_one_visitor(): void
    {
        foreach ([self::HOME, self::PHONE] as $ip) {
            $this->visit($ip);
            $this->at($ip)->postJson('/api/auth/login', ['email' => 'buyer@lumiere.test', 'password' => 'password'])->assertOk();
            $this->at($ip)->getJson('/api/session')->assertOk()->assertJsonPath('auth.user.email', 'buyer@lumiere.test');
            $this->assertSame(['buyers' => 1, 'guests' => 0, 'total' => 1], $this->today());

            // Signed out again, at the same address.
            $this->visit($ip);
            $this->assertSame(1, $this->today()['total']);
        }
    }

    public function test_the_team_is_not_counted(): void
    {
        $this->visit(self::HOME);
        $this->at(self::HOME)->postJson('/api/auth/login', ['email' => 'admin@lumiere.test', 'password' => 'password'])->assertOk();
        $this->at(self::HOME)->getJson('/api/session')->assertJsonPath('can.admin', true);
        $this->visit(self::PHONE, 'warehouse@lumiere.test');
        $this->visit(self::PHONE);

        $this->assertSame(0, $this->today()['total']);
    }

    public function test_robots_and_scripts_are_not_counted(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->visit(self::HOME);
        $this->withoutHeader('User-Agent')->withoutHeader('Origin')->visit(self::HOME);
        $this->assertSame(0, SiteVisit::count());

        $this->withHeaders(['Origin' => 'http://localhost:5173', 'User-Agent' => 'Mozilla/5.0 (Linux; Android 11; CUBOT X50)'])->visit(self::HOME);
        $this->assertSame(1, SiteVisit::count());
    }

    public function test_a_device_that_changes_its_ipv6_address_stays_one_guest(): void
    {
        $this->visit('2001:db8:1:2:aaaa::1');
        $this->visit('2001:db8:1:2:bbbb::9');
        $this->visit('2001:db8:1:3::1');

        $this->assertSame(2, $this->today()['guests']);
    }

    public function test_the_address_is_not_stored(): void
    {
        $this->visit(self::HOME);

        $this->assertStringNotContainsString(self::HOME, SiteVisit::sole()->toJson());
    }

    public function test_months_follow_the_time_zone_of_the_store(): void
    {
        $this->travelTo('2026-11-30 12:00:00');
        $this->visit(self::HOME);
        $this->travelTo('2026-12-01 05:30:00'); // still 30 November in Chicago
        $this->visit(self::HOME);
        $this->visit(self::PHONE);
        $this->travelTo('2026-12-01 06:30:00');
        $this->visit(self::HOME);
        $this->travelTo('2027-02-10 18:00:00');
        $this->visit(self::HOME, 'buyer@lumiere.test');

        $report = $this->report();
        $this->assertSame('November 30, 2026', $report['since']);
        $this->assertSame([
            ['label' => 'February 2027', 'month' => '2027-02', 'buyers' => 1, 'guests' => 0, 'total' => 1],
            ['label' => 'January 2027', 'month' => '2027-01', 'buyers' => 0, 'guests' => 0, 'total' => 0],
            ['label' => 'December 2026', 'month' => '2026-12', 'buyers' => 0, 'guests' => 1, 'total' => 1],
            ['label' => 'November 2026', 'month' => '2026-11', 'buyers' => 0, 'guests' => 2, 'total' => 2],
        ], $report['months']);

        $this->travelTo('2028-01-31 18:00:00');
        $this->assertCount(12, $this->report()['months']);
        $this->assertSame('2027-02', $this->report()['months'][11]['month']);
    }

    public function test_before_the_first_visitor(): void
    {
        $nobody = ['buyers' => 0, 'guests' => 0, 'total' => 0];
        $report = $this->report();
        $this->assertSame(['7', $nobody, null], [$report['period'], $report['people'], $report['before']]);
        $this->assertSame([
            'today' => $nobody,
            'months' => [['label' => 'December 2026', 'month' => '2026-12', 'buyers' => 0, 'guests' => 0, 'total' => 0]],
            'since' => null,
            'timezone' => 'America/Chicago',
        ], array_intersect_key($report, array_flip(['today', 'months', 'since', 'timezone'])));
    }

    public function test_the_last_days_are_compared_with_the_days_before(): void
    {
        $people = function (string $day, int $count): void {
            for ($i = 0; $i < $count; $i++) {
                SiteVisit::create(['visited_on' => $day, 'visitor' => 'ip:'.$i, 'ip_hash' => str_pad((string) $i, 64, '0'), 'kind' => $i ? 'guest' : 'buyer']);
            }
        };
        // Today is December 19: the last 7 days start on the 13th, the 7 days before on the 6th.
        $people('2026-12-19', 2);
        $people('2026-12-13', 4);
        $people('2026-12-12', 3);
        $this->assertNull($this->report()['before'], 'Nobody was counted on December 6 yet.');

        $people('2026-12-06', 1);
        $people('2026-12-05', 5);
        $report = $this->report();
        $this->assertSame([['buyers' => 2, 'guests' => 4, 'total' => 6], 4], [$report['people'], $report['before']]);

        $this->getJson('/api/admin/visitors?period=30')->assertJsonPath('people.total', 15)->assertJsonPath('before', null);
        $this->getJson('/api/admin/visitors?period=year')->assertJsonPath('people.total', 15);
        $this->getJson('/api/admin/visitors?period[]=x')->assertOk()->assertJsonPath('period', '7');
    }

    #[TestWith(['admin@lumiere.test'])]
    #[TestWith(['warehouse@lumiere.test'])]
    #[TestWith(['buyer@lumiere.test'])]
    public function test_only_the_super_admin_sees_the_visitors(string $email): void
    {
        $this->getJson('/api/admin/visitors')->assertUnauthorized();
        $this->actingAs($this->user($email));
        $this->getJson('/api/admin/visitors')->assertForbidden();
    }

    public function test_a_counting_problem_never_closes_the_site(): void
    {
        // An address that cannot be read makes the counter fail.
        $this->at('not an address')->getJson('/api/session')->assertOk();
        $this->at('not an address')->postJson('/api/auth/login', ['email' => 'buyer@lumiere.test', 'password' => 'password'])->assertOk();
        $this->assertNotNull(User::where('email', 'buyer@lumiere.test')->value('last_login_at'));
        $this->assertSame(0, SiteVisit::count());
    }
}
