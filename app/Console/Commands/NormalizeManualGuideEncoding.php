<?php

namespace App\Console\Commands;

use App\Support\ManualGuides\GuideEncoding;
use ErrorException;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Facades\File;

class NormalizeManualGuideEncoding extends Command
{
    protected $signature = 'manual-guides:normalize-encoding {--check : Check without modifying files}';

    protected $description = 'Check or normalize manual guide Markdown to UTF-8, backing up changed files';

    public function handle(): int
    {
        $directory = resource_path('manual-guides/admin');
        $root = realpath($directory);

        if ($root === false || ! is_dir($root) || is_link($directory)) {
            $this->error('Manual guide directory is missing or is a symbolic link.');

            return self::FAILURE;
        }

        $files = glob($directory.'/*.md');

        if ($files === false || $files === []) {
            $this->error('No manual guide Markdown files found.');

            return self::FAILURE;
        }

        $check = (bool) $this->option('check');
        $backupDirectory = null;
        $changed = 0;

        try {
            foreach ($files as $file) {
                $resolved = realpath($file);
                $name = basename($file);

                if ($resolved === false || dirname($resolved) !== $root || is_link($file) || ! is_file($resolved) || ! is_readable($resolved)) {
                    $this->error("{$name}: refusing an unreadable file or a path outside the guide directory.");

                    return self::FAILURE;
                }

                $source = File::get($resolved);
                $normalized = GuideEncoding::normalize($source);

                if ($source === $normalized) {
                    $this->line("{$name}: UTF-8 OK");

                    continue;
                }

                if ($check) {
                    $this->warn("{$name}: needs UTF-8 conversion");
                    $changed++;

                    continue;
                }

                $permissions = fileperms($resolved);

                if ($permissions === false || ! is_writable(dirname($resolved))) {
                    $this->error("{$name}: cannot replace the guide while preserving its permissions.");

                    return self::FAILURE;
                }

                if ($backupDirectory === null) {
                    $backupDirectory = storage_path('app/private/manual-guide-encoding-backups/'.bin2hex(random_bytes(12)));
                    File::ensureDirectoryExists($backupDirectory, 0700);
                    $this->info("Backups: {$backupDirectory}");
                }

                $backup = $backupDirectory.'/'.$name;

                if (File::put($backup, $source, true) !== strlen($source) || File::get($backup) !== $source) {
                    $this->error("{$name}: backup failed; the guide was not modified.");

                    return self::FAILURE;
                }

                File::replace($resolved, $normalized, $permissions & 0777);

                if (File::get($resolved) !== $normalized) {
                    $this->error("{$name}: conversion could not be verified; original backup: {$backup}");

                    return self::FAILURE;
                }

                $changed++;
                $this->info("{$name}: converted to UTF-8");
            }
        } catch (ErrorException|FileNotFoundException $exception) {
            $this->error('Manual guide encoding operation failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info($check ? "{$changed} guide(s) need conversion." : "Converted {$changed} guide(s).");

        return $check && $changed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
