<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Whether the APP_KEY of this server opens the tax numbers in the database. "amana restore" asks this (docs/10 ADR-042). */
class CheckBackupKey extends Command
{
    /** Not 1: PHP and artisan answer that for every other error. */
    public const OTHER_KEY = 3;

    protected $signature = 'backup:check-key';

    protected $description = 'Check that the APP_KEY can read the tax numbers of the stores';

    public function handle(): int
    {
        $locked = DB::table('companies')->whereNotNull('ein')->pluck('ein');
        $closed = $locked->reject(function (mixed $ein) {
            try {
                Crypt::decryptString((string) $ein);

                return true;
            } catch (DecryptException) {
                return false;
            }
        })->count();

        if ($closed > 0) {
            $this->error($closed.' of '.$locked->count().' tax numbers cannot be read with this APP_KEY.');

            return self::OTHER_KEY;
        }
        $this->info('The APP_KEY reads all tax numbers ('.$locked->count().').');

        return self::SUCCESS;
    }
}
