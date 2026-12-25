# Xfix Laravel Deploy

Zero-friction Laravel deployment pipeline configured via `.xfixrc.json`, with an Artisan installer, packager, FTP/SFTP uploader, and GitHub Actions workflow.

## Installation

```bash
composer require xfix/laravel-deploy
```

The package auto-registers its service provider via Laravel package discovery. For older Laravel versions, add the provider to `config/app.php`:

```php
'providers' => [
    // ...
    Xfix\Deploy\XfixDeployServiceProvider::class,
],
```

## Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag=xfix-deploy-config
```

Then run the installer to generate `.xfixrc.json`, `.updateignore`, and the GitHub Actions workflow:

```bash
php artisan xfix:install
```

### Interactive install

```bash
php artisan xfix:install
```

Prompts for protocol, host, credentials, remote paths, deploy URL, and deploy options.

### Non-interactive install

```bash
php artisan xfix:install --non-interactive
```

Generate defaults without prompts.

### Skip server components

```bash
php artisan xfix:install --no-server
```

Skips `DeploymentApiController`, models, migrations, and routes generation.

### Force overwrite

```bash
php artisan xfix:install --force
```

Overwrites existing generated files.

## Deployment

### Basic deploy

```bash
php artisan xfix:deploy
```

Packages changed files since the last deploy (`.last-deploy`), uploads `deploy.zip` via FTP/SFTP, and triggers the remote deployment endpoint.

### Full deploy (package everything)

```bash
php artisan xfix:deploy --full
```

Packages the entire project instead of only changed files.

### Dry run

```bash
php artisan xfix:deploy --dry-run
```

Builds `deploy.zip` and validates config without uploading or triggering the remote API.

### Custom config path

```bash
php artisan xfix:deploy --config=/path/to/.xfixrc.json
```

### Override branch

```bash
php artisan xfix:deploy --branch=develop
```

## `.xfixrc.json` configuration

```json
{
    "protocol": "ftp",
    "host": "ftp.example.com",
    "username": "deploy_user",
    "password": "",
    "apiToken": "",
    "remotePath": "public_html/storage/files/deploy/",
    "deployPath": "public_html/",
    "deployUrl": "https://example.com/api/v1/deploy",
    "branch": "main",
    "allowBackup": true,
    "runMigrations": true,
    "clearCache": true,
    "runComposer": false,
    "secure": false,
    "rejectUnauthorized": false,
    "maxRetries": 3,
    "retryDelay": 2000,
    "cleanupLocal": true,
    "clientId": "",
    "apiKey": "",
    "framework": "laravel",
    "exclude": [
        "tests",
        "resources",
        "vendor",
        "database",
        "node_modules",
        ".git",
        ".env",
        ".xfixrc.json",
        "deploy.zip"
    ]
}
```

### Required fields for deploy

- `host`
- `username`
- `remotePath`
- `deployPath`
- `deployUrl`

### Protocol options

- `ftp` — standard FTP (uses PHP FTP extension if available, falls back to cURL)
- `ftps` — FTP over SSL/TLS
- `sftp` — SSH File Transfer Protocol (via cURL)

## GitHub Actions

Publish the workflow file:

```bash
php artisan vendor:publish --tag=xfix-deploy-pipeline
```

This creates `.github/workflows/xfix-deploy.yml`. The workflow runs on push to `main`, `master`, or `develop`, and supports `workflow_dispatch` with a `full` input.

Set the `XFIXRC_JSON` repository secret to your `.xfixrc.json` contents so the workflow can materialize the config at runtime.

## Commands

| Command                      | Description                                                                   |
| ---------------------------- | ----------------------------------------------------------------------------- |
| `php artisan xfix:install` | Generate `.xfixrc.json`, `.updateignore`, pipeline, and server components |
| `php artisan xfix:deploy`  | Package, upload, and trigger remote deployment                                |

### `xfix:install` options

| Option                | Description                                                |
| --------------------- | ---------------------------------------------------------- |
| `--force`           | Overwrite existing generated files                         |
| `--non-interactive` | Generate `.xfixrc.json` using defaults without prompts   |
| `--no-server`       | Skip generating controller, models, migrations, and routes |

### `xfix:deploy` options

| Option        | Description                                              |
| ------------- | -------------------------------------------------------- |
| `--config=` | Path to `.xfixrc.json`                                 |
| `--full`    | Package full project instead of changed files only       |
| `--branch=` | Override git branch from `.xfixrc.json`                |
| `--dry-run` | Build package and validate without upload or API trigger |

## Service stubs

Running `xfix:install` (without `--no-server`) publishes:

- `app/Http/Controllers/Custom/Api/DeploymentApiController.php` — remote deployment webhook controller
- `app/Models/CronJob.php`, `app/Models/CronRun.php`, `app/Models/SystemActivity.php` — deployment tracking models
- `database/migrations/*_create_xfix_deploy_tables.php` — `cron_jobs`, `cron_runs`, `systemactivities` tables
- `routes/xfix-deploy.php` — deployment route registration

## Requirements

- PHP `^8.2`
- `ext-zip`
- `guzzlehttp/guzzle` `^7.0`
- `illuminate/console` `^10.0\|^11.0\|^12.0`
- `illuminate/support` `^10.0\|^11.0\|^12.0`

## License

MIT License
