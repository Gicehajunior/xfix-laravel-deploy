<?php

namespace Xfix\Deploy\Services;

use GuzzleHttp\Client;
use RuntimeException;
use Xfix\Deploy\Support\XfixConfig;

class DeployApiTrigger
{
    public function trigger(XfixConfig $config, string $zipHash): array
    {
        $deployUrl = (string) $config->get('deployUrl');
        $apiToken = (string) $config->get('apiToken');

        $client = new Client([
            'timeout' => 60,
            'verify' => (bool) $config->get('rejectUnauthorized', false),
        ]);

        $headers = ['Accept' => 'application/json'];
        if ($apiToken !== '') {
            $headers['Authorization'] = 'Bearer ' . $apiToken;
            $headers['X-Deploy-Token'] = $apiToken;
        }

        $payload = [
            'remotePath' => $config->get('remotePath'),
            'deployPath' => $config->get('deployPath'),
            'hash' => $zipHash,
            'allowBackup' => (bool) $config->get('allowBackup', false),
            'runMigrations' => (bool) $config->get('runMigrations', true),
            'clearCache' => (bool) $config->get('clearCache', true),
            'runComposer' => (bool) $config->get('runComposer', false),
            'clientId' => $config->get('clientId', ''),
            'apiKey' => $config->get('apiKey', ''),
            'branch' => $config->get('branch', 'main'),
            'framework' => $config->get('framework', 'laravel'),
        ];

        $response = $client->post($deployUrl, [
            'headers' => $headers,
            'json' => $payload,
        ]);

        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true) ?? ['raw' => (string) $response->getBody()];

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException("Deploy API returned HTTP {$status}");
        }

        return $body;
    }
}
