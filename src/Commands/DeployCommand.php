<?php

namespace Xfix\Deploy\Commands;

use Illuminate\Console\Command;
use Xfix\Deploy\Services\DeployApiTrigger;
use Xfix\Deploy\Services\FtpUploader;
use Xfix\Deploy\Services\PackageBuilder;
use Xfix\Deploy\Support\XfixConfig;

class DeployCommand extends Command
{
    protected $signature = 'xfix:deploy
                            {--config= : Path to .xfixrc.json (defaults to base_path(".xfixrc.json"))}
                            {--full : Package the full project instead of only files changed since .last-deploy}
                            {--branch= : Override git branch from .xfixrc.json}
                            {--dry-run : Build deploy.zip and validate config without uploading or triggering remote deploy}';

    protected $description = 'Package, upload, and trigger remote Laravel deployment using .xfixrc.json.';

    public function handle(
        PackageBuilder $builder,
        FtpUploader $uploader,
        DeployApiTrigger $trigger
    ): int {
        $configPath = $this->option('config') ?: base_path('.xfixrc.json');
        $config = XfixConfig::load($configPath);

        $dryRun = (bool) $this->option('dry-run');
        if (!$dryRun) {
            $config->validateForDeploy();
        }

        $branch = $this->option('branch') ?: $config->get('branch', 'main');
        $full = (bool) $this->option('full');

        $this->info('1/3 Building deployment package...');
        $package = $builder->build(
            base_path(),
            (array) $config->get('exclude', []),
            $full,
            $branch
        );

        $this->line(sprintf(
            '    Mode: %s | Files: %d | Size: %.2f KB | MD5: %s',
            $package['mode'],
            $package['fileCount'],
            $package['sizeBytes'] / 1024,
            $package['hash']
        ));

        if ($dryRun) {
            $this->warn('Dry run enabled: skipping upload and remote API trigger.');
            return self::SUCCESS;
        }

        $this->info('2/3 Uploading deploy.zip via ' . strtoupper((string) $config->get('protocol', 'ftp')) . '...');
        $uploader->upload($package['zipPath'], $config);
        $this->line('    Upload complete.');

        $this->info('3/3 Triggering remote deployment endpoint...');
        $response = $trigger->trigger($config, $package['hash']);
        $this->line('    Remote response: ' . json_encode($response));

        if (!empty($package['commit'])) {
            file_put_contents(base_path('.last-deploy'), $package['commit']);
            $this->line('    Recorded .last-deploy: ' . $package['commit']);
        }

        if ((bool) $config->get('cleanupLocal', true) && is_file($package['zipPath'])) {
            @unlink($package['zipPath']);
            $this->line('    Cleaned up local deploy.zip.');
        }

        $this->info('Deployment pipeline finished successfully.');

        return self::SUCCESS;
    }
}
