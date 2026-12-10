<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Nightly backup: a database dump (mysqldump on MySQL, a file copy on
 * SQLite) and a zip of uploaded files, written to the backups disk and
 * pruned after config('figureedu.backups.keep_days') days.
 */
class Backup extends Command
{
    protected $signature = 'figureedu:backup {--no-files : Database only} {--connection= : Database connection (default: the app default)}';

    protected $description = 'Back up the database and uploaded files, and delete old backups';

    public function handle(): int
    {
        $disk = Storage::disk(config('figureedu.backups.disk'));
        $stamp = now()->format('Y-m-d_His');
        $tmp = storage_path('app/backup-tmp');
        @mkdir($tmp, 0700, true);

        try {
            $dump = $this->dumpDatabase($tmp.'/database-'.$stamp);
            $disk->putFileAs('', new File($dump), basename($dump));
            $this->info('Database: '.basename($dump).' ('.round(filesize($dump) / 1024).' KB)');
            @unlink($dump);

            if (! $this->option('no-files')) {
                $zip = $this->zipFiles($tmp.'/files-'.$stamp.'.zip');
                $disk->putFileAs('', new File($zip), basename($zip));
                $this->info('Files: '.basename($zip).' ('.round(filesize($zip) / 1024).' KB)');
                @unlink($zip);
            }
        } catch (RuntimeException $e) {
            report($e);
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $cutoff = now()->subDays((int) config('figureedu.backups.keep_days'))->getTimestamp();
        $pruned = 0;
        foreach ($disk->files() as $file) {
            if (preg_match('/^(database|files)-/', $file) && $disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $pruned++;
            }
        }
        $this->info("Pruned {$pruned} old backups.");

        return self::SUCCESS;
    }

    private function dumpDatabase(string $base): string
    {
        $connection = $this->option('connection') ?: config('database.default');
        $config = config('database.connections.'.$connection);

        if ($config['driver'] === 'sqlite') {
            $path = $config['database'];
            if ($path === ':memory:' || ! is_file($path)) {
                throw new RuntimeException('No SQLite file to back up.');
            }
            $out = $base.'.sqlite.gz';
            file_put_contents($out, gzencode((string) file_get_contents($path), 6));

            return $out;
        }

        if (in_array($config['driver'], ['mysql', 'mariadb'], true)) {
            $out = $base.'.sql.gz';
            $result = Process::env(['MYSQL_PWD' => (string) $config['password']])->timeout(1800)->run([
                'sh', '-c', 'mysqldump --single-transaction --quick --routines --no-tablespaces -h "$1" -P "$2" -u "$3" "$4" | gzip > "$5"',
                'sh', $config['host'], (string) $config['port'], $config['username'], $config['database'], $out,
            ]);
            if (! $result->successful() || ! is_file($out) || filesize($out) < 100) {
                throw new RuntimeException('mysqldump failed: '.trim($result->errorOutput()));
            }

            return $out;
        }

        throw new RuntimeException('Unsupported database driver: '.$config['driver']);
    }

    private function zipFiles(string $out): string
    {
        $zip = new ZipArchive;
        if ($zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the files archive.');
        }
        foreach (['app/private', 'app/public'] as $dir) {
            $root = storage_path($dir);
            if (! is_dir($root)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $zip->addFile($file->getPathname(), $dir.'/'.substr($file->getPathname(), strlen($root) + 1));
            }
        }
        $zip->addFromString('README.txt', 'FigureEdu uploaded files, '.now()->toDateTimeString().'. Restore into storage/.');
        $zip->close();

        return $out;
    }
}
