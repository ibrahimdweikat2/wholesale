<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Backups;
use App\Services\ServerInfo;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonInterval;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** The server and how much of its processors, memory and disks is in use, for the super admin (docs/10 ADR-033). */
class ServerController extends Controller
{
    /** Counting the size of the folders takes a moment, so it is done again only this often. */
    private const SIZES_MINUTES = 10;

    public function __invoke(Request $request, ServerInfo $server, Backups $backups): JsonResponse
    {
        $timezone = BusinessCalendar::timezone();
        $linux = $server->linux();
        $cpu = $server->cpu();
        $system = $server->system();
        $local = $this->localDatabase();
        $database = $server->databaseVersion();
        // Such as nginx/1.26.3, from fastcgi_params.
        $webServer = $request->server('SERVER_SOFTWARE');
        $where = match ($local) {
            true => ', on this server',
            false => ', on another server',
            null => '',
        };

        $booted = $system['uptime'] === null ? null : now()->subSeconds($system['uptime']);
        $release = basename(dirname(base_path()));
        $released = preg_match('/^\d{8}-\d{6}$/D', $release) ? CarbonImmutable::createFromFormat('Ymd-His', $release, 'UTC') : null;

        $databaseRunning = $server->running('mariadbd');
        if ($databaseRunning === false) {
            $databaseRunning = $server->running('mysqld');
        }

        return $this->page([
            'linux' => $linux,
            'cpu' => $cpu,
            'memory' => $server->memory(),
            'disks' => $server->disks(storage_path(), $backups->available() ? (string) config('backup.dir') : null),
            'programs' => $server->programs(),
            'services' => $linux ? [
                ['label' => 'Web server (nginx)', 'running' => $server->running('nginx')],
                ['label' => 'PHP (php-fpm)', 'running' => $server->running('php-fpm')],
                ...($local ? [['label' => 'Database', 'running' => $databaseRunning]] : []),
                ['label' => 'Emails (queue worker)', 'running' => $server->running(command: 'artisan queue:work')],
            ] : [],
            'system' => $this->rows([
                'Host name' => $system['hostname'],
                'Machine' => $system['machine'],
                'Operating system' => $system['os'],
                'Kernel' => $system['kernel'],
                'Processor' => $cpu['model'],
                'Cores' => $cpu['cores'],
                'Architecture' => $system['arch'],
                'Running since' => $booted ? $this->time($booted, $timezone).' ('.CarbonInterval::seconds((int) $system['uptime'])->cascade()->forHumans(['parts' => 2]).')' : null,
                'Site version installed' => $released ? $this->time($released, $timezone) : null,
            ]),
            'software' => $this->rows([
                'Web server' => is_string($webServer) ? $webServer : null,
                'PHP' => PHP_VERSION,
                'Laravel' => app()->version(),
                'Database' => $database ? $database.$where : null,
                'PHP memory per request' => ini_get('memory_limit') ?: null,
                'Largest file upload' => ini_get('upload_max_filesize') ?: null,
            ]),
            'site' => Cache::remember('admin.server.sizes', now()->addMinutes(self::SIZES_MINUTES), fn () => array_values(array_filter([
                ['label' => 'Database', 'bytes' => $server->databaseSize()],
                ['label' => 'Photos and documents', 'bytes' => $server->folderSize(storage_path('app'))],
                ['label' => 'Backups', 'bytes' => $backups->available() ? array_sum(array_map(fn (array $b) => ($b['database'] ?? 0) + ($b['files'] ?? 0), $backups->all())) : null],
                ['label' => 'Logs', 'bytes' => $server->folderSize(storage_path('logs'))],
            ], fn (array $size) => $size['bytes'] !== null))),
            'measured' => now()->setTimezone($timezone)->format('g:i:s A'),
            'timezone' => $timezone,
        ]);
    }

    /** Whether MariaDB or MySQL runs on this same server, or elsewhere (RDS). Null for another database, such as SQLite. */
    private function localDatabase(): ?bool
    {
        $connection = (array) config('database.connections.'.config('database.default'));
        if (! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            return null;
        }

        return ($connection['unix_socket'] ?? '') !== '' || in_array($connection['host'] ?? '', ['localhost', '127.0.0.1', '::1'], true);
    }

    /**
     * @param  array<string, string|int|null>  $rows
     * @return list<array{label: string, value: string}>
     */
    private function rows(array $rows): array
    {
        $list = [];
        foreach ($rows as $label => $value) {
            if ($value !== null && $value !== '') {
                $list[] = ['label' => $label, 'value' => (string) $value];
            }
        }

        return $list;
    }

    private function time(CarbonInterface $at, string $timezone): string
    {
        return $at->copy()->setTimezone($timezone)->format('M j, Y · g:i A');
    }
}
