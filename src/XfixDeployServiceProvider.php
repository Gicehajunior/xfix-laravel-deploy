<?php

namespace Xfix\Deploy;

use Illuminate\Support\ServiceProvider;
use Xfix\Deploy\Commands\DeployCommand;
use Xfix\Deploy\Commands\InstallCommand;

class XfixDeployServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/xfix-deploy.php', 'xfix-deploy');
    }

    public function boot(): void
    {
        $deployRoutes = base_path('routes/xfix-deploy.php');
        if (is_file($deployRoutes)) {
            $this->loadRoutesFrom($deployRoutes);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                DeployCommand::class,
            ]);

            $this->publishes([
                __DIR__ . '/../config/xfix-deploy.php' => config_path('xfix-deploy.php'),
            ], 'xfix-deploy-config');

            $this->publishes([
                __DIR__ . '/../stubs/xfix-deploy.yml' => base_path('.github/workflows/xfix-deploy.yml'),
            ], 'xfix-deploy-pipeline');
        }
    }
}
