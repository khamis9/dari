<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Daily database backup (scheduled in routes/console.php): a gzipped dump in storage/app/private/backups,
 * named backup-YYYY-MM-DD-HHMMSS.sql.gz (.sqlite.gz on SQLite), and backups older than
 * config('building.backup.keep_days') removed. MySQL/MariaDB use mysqldump; SQLite a consistent copy.
 * Restoring is in docs/DEPLOY.md.
 */
class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Write a gzipped backup of the database and delete backups older than the retention period';

    public function handle(): int
    {
        $directory = (string) config('building.backup.path');
        File::ensureDirectoryExists($directory, 0750);

        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $stamp = now('Asia/Beirut')->format('Y-m-d-His');

        try {
            $file = match ($driver) {
                'mysql', 'mariadb' => $this->dumpMysql($connection->getConfig(), "{$directory}/backup-{$stamp}.sql.gz"),
                'sqlite' => $this->copySqlite("{$directory}/backup-{$stamp}.sqlite.gz"),
                default => throw new RuntimeException("Backups are not supported for the {$driver} driver."),
            };
        } catch (Throwable $e) {
            $this->error('Backup failed: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        $this->info('Backup written: '.$file.' ('.number_format((int) filesize($file)).' bytes)');

        $deleted = $this->prune($directory, (int) config('building.backup.keep_days'));
        $this->info("Old backups deleted: {$deleted}");

        return self::SUCCESS;
    }

    /**
     * mysqldump, streamed into a gzip file. The password goes in a private options file, never on the
     * command line (where other users of the server could see it in the process list).
     *
     * @param  array<string, mixed>  $config
     */
    private function dumpMysql(array $config, string $file): string
    {
        $options = tempnam(sys_get_temp_dir(), 'mysqldump');
        chmod($options, 0600);
        file_put_contents($options, "[client]\npassword=\"".addcslashes((string) ($config['password'] ?? ''), '"\\')."\"\n");

        $command = [
            (string) config('building.backup.mysqldump'),
            '--defaults-extra-file='.$options,
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? 3306),
            '--user='.($config['username'] ?? ''),
            '--single-transaction',  // a consistent snapshot without locking the tables (InnoDB)
            '--quick',
            '--no-tablespaces',      // needs no PROCESS privilege (shared hosting)
            '--default-character-set=utf8mb4',
            (string) $config['database'],
        ];

        if (filled($config['unix_socket'] ?? null)) {
            $command[] = '--socket='.$config['unix_socket'];
        }

        $gz = gzopen($file, 'wb6') ?: throw new RuntimeException("Cannot write {$file}");

        try {
            $process = new Process($command, timeout: 600);
            $process->run(function (string $type, string $output) use ($gz): void {
                if ($type === Process::OUT) {
                    gzwrite($gz, $output);
                }
            });
        } finally {
            gzclose($gz);
            @unlink($options);
        }

        if (! $process->isSuccessful()) {
            @unlink($file);

            throw new RuntimeException(trim($process->getErrorOutput()) ?: 'mysqldump exited with code '.$process->getExitCode());
        }

        return $file;
    }

    /**
     * SQLite: VACUUM INTO writes a consistent copy even while the app is writing, then it is gzipped.
     */
    private function copySqlite(string $file): string
    {
        $copy = substr($file, 0, -3);
        @unlink($copy);

        DB::statement('VACUUM INTO ?', [$copy]);

        $in = fopen($copy, 'rb') ?: throw new RuntimeException("Cannot read {$copy}");
        $gz = gzopen($file, 'wb6') ?: throw new RuntimeException("Cannot write {$file}");
        while (! feof($in)) {
            gzwrite($gz, (string) fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($gz);
        unlink($copy);

        return $file;
    }

    private function prune(string $directory, int $keepDays): int
    {
        $cutoff = Carbon::now()->subDays($keepDays)->getTimestamp();
        $deleted = 0;

        foreach (File::glob($directory.'/backup-*.gz') as $backup) {
            if (File::lastModified($backup) < $cutoff) {
                File::delete($backup);
                $deleted++;
            }
        }

        return $deleted;
    }
}
