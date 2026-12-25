<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use RuntimeException;

/** The backups on the server, and asking for a new one (config/backup.php). */
class Backups
{
    /** The server starts within seconds. After this long nothing is listening. */
    private const START_MINUTES = 3;

    /** No backup runs this long: it was cut off, for example by a restart of the server. */
    private const RUN_HOURS = 2;

    public const PARTS = ['database' => '.sql.gz', 'files' => '.tar.gz'];

    /** False on a development machine, and on a server where the setup did not run since this was added. */
    public function available(): bool
    {
        return is_dir($this->dir()) && is_readable($this->dir());
    }

    /** @return bool False when a backup is waiting or running already. */
    public function request(): bool
    {
        if (in_array($this->status()['state'], ['waiting', 'running'], true)) {
            return false;
        }

        if (file_put_contents((string) config('backup.request'), now()->toIso8601String()) === false) {
            throw new RuntimeException('The backup request could not be written.');
        }

        return true;
    }

    /**
     * "key": the last backup holds the APP_KEY, locked with the backup password.
     *
     * @return array{state: 'idle'|'waiting'|'stuck'|'running'|'done'|'failed', at: CarbonImmutable|null, reason: string|null, cloud: string|null, key: bool}
     */
    public function status(): array
    {
        clearstatcache();
        $request = (string) config('backup.request');
        if (is_file($request)) {
            $at = CarbonImmutable::createFromTimestamp((int) @filemtime($request));

            return ['state' => $at->lt(now()->subMinutes(self::START_MINUTES)) ? 'stuck' : 'waiting', 'at' => $at, 'reason' => null, 'cloud' => null, 'key' => false];
        }

        $file = $this->dir().'/status.json';
        $saved = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        $state = is_array($saved) ? ($saved['state'] ?? null) : null;
        if (! is_array($saved) || ! in_array($state, ['running', 'done', 'failed'], true)) {
            return ['state' => 'idle', 'at' => null, 'reason' => null, 'cloud' => null, 'key' => false];
        }

        $at = CarbonImmutable::createFromTimestamp((int) ($saved['at'] ?? 0));
        if ($state === 'running' && $at->lt(now()->subHours(self::RUN_HOURS))) {
            return ['state' => 'failed', 'at' => $at, 'reason' => 'stopped', 'cloud' => null, 'key' => false];
        }

        return ['state' => $state, 'at' => $at, 'reason' => $saved['reason'] ?? null, 'cloud' => $saved['cloud'] ?? null, 'key' => ($saved['key'] ?? null) === 'locked'];
    }

    /**
     * Newest first. A backup without files was made by an update of the site, and holds the database only.
     *
     * @return list<array{id: string, at: CarbonImmutable, database: int|null, files: int|null}>
     */
    public function all(): array
    {
        if (! $this->available()) {
            return [];
        }

        $found = [];
        foreach (scandir($this->dir()) ?: [] as $name) {
            if (preg_match('/^(database|files)-(\d{8}-\d{6})\.(sql|tar)\.gz$/', $name, $m) && $this->path($m[2], $m[1])) {
                $found[$m[2]][$m[1]] = (int) filesize($this->dir().'/'.$name);
            }
        }
        krsort($found);

        return array_map(fn (string $id) => [
            'id' => $id,
            'at' => CarbonImmutable::createFromFormat('Ymd-His', $id, 'UTC') ?: CarbonImmutable::now(),
            'database' => $found[$id]['database'] ?? null,
            'files' => $found[$id]['files'] ?? null,
        ], array_keys($found));
    }

    /** The file of one part of a backup, or null when it is not there (any more). */
    public function path(string $id, string $part): ?string
    {
        if (! preg_match('/^\d{8}-\d{6}$/D', $id) || ! isset(self::PARTS[$part])) {
            return null;
        }
        $path = $this->dir().'/'.$part.'-'.$id.self::PARTS[$part];

        return is_file($path) && is_readable($path) ? $path : null;
    }

    private function dir(): string
    {
        return rtrim((string) config('backup.dir'), '/\\');
    }
}
