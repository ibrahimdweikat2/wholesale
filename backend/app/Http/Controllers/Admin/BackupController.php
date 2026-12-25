<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Backups;
use App\Support\Audit;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Backups are made by hand, by the super admin only (docs/10 ADR-031). */
class BackupController extends Controller
{
    /** Days without a full backup before the page warns. */
    private const WARN_DAYS = 7;

    public function index(Backups $backups): JsonResponse
    {
        $status = $backups->status();
        $all = $backups->all();
        $last = collect($all)->firstWhere(fn (array $b) => $b['files'] !== null)['at'] ?? null;

        return $this->page([
            'available' => $backups->available(),
            'status' => ['state' => $status['state'], 'at' => $this->time($status['at']), 'reason' => $status['reason'], 'cloud' => $status['cloud'], 'key' => $status['key']],
            'last' => $this->time($last),
            'overdue' => $last === null || $last->lt(now()->subDays(self::WARN_DAYS)),
            'backups' => array_map(fn (array $b) => ['at' => $this->time($b['at'])] + $b, $all),
            'timezone' => BusinessCalendar::timezone(),
        ]);
    }

    public function store(Backups $backups): JsonResponse
    {
        abort_unless($backups->available(), 409, 'Backups are not set up on this server.');

        if ($backups->request()) {
            Audit::log('backup.requested');
            $this->toast('The backup was started.');
        } else {
            $this->toast('A backup is being made already.', 'error');
        }

        return $this->done();
    }

    /** Asks for the password every time: the file holds the data of all customers. */
    public function link(Request $request, Backups $backups, string $backup, string $part): JsonResponse
    {
        abort_unless($backups->path($backup, $part) !== null, 404);
        $request->validate(['password' => ['required', 'string', 'current_password']], ['password.current_password' => 'This password is not correct.']);

        return $this->done(['url' => URL::temporarySignedRoute('admin.backups.download', now()->addMinutes(2), [
            'backup' => $backup, 'part' => $part, 'user' => $request->user()?->getKey(),
        ])]);
    }

    public function download(Request $request, Backups $backups, string $backup, string $part): BinaryFileResponse
    {
        // The link only works for the person who gave the password.
        abort_unless($request->query('user') === (string) $request->user()?->getKey(), 403);
        $path = $backups->path($backup, $part);
        abort_unless($path !== null, 404);
        Audit::log('backup.downloaded', null, ['file' => basename($path)]);

        return response()->download($path, 'amana-'.basename($path), ['Content-Type' => 'application/gzip', 'Cache-Control' => 'private, no-store']);
    }

    private function time(?CarbonImmutable $at): ?string
    {
        return $at?->setTimezone(BusinessCalendar::timezone())->format('M j, Y · g:i A');
    }
}
