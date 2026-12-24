<?php

namespace Tests\Feature;

use App\Services\ServerInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** The super admin's Server page (docs/10 ADR-033). The numbers are read from copies of the files Linux keeps in /proc. */
class ServerInfoTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        $this->dir = str_replace('\\', '/', sys_get_temp_dir()).'/amana-server-test-'.bin2hex(random_bytes(6));
        $this->linuxFiles();
        $this->actingAs($this->user('owner@lumiere.test'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** What /proc, /sys and /etc/os-release hold on a small Amazon Linux 2023 server. */
    private function linuxFiles(): void
    {
        $put = function (string $file, string $text) {
            File::ensureDirectoryExists(dirname("$this->dir/$file"));
            file_put_contents("$this->dir/$file", $text);
        };

        $put('proc/meminfo', "MemTotal:        1945296 kB\nMemFree:          131780 kB\nMemAvailable:     972412 kB\nBuffers:            2104 kB\nCached:           887660 kB\nActive(anon):     415408 kB\nSwapTotal:       2097148 kB\nSwapFree:        1835004 kB\n");
        $put('proc/stat', "cpu  10132153 290696 3084719 46828483 16683 0 25195 0 0 0\ncpu0 5066076 145348 1542359 23414241 8341 0 12597 0 0 0\nintr 1 2 3\n");
        $cpu = "processor\t: %d\nvendor_id\t: GenuineIntel\nmodel name\t: Intel(R) Xeon(R) Platinum 8259CL CPU @ 2.50GHz\n\n";
        $put('proc/cpuinfo', sprintf($cpu, 0).sprintf($cpu, 1));
        $put('proc/loadavg', "0.52 0.31 0.27 2/187 12345\n");
        $put('proc/uptime', "273913.42 534210.88\n");
        $root = str_replace(' ', '\\040', $this->dir.'/disk');
        $put('proc/mounts', implode("\n", [
            'proc /proc proc rw,nosuid,nodev,noexec,relatime 0 0',
            "/dev/nvme0n1p1 $root xfs rw,noatime,attr2,inode64 0 0",
            "/dev/nvme0n1p128 $root/boot/efi vfat rw 0 0",
            'tmpfs /run tmpfs rw,nosuid,nodev 0 0',
            "/dev/nvme0n1p1 $root/srv/bind xfs rw 0 0",
            "/dev/nvme1n1 $root/data\\040disk ext4 rw,relatime 0 0",
        ])."\n");
        foreach (['disk', 'disk/boot/efi', 'disk/srv/bind', 'disk/data disk'] as $mount) {
            File::ensureDirectoryExists("$this->dir/$mount");
        }

        $processes = [
            1 => ['systemd', 12000, "/usr/lib/systemd/systemd\0--switched-root\0"],
            2 => ['kthreadd', null, ''],
            300 => ['nginx', 4000, "nginx: master process /usr/sbin/nginx\0"],
            301 => ['nginx', 6000, "nginx: worker process\0"],
            400 => ['php-fpm', 30000, "php-fpm: master process (/etc/php-fpm.conf)\0"],
            401 => ['php-fpm', 50000, "php-fpm: pool amana\0"],
            402 => ['php-fpm', 40000, "php-fpm: pool amana\0"],
            500 => ['mariadbd', 180000, "/usr/libexec/mariadbd\0--basedir=/usr\0"],
            600 => ['php', 45000, "/usr/bin/php\0artisan\0queue:work\0--tries=3\0"],
            700 => ['amazon-ssm-agen', 30000, "/usr/bin/amazon-ssm-agent\0"],
        ];
        foreach ($processes as $pid => [$name, $kb, $command]) {
            $put("proc/$pid/status", "Name:\t$name\nState:\tS (sleeping)\n".($kb === null ? '' : "VmRSS:\t   $kb kB\n")."Threads:\t1\n");
            $put("proc/$pid/cmdline", $command);
        }

        $put('sys/devices/virtual/dmi/id/sys_vendor', "Amazon EC2\n");
        $put('sys/devices/virtual/dmi/id/product_name', "t3.small\n");
        $put('etc/os-release', "NAME=\"Amazon Linux\"\nVERSION=\"2023\"\nID=\"amzn\"\nVERSION_ID=\"2023\"\nPRETTY_NAME=\"Amazon Linux 2023.6.20241212\"\n");
    }

    private function server(?string $proc = null): ServerInfo
    {
        return new ServerInfo($proc ?? "$this->dir/proc", "$this->dir/sys", "$this->dir/etc/os-release", sampleMs: 0);
    }

    #[TestWith(['admin@lumiere.test'])]
    #[TestWith(['warehouse@lumiere.test'])]
    #[TestWith(['buyer@lumiere.test'])]
    public function test_only_the_super_admin_gets_in(string $email): void
    {
        $this->actingAs($this->user($email));

        $this->getJson('/api/admin/server')->assertForbidden();
    }

    public function test_guests_do_not_get_in(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/admin/server')->assertUnauthorized();
    }

    public function test_the_page_shows_the_server_and_its_use(): void
    {
        $this->app->instance(ServerInfo::class, $this->server());

        $page = $this->getJson('/api/admin/server')->assertOk();

        $page->assertJsonPath('linux', true)
            ->assertJsonPath('cpu.cores', 2)
            ->assertJsonPath('cpu.model', 'Intel(R) Xeon(R) Platinum 8259CL CPU @ 2.50GHz')
            ->assertJsonPath('cpu.load', [0.52, 0.31, 0.27])
            ->assertJsonPath('memory.total', 1945296 * 1024)
            ->assertJsonPath('memory.used', (1945296 - 972412) * 1024)
            ->assertJsonPath('memory.swap_used', (2097148 - 1835004) * 1024)
            ->assertJsonPath('programs.0', ['name' => 'mariadbd', 'processes' => 1, 'memory' => 180000 * 1024])
            ->assertJsonPath('programs.1', ['name' => 'php-fpm', 'processes' => 3, 'memory' => 120000 * 1024])
            // With SQLite there is no database server to look for.
            ->assertJsonPath('services', [
                ['label' => 'Web server (nginx)', 'running' => true],
                ['label' => 'PHP (php-fpm)', 'running' => true],
                ...(config('database.default') === 'sqlite' ? [] : [['label' => 'Database', 'running' => true]]),
                ['label' => 'Emails (queue worker)', 'running' => true],
            ]);

        $system = collect($page->json('system'))->pluck('value', 'label');
        $this->assertSame('Amazon EC2 · t3.small', $system['Machine']);
        $this->assertSame('Amazon Linux 2023.6.20241212', $system['Operating system']);
        $this->assertStringEndsWith('(3 days 4 hours)', $system['Running since']);
        // A database in memory has no size on the disk.
        $this->assertSame(config('database.default') === 'sqlite' ? ['Photos and documents', 'Logs'] : ['Database', 'Photos and documents', 'Logs'], collect($page->json('site'))->pluck('label')->all());
    }

    public function test_cpu_use_is_the_busy_time_between_two_readings(): void
    {
        // 600 ticks went by, 200 of them idle or waiting for the disk.
        $this->assertSame(66.7, ServerInfo::busy([100, 0, 100, 700, 100, 0, 0, 0], [400, 0, 200, 900, 100, 0, 0, 0]));
        $this->assertNull(ServerInfo::busy([1, 1, 1, 1, 1, 0, 0, 0], [1, 1, 1, 1, 1, 0, 0, 0]));
        // Two readings at the same moment tell nothing.
        $this->assertNull($this->server()->cpu()['percent']);
    }

    public function test_disks_are_listed_once_with_the_site_first(): void
    {
        $disks = $this->server()->disks("$this->dir/disk/var/www/amana/shared/storage", "$this->dir/disk/data disk/backups");

        $this->assertSame(["$this->dir/disk", "$this->dir/disk/data disk"], array_column($disks, 'mount'));
        $this->assertSame(['/dev/nvme0n1p1', '/dev/nvme1n1'], array_column($disks, 'device'));
        $this->assertSame([true, false], array_column($disks, 'site'));
        $this->assertSame([false, true], array_column($disks, 'backups'));
        $this->assertGreaterThan(0, $disks[0]['total']);
        $this->assertSame($disks[0]['total'], $disks[0]['used'] + $disks[0]['free']);
    }

    public function test_a_name_linux_cut_short_is_taken_whole_from_the_command(): void
    {
        $names = array_column($this->server()->programs(), 'name');

        $this->assertSame(['mariadbd', 'php-fpm', 'php', 'amazon-ssm-agent', 'systemd', 'nginx'], $names);
    }

    public function test_a_program_runs_by_its_name_or_its_command(): void
    {
        $server = $this->server();

        $this->assertTrue($server->running('mariadbd'));
        $this->assertFalse($server->running('mysqld'));
        $this->assertTrue($server->running(command: 'artisan queue:work'));
        $this->assertFalse($server->running(command: 'artisan horizon'));
    }

    public function test_it_does_not_guess_when_other_processes_are_hidden(): void
    {
        File::deleteDirectory("$this->dir/proc/1");

        $this->assertNull($this->server()->running('nginx'));
    }

    public function test_without_linux_only_the_disk_of_the_site_is_shown(): void
    {
        $this->app->instance(ServerInfo::class, $this->server("$this->dir/nothing"));

        $this->getJson('/api/admin/server')->assertOk()
            ->assertJsonPath('linux', false)
            ->assertJsonPath('memory', null)
            ->assertJsonPath('cpu.percent', null)
            ->assertJsonPath('services', [])
            ->assertJsonPath('programs', [])
            ->assertJsonCount(1, 'disks')
            ->assertJsonPath('disks.0.site', true);
    }

    public function test_folder_sizes_count_every_file_below(): void
    {
        File::ensureDirectoryExists("$this->dir/files/photos");
        file_put_contents("$this->dir/files/a.txt", str_repeat('a', 100));
        file_put_contents("$this->dir/files/photos/b.webp", str_repeat('b', 50));

        $this->assertSame(150, $this->server()->folderSize("$this->dir/files"));
        $this->assertNull($this->server()->folderSize("$this->dir/missing"));
    }
}
