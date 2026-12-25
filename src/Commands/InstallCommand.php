<?php

namespace Xfix\Deploy\Commands;

use Illuminate\Console\Command;
use Xfix\Deploy\Support\XfixConfig;

class InstallCommand extends Command
{
    protected $signature = 'xfix:install
                            {--force : Overwrite existing generated files}
                            {--non-interactive : Generate .xfixrc.json using defaults without prompts}
                            {--no-server : Skip generating DeploymentApiController, models, migrations, and routes}';

    protected $description = 'Generate .xfixrc.json, .updateignore, DeploymentApiController, models, migrations, and deployment pipeline.';

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        $nonInteractive = (bool) $this->option('non-interactive') || !$this->input->isInteractive();
        $withServer = !$this->option('no-server');

        $this->installConfig($force, $nonInteractive);
        $this->copyStub(__DIR__ . '/../../stubs/.updateignore', base_path('.updateignore'), '.updateignore', $force);
        $this->copyStub(__DIR__ . '/../../stubs/xfix-deploy.yml', base_path('.github/workflows/xfix-deploy.yml'), '.github/workflows/xfix-deploy.yml', $force);

        if ($withServer) {
            $this->installServerComponents($force);
        }

        $this->ensureGitignoreEntries([
            '.xfixrc.json',
            '.last-deploy',
            '.last-deploy-*',
            'deploy.zip',
        ]);

        $this->newLine();
        $this->line('Next steps:');
        $this->line('  1. Edit <comment>.xfixrc.json</comment> with your FTP/SFTP & deployUrl credentials.');
        if ($withServer) {
            $this->line('  2. Run <comment>php artisan migrate</comment> to create cron_jobs, cron_runs, and systemactivities tables.');
        }
        $this->line('  3. Run <comment>xfix run --deploy</comment> (xfix-cli) or <comment>php artisan xfix:deploy</comment>.');

        return self::SUCCESS;
    }

    private function installConfig(bool $force, bool $nonInteractive): void
    {
        $configPath = base_path('.xfixrc.json');
        $examplePath = base_path('.xfixrc-example.json');

        if (is_file($configPath) && !$force) {
            $this->warn('.xfixrc.json already exists. Use --force to overwrite.');
            return;
        }

        $overrides = $nonInteractive ? [] : $this->promptForConfig();
        $config = XfixConfig::defaults($overrides);

        file_put_contents($configPath, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        $this->info('Created .xfixrc.json');

        file_put_contents($examplePath, json_encode(XfixConfig::sanitizedExample($config), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        $this->info('Created .xfixrc-example.json');
    }

    private function installServerComponents(bool $force): void
    {
        $stubsBase = __DIR__ . '/../../stubs';

        $this->copyStub(
            "{$stubsBase}/controllers/DeploymentApiController.php.stub",
            app_path('Http/Controllers/Custom/Api/DeploymentApiController.php'),
            'app/Http/Controllers/Custom/Api/DeploymentApiController.php',
            $force
        );

        foreach (['CronJob', 'CronRun', 'SystemActivity'] as $model) {
            $this->copyStub(
                "{$stubsBase}/models/{$model}.php.stub",
                app_path("Models/{$model}.php"),
                "app/Models/{$model}.php",
                $force
            );
        }

        $this->copyStub(
            "{$stubsBase}/routes/xfix-deploy.php.stub",
            base_path('routes/xfix-deploy.php'),
            'routes/xfix-deploy.php',
            $force
        );

        $existingMigrations = glob(database_path('migrations/*_create_xfix_deploy_tables.php')) ?: [];
        if ($existingMigrations !== [] && !$force) {
            $this->warn('Deployment tables migration already exists. Use --force to overwrite.');
        } else {
            $migrationPath = $existingMigrations[0]
                ?? database_path('migrations/' . date('Y_m_d_His') . '_create_xfix_deploy_tables.php');
            $this->copyStub(
                "{$stubsBase}/migrations/create_xfix_deploy_tables.php.stub",
                $migrationPath,
                'database/migrations/' . basename($migrationPath),
                true
            );
        }
    }

    private function copyStub(string $source, string $destination, string $label, bool $force): void
    {
        if (!is_dir(dirname($destination))) {
            mkdir(dirname($destination), 0755, true);
        }

        if (is_file($destination) && !$force) {
            $this->warn("{$label} already exists. Use --force to overwrite.");
            return;
        }

        copy($source, $destination);
        $this->info("Generated {$label}");
    }

    private function promptForConfig(): array
    {
        $this->info('Configuring Xfix CLI Deployment (.xfixrc.json)');

        return [
            'protocol' => $this->choice('Transfer protocol', ['ftp', 'ftps', 'sftp'], 0),
            'host' => (string) $this->ask('FTP/SFTP host (e.g. ftp.example.com)', ''),
            'username' => (string) $this->ask('FTP/SFTP username', ''),
            'password' => (string) $this->secret('FTP/SFTP password (leave blank to fill later)'),
            'remotePath' => (string) $this->ask('Remote staging path for deploy.zip', 'public_html/storage/files/deploy/'),
            'deployPath' => (string) $this->ask('Remote application root deployPath', 'public_html/'),
            'deployUrl' => (string) $this->ask('Remote deploy webhook URL (e.g. https://example.com/api/v1/deploy)', ''),
            'apiToken' => (string) $this->secret('Deploy API token (leave blank to fill later)'),
            'branch' => (string) $this->ask('Git branch to deploy', 'main'),
            'allowBackup' => $this->confirm('Allow remote backup before extraction?', true),
            'runMigrations' => $this->confirm('Run database migrations after deploy?', true),
            'clearCache' => $this->confirm('Clear Laravel cache after deploy?', true),
            'runComposer' => $this->confirm('Run composer install on remote server?', false),
        ];
    }

    private function ensureGitignoreEntries(array $entries): void
    {
        $gitignorePath = base_path('.gitignore');
        $content = is_file($gitignorePath) ? (string) file_get_contents($gitignorePath) : '';
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $added = [];

        foreach ($entries as $entry) {
            if (!in_array($entry, $lines, true)) {
                $lines[] = $entry;
                $added[] = $entry;
            }
        }

        if ($added !== []) {
            file_put_contents($gitignorePath, rtrim(implode(PHP_EOL, $lines)) . PHP_EOL);
            $this->info('Updated .gitignore with: ' . implode(', ', $added));
        }
    }
}
