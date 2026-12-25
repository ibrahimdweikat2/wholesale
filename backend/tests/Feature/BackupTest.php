<?php

namespace Tests\Feature;

use App\Console\Commands\CheckBackupKey;
use App\Models\AuditLog;
use App\Models\Company;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/** Backups by hand, for the super admin only (docs/10 ADR-031). The server's own part is deploy/server/amana. */
class BackupTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    private const ID = '20261221-083000';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEverything();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'amana-backup-test-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->dir.'/backups', recursive: true);
        config(['backup.dir' => $this->dir.'/backups', 'backup.request' => $this->dir.'/backup-request']);
        $this->travelTo('2026-12-21 12:00:00');
        $this->actingAs($this->user('owner@lumiere.test'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function backup(string $id, bool $full = true): void
    {
        file_put_contents("$this->dir/backups/database-$id.sql.gz", 'the database');
        if ($full) {
            file_put_contents("$this->dir/backups/files-$id.tar.gz", 'all the files');
        }
    }

    private function serverSays(string $state, string $at = 'now', string $reason = '', string $key = ''): void
    {
        file_put_contents("$this->dir/backups/status.json", json_encode(['state' => $state, 'at' => now()->parse($at)->getTimestamp(), 'reason' => $reason, 'cloud' => '', 'key' => $key]));
    }

    private function link(string $id = self::ID, string $part = 'database', string $password = 'password'): string
    {
        return $this->postJson("/api/admin/backups/$id/$part/link", ['password' => $password])->assertOk()->json('url');
    }

    #[TestWith(['admin@lumiere.test'])]
    #[TestWith(['warehouse@lumiere.test'])]
    #[TestWith(['buyer@lumiere.test'])]
    public function test_only_the_super_admin_gets_in(string $email): void
    {
        $this->backup(self::ID);
        $url = $this->link();

        $this->actingAs($this->user($email));
        $this->getJson('/api/admin/backups')->assertForbidden();
        $this->postJson('/api/admin/backups')->assertForbidden();
        $this->postJson('/api/admin/backups/'.self::ID.'/database/link', ['password' => 'password'])->assertForbidden();
        $this->get($url)->assertForbidden();
        $this->assertFileDoesNotExist("$this->dir/backup-request");
    }

    public function test_guests_do_not_get_in(): void
    {
        $this->backup(self::ID);
        $url = $this->link();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/admin/backups')->assertUnauthorized();
        $this->postJson('/api/admin/backups')->assertUnauthorized();
        $this->getJson($url)->assertUnauthorized();
    }

    public function test_the_button_leaves_one_request_for_the_server(): void
    {
        $this->travelBack();
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('status.state', 'idle')->assertJsonPath('overdue', true)->assertJsonPath('last', null);

        $this->postJson('/api/admin/backups')->assertOk()->assertJsonPath('toast.type', 'success');
        $this->assertFileExists("$this->dir/backup-request");
        $this->getJson('/api/admin/backups')->assertJsonPath('status.state', 'waiting');
        $this->postJson('/api/admin/backups')->assertOk()->assertJsonPath('toast.type', 'error');
        $this->assertSame(1, AuditLog::where('action', 'backup.requested')->count());

        // Nothing on the server listens.
        touch("$this->dir/backup-request", time() - 600);
        $this->getJson('/api/admin/backups')->assertJsonPath('status.state', 'stuck');

        // The server took it, and is busy.
        unlink("$this->dir/backup-request");
        $this->serverSays('running');
        $this->postJson('/api/admin/backups')->assertJsonPath('toast.type', 'error');
        $this->assertFileDoesNotExist("$this->dir/backup-request");

        $this->serverSays('failed', reason: 'disk');
        $this->getJson('/api/admin/backups')->assertJsonPath('status.state', 'failed')->assertJsonPath('status.reason', 'disk');
        $this->serverSays('running', '3 hours ago');
        $this->getJson('/api/admin/backups')->assertJsonPath('status.state', 'failed');
        $this->postJson('/api/admin/backups')->assertJsonPath('toast.type', 'success');
    }

    public function test_the_list_is_newest_first_and_skips_other_files(): void
    {
        $this->backup('20261210-083000');
        $this->backup(self::ID, full: false);
        file_put_contents("$this->dir/backups/files-20261221-090000.tar.gz.part", 'half');
        file_put_contents("$this->dir/backups/notes.txt", 'x');

        $this->getJson('/api/admin/backups')->assertOk()
            ->assertJsonCount(2, 'backups')
            ->assertJsonPath('backups.0.id', self::ID)
            ->assertJsonPath('backups.0.at', 'Dec 21, 2026 · 2:30 AM')
            ->assertJsonPath('backups.0.files', null)
            ->assertJsonPath('backups.1.files', 13)
            // The one of an update has no photos, so it does not count.
            ->assertJsonPath('last', 'Dec 10, 2026 · 2:30 AM')
            ->assertJsonPath('overdue', true);

        $this->backup('20261220-083000');
        $this->getJson('/api/admin/backups')->assertJsonPath('overdue', false);
    }

    public function test_a_download_needs_the_password_and_a_fresh_link(): void
    {
        $this->backup(self::ID);
        $this->postJson('/api/admin/backups/'.self::ID.'/files/link', ['password' => 'wrong'])->assertJsonValidationErrorFor('password');
        $this->postJson('/api/admin/backups/'.self::ID.'/files/link')->assertJsonValidationErrorFor('password');

        $this->get('/admin/backups/'.self::ID.'/files')->assertForbidden();
        $url = $this->link(part: 'files');
        $this->get(str_replace('/files?', '/database?', $url))->assertForbidden();

        $this->assertSame('all the files', $this->get($url)->assertOk()->assertDownload('amana-files-'.self::ID.'.tar.gz')->streamedContent());
        $this->assertSame(1, AuditLog::where('action', 'backup.downloaded')->count());

        $this->travel(3)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_only_backups_can_be_downloaded(): void
    {
        file_put_contents("$this->dir/secret.sql.gz", 'x');
        foreach (['20261221-083000/database', '..%2Fsecret/database', self::ID.'/status', self::ID.'%0A/database'] as $path) {
            $status = $this->postJson("/api/admin/backups/$path/link", ['password' => 'password'])->status();
            $this->assertContains($status, [404, 405], $path); // 405: with a slash in it, it is no address of ours
        }
    }

    public function test_the_page_knows_whether_the_last_backup_holds_the_key(): void
    {
        $this->backup(self::ID);
        $this->getJson('/api/admin/backups')->assertJsonPath('status.key', false);
        $this->serverSays('done');
        $this->getJson('/api/admin/backups')->assertJsonPath('status.key', false);
        $this->serverSays('done', key: 'locked');
        $this->getJson('/api/admin/backups')->assertJsonPath('status.key', true);

        // A server where the setup did not run since this was added.
        file_put_contents("$this->dir/backups/status.json", json_encode(['state' => 'done', 'at' => time(), 'reason' => '', 'cloud' => '']));
        $this->getJson('/api/admin/backups')->assertJsonPath('status.state', 'done')->assertJsonPath('status.key', false);
    }

    public function test_a_restore_notices_another_app_key(): void
    {
        $company = Company::firstOrFail();
        $company->update(['ein' => '12-3456789']);
        $this->artisan('backup:check-key')->assertExitCode(0);

        $other = new Encrypter(random_bytes(32), (string) config('app.cipher'));
        DB::table('companies')->where('id', $company->id)->update(['ein' => $other->encryptString('12-3456789')]);
        $this->artisan('backup:check-key')->doesntExpectOutputToContain('12-3456789')->assertExitCode(CheckBackupKey::OTHER_KEY);

        DB::table('companies')->update(['ein' => null]);
        $this->artisan('backup:check-key')->assertExitCode(0);
    }

    public function test_a_server_without_the_setup_says_so(): void
    {
        config(['backup.dir' => $this->dir.'/missing']);

        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('available', false)->assertJsonPath('backups', []);
        $this->postJson('/api/admin/backups')->assertStatus(409);
        $this->assertFileDoesNotExist("$this->dir/backup-request");
    }
}
