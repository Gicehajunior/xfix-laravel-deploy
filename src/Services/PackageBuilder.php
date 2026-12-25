<?php

namespace Xfix\Deploy\Services;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use ZipArchive;

class PackageBuilder
{
    public function build(
        string $basePath,
        array $excludes,
        bool $full = false,
        ?string $branch = null
    ): array {
        $basePath = rtrim($basePath, '/\\');
        $zipPath = $basePath . DIRECTORY_SEPARATOR . 'deploy.zip';

        if (file_exists($zipPath)) {
            @unlink($zipPath);
        }

        $commitSha = $this->currentGitCommit($basePath);
        $files = $this->resolveFiles($basePath, $excludes, $full, $branch);

        if ($files === []) {
            throw new RuntimeException('No deployable files found (nothing changed since .last-deploy, or all files excluded).');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Unable to create deployment archive: {$zipPath}");
        }

        foreach ($files as $relativePath) {
            $fullPath = $basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            if (is_file($fullPath)) {
                $zip->addFile($fullPath, str_replace('\\', '/', $relativePath));
            }
        }

        $zip->close();

        return [
            'zipPath' => $zipPath,
            'fileCount' => count($files),
            'sizeBytes' => filesize($zipPath) ?: 0,
            'hash' => md5_file($zipPath) ?: '',
            'commit' => $commitSha,
            'mode' => ($full || !$this->lastDeployCommit($basePath)) ? 'full' : 'diff',
        ];
    }

    private function resolveFiles(string $basePath, array $excludes, bool $full, ?string $branch): array
    {
        $lastCommit = $full ? null : $this->lastDeployCommit($basePath);
        if ($lastCommit !== null && $this->isGitRepo($basePath)) {
            $targetRef = $branch ?: 'HEAD';
            $cmd = sprintf(
                'git -C %s diff --name-only --diff-filter=ACMR %s %s',
                escapeshellarg($basePath),
                escapeshellarg($lastCommit),
                escapeshellarg($targetRef)
            );
            $output = [];
            $code = 0;
            @exec($cmd, $output, $code);

            if ($code === 0) {
                return array_values(array_filter(
                    array_map(fn ($f) => ltrim(str_replace('\\', '/', trim($f)), '/'), $output),
                    fn ($rel) => $rel !== '' && !$this->isExcluded($rel, $excludes) && is_file($basePath . DIRECTORY_SEPARATOR . $rel)
                ));
            }
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($basePath, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($basePath))), '/');
            if (!$this->isExcluded($rel, $excludes)) {
                $files[] = $rel;
            }
        }

        return $files;
    }

    private function isExcluded(string $relativePath, array $excludes): bool
    {
        foreach ($excludes as $pattern) {
            $pattern = trim(str_replace('\\', '/', (string) $pattern), '/');
            if ($pattern === '') {
                continue;
            }
            if ($relativePath === $pattern || str_starts_with($relativePath, $pattern . '/')) {
                return true;
            }
            if (basename($relativePath) === $pattern) {
                return true;
            }
        }

        return false;
    }

    private function isGitRepo(string $basePath): bool
    {
        return is_dir($basePath . DIRECTORY_SEPARATOR . '.git');
    }

    private function lastDeployCommit(string $basePath): ?string
    {
        $file = $basePath . DIRECTORY_SEPARATOR . '.last-deploy';
        if (!is_file($file)) {
            return null;
        }
        $sha = trim((string) file_get_contents($file));
        return $sha !== '' ? $sha : null;
    }

    private function currentGitCommit(string $basePath): ?string
    {
        if (!$this->isGitRepo($basePath)) {
            return null;
        }
        $sha = @exec(sprintf('git -C %s rev-parse HEAD', escapeshellarg($basePath)));
        return is_string($sha) && trim($sha) !== '' ? trim($sha) : null;
    }
}
