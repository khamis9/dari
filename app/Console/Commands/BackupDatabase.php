<?php

namespace App\Console\Commands;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

/**
 * Daily backup (scheduled in routes/console.php), two files in storage/app/private/backups:
 * the database as backup-YYYY-MM-DD-HHMMSS.sql.gz (.sqlite.gz on SQLite) and every uploaded file as
 * backup-YYYY-MM-DD-HHMMSS-files.zip. Both are removed after config('building.backup.keep_days').
 * MySQL/MariaDB use mysqldump; SQLite a consistent copy. Restoring is in docs/DEPLOY.md.
 */
class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Back up the database and the uploaded files, and delete backups older than the retention period';

    public function handle(): int
    {
        $directory = (string) config('building.backup.path');
        File::ensureDirectoryExists($directory, 0750);

        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $stamp = now('Asia/Beirut')->format('Y-m-d-His');

        // Each on its own: a failing database dump must not leave the files without a copy, or the reverse.
        $database = $this->write('Database', fn (): string => match ($driver) {
            'mysql', 'mariadb' => $this->dumpMysql($connection->getConfig(), "{$directory}/backup-{$stamp}.sql.gz"),
            'sqlite' => $this->copySqlite("{$directory}/backup-{$stamp}.sqlite.gz"),
            default => throw new RuntimeException("Backups are not supported for the {$driver} driver."),
        });
        $files = $this->write('Files', fn (): string => $this->zipFiles($directory, "{$directory}/backup-{$stamp}-files.zip"));

        // Old backups are only deleted once today's are safely written.
        if (! $database || ! $files) {
            return self::FAILURE;
        }

        $deleted = $this->prune($directory, (int) config('building.backup.keep_days'));
        $this->info("Old backups deleted: {$deleted}");

        return self::SUCCESS;
    }

    /**
     * Run one part of the backup and report what it wrote, or why it failed.
     *
     * @param  Closure(): string  $backup  returns the file it wrote
     */
    private function write(string $what, Closure $backup): bool
    {
        try {
            $file = $backup();
        } catch (Throwable $e) {
            $this->error("{$what} backup failed: ".$e->getMessage());
            report($e);

            return false;
        }

        $this->info("{$what} backup written: {$file} (".number_format((int) filesize($file)).' bytes)');

        return true;
    }

    /**
     * Every uploaded file: all of storage/app (building photos in public/, announcement photos in
     * private/), except the backups themselves and uploads still waiting for their form to be saved.
     * Paths in the zip are relative to storage/app.
     */
    private function zipFiles(string $directory, string $file): string
    {
        $source = (string) config('building.backup.files');
        $backups = str_replace('\\', '/', (string) realpath($directory)).'/';

        // Written under another name first, so a half-written zip is never taken for a backup.
        $part = $file.'.part';
        $zip = new ZipArchive;

        if ($zip->open($part, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot write {$part}");
        }

        // Also with nothing uploaded yet there is a zip to find (an empty one is never written).
        $zip->addEmptyDir('public');
        $zip->addEmptyDir('private');

        foreach (File::allFiles($source, hidden: true) as $upload) {
            $path = str_replace('\\', '/', $upload->getRelativePathname());

            if (str_starts_with(str_replace('\\', '/', (string) $upload->getRealPath()), $backups)
                || str_starts_with($path, 'private/livewire-tmp/')
                || $upload->getFilename() === '.gitignore') {
                continue;
            }

            if (! $zip->addFile($upload->getPathname(), $path)) {
                throw new RuntimeException("Cannot add {$path} to the backup");
            }
        }

        if (! $zip->close() || ! rename($part, $file)) {
            @unlink($part);

            throw new RuntimeException("Cannot write {$file}");
        }

        return $file;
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

        $backups = [
            ...File::glob($directory.'/backup-*.gz'),
            ...File::glob($directory.'/backup-*.zip'),
            ...File::glob($directory.'/backup-*.part'),
        ];

        foreach ($backups as $backup) {
            if (File::lastModified($backup) < $cutoff) {
                File::delete($backup);
                $deleted++;
            }
        }

        return $deleted;
    }
}
