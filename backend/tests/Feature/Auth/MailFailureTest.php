<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailQueued;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/**
 * Emails go through the queue. A broken mail setup (here an invalid SMTP
 * scheme, as once in a local .env) must never make applying fail and leave a
 * half-created account behind.
 */
class MailFailureTest extends TestCase
{
    use RefreshDatabase, SeedsDemo;

    public function test_applying_works_even_when_mail_cannot_be_sent(): void
    {
        $this->seedCatalog();
        Notification::swap(new ChannelManager(app())); // real notifications, not the fake
        Storage::fake('local');
        config([
            'queue.default' => 'database',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.scheme' => 'https', // unsupported: sending now would throw
        ]);

        $this->postJson('/api/apply', [
            'store_name' => 'Queue Safe Store', 'business_type' => 'beauty_supply', 'ein' => '12-3456789',
            'certificate' => UploadedFile::fake()->create('cert.pdf', 120, 'application/pdf'),
            'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701',
            'name' => 'Queue Owner', 'email' => 'queue@example.com', 'password' => 'password123', 'attest' => '1',
        ])->assertOk()->assertJsonPath('redirect', '/account');

        $this->assertAuthenticatedAs(User::where('email', 'queue@example.com')->firstOrFail());
        $this->assertDatabaseHas('jobs', ['queue' => 'default']);
        $this->assertTrue(
            DB::table('jobs')->get()->contains(fn ($job) => str_contains($job->payload, class_basename(VerifyEmailQueued::class))),
            'the verification email waits in the queue',
        );
    }
}
