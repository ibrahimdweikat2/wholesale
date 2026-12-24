<?php

namespace App\Services;

use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * The server the site runs on and how much of it is in use, for the super admin's Server page (docs/10 ADR-033).
 *
 * The numbers come from the files Linux keeps in /proc and /sys: no program is started. On another system, such as a
 * Windows development machine, what needs those files is null.
 */
class ServerInfo
{
    /** File systems of disks. The rest of /proc/mounts (proc, tmpfs, overlay, the small EFI partition…) is left out. */
    private const DISK_TYPES = ['ext2', 'ext3', 'ext4', 'xfs', 'btrfs', 'zfs', 'f2fs', 'nfs', 'nfs4'];

    /** @var list<array{name: string, memory: int, command: string}>|null */
    private ?array $processes = null;

    public function __construct(
        private string $proc = '/proc',
        private string $sys = '/sys',
        private string $osRelease = '/etc/os-release',
        // CPU use is the busy time between two readings this far apart.
        private int $sampleMs = 250,
    ) {}

    public function linux(): bool
    {
        return $this->read('meminfo') !== null;
    }

    /**
     * percent: busy time of all cores together just now. load: the load average of 1, 5 and 15 minutes.
     *
     * @return array{percent: float|null, cores: int|null, model: string|null, load: list<float>|null}
     */
    public function cpu(): array
    {
        $before = $this->cpuTimes();
        if ($before !== null && $this->sampleMs > 0) {
            usleep($this->sampleMs * 1000);
        }
        $after = $before === null ? null : $this->cpuTimes();

        $info = $this->read('cpuinfo') ?? '';
        $cores = preg_match_all('/^processor\s*:/m', $info);
        $model = preg_match('/^model name\s*:\s*(.+)$/m', $info, $m) ? preg_replace('/\s+/', ' ', trim($m[1])) : null;
        $load = $this->read('loadavg');

        return [
            'percent' => $before !== null && $after !== null ? self::busy($before, $after) : null,
            'cores' => $cores ?: null,
            'model' => $model,
            'load' => $load === null ? null : array_map('floatval', array_slice(preg_split('/\s+/', trim($load)) ?: [], 0, 3)),
        ];
    }

    /**
     * The share of the time the processors were busy between two readings of /proc/stat. Waiting for the disk
     * (iowait) counts as idle, as it does in top.
     *
     * @param  list<int>  $before  user, nice, system, idle, iowait, irq, softirq, steal
     * @param  list<int>  $after
     */
    public static function busy(array $before, array $after): ?float
    {
        $total = array_sum($after) - array_sum($before);
        $idle = ($after[3] + $after[4]) - ($before[3] + $before[4]);

        return $total > 0 ? round(max(0, min(100, ($total - $idle) / $total * 100)), 1) : null;
    }

    /**
     * In bytes. used is what programs hold: memory the system only borrows as a cache counts as available.
     *
     * @return array{total: int, used: int, available: int, swap_total: int, swap_used: int}|null
     */
    public function memory(): ?array
    {
        preg_match_all('/^(\w+):\s+(\d+) kB$/m', $this->read('meminfo') ?? '', $m);
        $kb = array_combine($m[1], array_map('intval', $m[2]));
        if (! isset($kb['MemTotal'])) {
            return null;
        }
        // Linux before 3.14 has no MemAvailable.
        $available = $kb['MemAvailable'] ?? ($kb['MemFree'] ?? 0) + ($kb['Buffers'] ?? 0) + ($kb['Cached'] ?? 0);

        return [
            'total' => $kb['MemTotal'] * 1024,
            'used' => max(0, $kb['MemTotal'] - $available) * 1024,
            'available' => $available * 1024,
            'swap_total' => ($kb['SwapTotal'] ?? 0) * 1024,
            'swap_used' => max(0, ($kb['SwapTotal'] ?? 0) - ($kb['SwapFree'] ?? 0)) * 1024,
        ];
    }

    /**
     * The disks, the one with the site first. Without /proc/mounts only the disk of the site. In bytes; free is
     * what the site may still write, so a disk Linux keeps a reserve on counts that reserve as used.
     *
     * @return list<array{mount: string, device: string|null, type: string|null, total: int, used: int, free: int, site: bool, backups: bool}>
     */
    public function disks(string $site, ?string $backups = null): array
    {
        $mounts = [];
        foreach (explode("\n", $this->read('mounts') ?? '') as $line) {
            $f = preg_split('/\s+/', trim($line)) ?: [];
            if (count($f) >= 3 && str_starts_with($f[0], '/') && in_array($f[2], self::DISK_TYPES, true)) {
                $mounts[] = ['mount' => self::unescape($f[1]), 'device' => $f[0], 'type' => $f[2]];
            }
        }
        if ($mounts === []) {
            $real = self::slashes((string) (realpath($site) ?: $site));
            $mounts[] = ['mount' => preg_match('#^[A-Za-z]:/#', $real) ? substr($real, 0, 3) : '/', 'device' => null, 'type' => null];
        }

        // A disk mounted twice (a bind mount) is listed once, by its shortest path.
        usort($mounts, fn (array $a, array $b) => strlen($a['mount']) <=> strlen($b['mount']));
        $once = [];
        foreach ($mounts as $m) {
            $once[$m['device'] ?? $m['mount']] ??= $m;
        }
        $mounts = array_values($once);

        $siteDisk = self::holder($mounts, $site);
        $backupsDisk = $backups === null ? null : self::holder($mounts, $backups);

        $disks = [];
        foreach ($mounts as $i => $m) {
            $total = @disk_total_space($m['mount']);
            $free = @disk_free_space($m['mount']);
            if ($total === false || $free === false || $total <= 0) {
                continue;
            }
            $disks[] = $m + [
                'total' => (int) $total,
                'used' => (int) max(0, $total - $free),
                'free' => (int) $free,
                'site' => $i === $siteDisk,
                'backups' => $i === $backupsDisk,
            ];
        }
        usort($disks, fn (array $a, array $b) => $b['site'] <=> $a['site']);

        return $disks;
    }

    /** @return array{hostname: string, os: string, kernel: string|null, arch: string, machine: string|null, uptime: int|null} */
    public function system(): array
    {
        $release = @file_get_contents($this->osRelease);
        $os = is_string($release) && preg_match('/^PRETTY_NAME="?([^"\n]+)"?$/m', $release, $m) ? $m[1] : null;

        // On EC2 the product name is the instance type, such as t3.small.
        $vendor = $this->read('devices/virtual/dmi/id/sys_vendor', $this->sys);
        $product = $this->read('devices/virtual/dmi/id/product_name', $this->sys);
        $machine = trim(implode(' · ', array_filter([trim((string) $vendor), trim((string) $product)])));

        $uptime = $this->read('uptime');

        return [
            'hostname' => (string) gethostname(),
            'os' => $os ?? trim(php_uname('s').' '.php_uname('r')),
            'kernel' => $this->linux() ? php_uname('r') : null,
            'arch' => php_uname('m'),
            'machine' => $machine !== '' ? $machine : null,
            'uptime' => $uptime === null ? null : (int) (float) $uptime,
        ];
    }

    /**
     * The programs that use the most memory, the processes of one program together. Memory that processes share
     * counts in each of them, so these can add up to more than is in use.
     *
     * @return list<array{name: string, processes: int, memory: int}>
     */
    public function programs(int $limit = 8): array
    {
        $programs = [];
        foreach ($this->processes() as $p) {
            $programs[$p['name']] ??= ['name' => $p['name'], 'processes' => 0, 'memory' => 0];
            $programs[$p['name']]['processes']++;
            $programs[$p['name']]['memory'] += $p['memory'];
        }
        usort($programs, fn (array $a, array $b) => $b['memory'] <=> $a['memory']);

        return array_slice(array_values(array_filter($programs, fn (array $p) => $p['memory'] > 0)), 0, $limit);
    }

    /**
     * Whether a program runs: by its name, or by a part of its command. Null when the processes of other users
     * cannot be seen, and on a system without /proc.
     */
    public function running(?string $name = null, ?string $command = null): ?bool
    {
        if ($this->read('1/status') === null) {
            return null;
        }
        foreach ($this->processes() as $p) {
            if (($name === null || $p['name'] === $name) && ($command === null || str_contains($p['command'], $command))) {
                return true;
            }
        }

        return false;
    }

    /** All files below a folder, in bytes. Null when the folder is not there. */
    public function folderSize(string $dir): ?int
    {
        if (! is_dir($dir)) {
            return null;
        }
        $bytes = 0;
        try {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
            foreach ($files as $file) {
                if ($file->isFile() && ! $file->isLink()) {
                    $bytes += $file->getSize();
                }
            }
        } catch (Throwable) {
            // A folder that cannot be read counts as empty.
        }

        return $bytes;
    }

    /** The database of the site, tables and indexes, in bytes. */
    public function databaseSize(): ?int
    {
        try {
            $db = DB::connection();
            $size = match ($db->getDriverName()) {
                'mysql', 'mariadb' => $db->selectOne('select coalesce(sum(data_length + index_length), 0) as size from information_schema.tables where table_schema = database()')?->size,
                'pgsql' => $db->selectOne('select pg_database_size(current_database()) as size')?->size,
                'sqlite' => is_file((string) $db->getDatabaseName()) ? filesize((string) $db->getDatabaseName()) : null,
                default => null,
            };

            return $size === null || $size === false ? null : (int) $size;
        } catch (Throwable) {
            return null;
        }
    }

    /** Such as "MariaDB 11.4.4". */
    public function databaseVersion(): ?string
    {
        try {
            $db = DB::connection();
            $driver = $db->getDriverName();
            $version = (string) $db->selectOne($driver === 'sqlite' ? 'select sqlite_version() as v' : 'select version() as v')?->v;
        } catch (Throwable) {
            return null;
        }

        return match (true) {
            $driver === 'sqlite' => 'SQLite '.$version,
            $driver === 'pgsql' => preg_replace('/^(PostgreSQL [\d.]+).*$/s', '$1', $version),
            stripos($version, 'mariadb') !== false => 'MariaDB '.preg_replace('/-.*$/', '', $version),
            default => 'MySQL '.$version,
        };
    }

    /** @return list<array{name: string, memory: int, command: string}> */
    private function processes(): array
    {
        if ($this->processes !== null) {
            return $this->processes;
        }
        $this->processes = [];
        foreach (@scandir($this->proc) ?: [] as $pid) {
            if (! ctype_digit($pid) || ($status = $this->read("$pid/status")) === null) {
                continue;
            }
            // Threads of the kernel have no memory of their own (no VmRSS).
            if (preg_match('/^Name:\s*(.+)$/m', $status, $m)) {
                $name = trim($m[1]);
                $command = (string) $this->read("$pid/cmdline");
                // Linux cuts the name after 15 letters; the command has it whole.
                $program = basename(explode("\0", $command)[0]);
                if (strlen($name) === 15 && str_starts_with($program, $name)) {
                    $name = $program;
                }
                $this->processes[] = [
                    'name' => $name,
                    'memory' => preg_match('/^VmRSS:\s*(\d+) kB$/m', $status, $rss) ? (int) $rss[1] * 1024 : 0,
                    'command' => trim(str_replace("\0", ' ', $command)),
                ];
            }
        }

        return $this->processes;
    }

    /** @return list<int>|null */
    private function cpuTimes(): ?array
    {
        if (! preg_match('/^cpu\s+(\d+(?:\s+\d+){3,})/m', $this->read('stat') ?? '', $m)) {
            return null;
        }

        return array_pad(array_map('intval', array_slice(preg_split('/\s+/', $m[1]) ?: [], 0, 8)), 8, 0);
    }

    /**
     * The disk a path is on: the longest mount path it starts with.
     *
     * @param  list<array{mount: string}>  $mounts
     */
    private static function holder(array $mounts, string $path): ?int
    {
        $path = rtrim(self::slashes((string) (realpath($path) ?: $path)), '/').'/';
        // Windows does not tell E:\ from e:\.
        $compare = PHP_OS_FAMILY === 'Windows' ? 'strncasecmp' : 'strncmp';
        $best = null;
        $longest = -1;
        foreach ($mounts as $i => $m) {
            $mount = rtrim(self::slashes($m['mount']), '/').'/';
            if ($compare($path, $mount, strlen($mount)) === 0 && strlen($mount) > $longest) {
                [$best, $longest] = [$i, strlen($mount)];
            }
        }

        return $best;
    }

    /** /proc/mounts writes a space in a path as \040. */
    private static function unescape(string $path): string
    {
        return (string) preg_replace_callback('/\\\\([0-7]{3})/', fn (array $m) => chr((int) octdec($m[1])), $path);
    }

    private static function slashes(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    private function read(string $file, ?string $root = null): ?string
    {
        $path = ($root ?? $this->proc).'/'.$file;
        $text = is_file($path) && is_readable($path) ? @file_get_contents($path) : false;

        return $text === false ? null : $text;
    }
}
