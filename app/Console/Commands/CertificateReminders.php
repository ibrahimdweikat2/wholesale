<?php

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Models\BusinessDocument;
use App\Notifications\Mailer;
use Illuminate\Console\Command;

/** Email stores 30 days before their resale certificate expires; mark expired ones (docs/01 §4). */
class CertificateReminders extends Command
{
    protected $signature = 'accounts:certificate-reminders';

    protected $description = 'Warn stores about expiring resale certificates';

    public function handle(): int
    {
        BusinessDocument::where('status', DocumentStatus::Accepted)
            ->whereDate('expires_at', '<', now()->toDateString())
            ->update(['status' => DocumentStatus::Expired]);

        $due = BusinessDocument::with('company')
            ->where('status', DocumentStatus::Accepted)
            ->whereDate('expires_at', now()->addDays(30)->toDateString())
            ->get();

        foreach ($due as $doc) {
            if ($doc->company->status === CompanyStatus::Approved) {
                Mailer::certificateExpiring($doc->company, $doc->expires_at->format('M j, Y'));
            }
        }

        $this->info($due->count().' reminders sent.');

        return self::SUCCESS;
    }
}
