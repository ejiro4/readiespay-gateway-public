<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use ZipArchive;

final class PortalDeployCommand extends Command
{
    protected $signature = 'portal:deploy {zip : Absolute path to the uploaded zip file} {target : Absolute path to the dashboard public_html} {--clean : Empty the target directory before extracting}';

    protected $description = 'Extract a zipped portal dist into the dashboard public_html. One-shot deploy helper.';

    public function handle(): int
    {
        $zipPath = $this->argument('zip');
        $target = rtrim($this->argument('target'), '/');

        if (! is_file($zipPath)) {
            $this->error("Zip not found: {$zipPath}");
            return self::FAILURE;
        }
        if (! is_dir($target)) {
            $this->error("Target not a directory: {$target}");
            return self::FAILURE;
        }

        if ($this->option('clean')) {
            $this->info("Cleaning {$target} …");
            $this->rrmdirContents($target);
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            $this->error("Failed to open zip: {$zipPath}");
            return self::FAILURE;
        }

        $count = $zip->numFiles;
        if (! $zip->extractTo($target)) {
            $zip->close();
            $this->error('Extraction failed.');
            return self::FAILURE;
        }
        $zip->close();

        $this->info("Extracted {$count} entries into {$target}.");
        return self::SUCCESS;
    }

    private function rrmdirContents(string $dir): void
    {
        foreach (new \DirectoryIterator($dir) as $entry) {
            if ($entry->isDot()) {
                continue;
            }
            $path = $entry->getPathname();
            if ($entry->isDir()) {
                $this->rrmdirContents($path);
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }
    }
}
