<?php

namespace Xfix\Deploy\Support;

use RuntimeException;

class XfixConfig
{
    public function __construct(public readonly array $data)
    {
    }

    public static function load(string $path): self
    {
        if (!is_file($path)) {
            throw new RuntimeException("Configuration file not found: {$path}. Run `php artisan xfix:install` first.");
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Invalid JSON in {$path}: " . json_last_error_msg());
        }

        return new self(array_merge(self::defaults(), $decoded));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function validateForDeploy(): void
    {
        $required = ['host', 'username', 'remotePath', 'deployPath', 'deployUrl'];
        $missing = array_filter($required, fn (string $k) => empty($this->data[$k]));

        if ($missing !== []) {
            throw new RuntimeException(
                'Missing required .xfixrc.json fields: ' . implode(', ', $missing)
            );
        }
    }

    public static function defaults(array $overrides = []): array
    {
        $defaults = [
            'protocol' => 'ftp',
            'host' => '',
            'username' => '',
            'password' => '',
            'apiToken' => '',
            'remotePath' => '',
            'deployPath' => '',
            'branch' => 'main',
            'cleanupLocal' => true,
            'secure' => false,
            'rejectUnauthorized' => false,
            'maxRetries' => 3,
            'readyTimeout' => 30000,
            'retryFactor' => 2,
            'retryDelay' => 2000,
            'retryMinTimeout' => 2000,
            'verbose' => false,
            'deployUrl' => '',
            'allowBackup' => true,
            'runMigrations' => true,
            'clearCache' => true,
            'runComposer' => false,
            'clientId' => '',
            'apiKey' => '',
            'framework' => 'laravel',
            'obfuscateJs' => false,
            'obfuscatePhp' => false,
            'jsSrcPath' => 'public/js',
            'jsDestPath' => 'public/orig',
            'preserveOriginal' => 'public/original_js_asset_folder',
            'domainLock' => [
                'http://localhost',
                'http://127.0.0.1',
            ],
            'domainLockRedirectUrl' => '',
            'exclude' => [
                'tests',
                'resources',
                'vendor.js',
                'vendor',
                'database',
                'node_modules',
                '.git',
                '.env',
                '.xfixrc.json',
                'deploy.zip',
            ],
        ];

        return array_merge($defaults, $overrides);
    }

    public static function sanitizedExample(array $config): array
    {
        $example = $config;
        foreach (['password', 'apiToken', 'apiKey', 'clientId'] as $secretKey) {
            if (array_key_exists($secretKey, $example)) {
                $example[$secretKey] = '';
            }
        }

        return $example;
    }
}
