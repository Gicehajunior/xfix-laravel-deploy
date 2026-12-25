<?php

namespace Xfix\Deploy\Services;

use RuntimeException;
use Xfix\Deploy\Support\XfixConfig;

class FtpUploader
{
    public function upload(string $localZipPath, XfixConfig $config): void
    {
        $protocol = strtolower((string) $config->get('protocol', 'ftp'));
        $host = (string) $config->get('host');
        $username = (string) $config->get('username');
        $password = (string) $config->get('password');
        $remotePath = trim(str_replace('\\', '/', (string) $config->get('remotePath')), '/');
        $maxRetries = max(1, (int) $config->get('maxRetries', 3));
        $retryDelayMs = max(500, (int) $config->get('retryDelay', 2000));
        $secure = (bool) $config->get('secure', false);
        $timeoutSec = max(10, (int) ceil(((int) $config->get('readyTimeout', 30000)) / 1000));

        $lastError = null;

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                if ($protocol === 'sftp' || !function_exists('ftp_connect')) {
                    $this->uploadViaCurl($localZipPath, $protocol, $host, $username, $password, $remotePath, $secure, $timeoutSec);
                    return;
                }

                $this->uploadViaFtp($localZipPath, $host, $username, $password, $remotePath, $secure, $timeoutSec);
                return;
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                if ($attempt < $maxRetries) {
                    usleep($retryDelayMs * 1000);
                }
            }
        }

        throw new RuntimeException("Upload failed after {$maxRetries} attempt(s): {$lastError}");
    }

    private function uploadViaFtp(
        string $localZipPath,
        string $host,
        string $username,
        string $password,
        string $remotePath,
        bool $secure,
        int $timeoutSec
    ): void {
        $conn = $secure && function_exists('ftp_ssl_connect')
            ? @ftp_ssl_connect($host, 21, $timeoutSec)
            : @ftp_connect($host, 21, $timeoutSec);

        if (!$conn) {
            throw new RuntimeException("Could not connect to FTP host: {$host}");
        }

        try {
            if (!@ftp_login($conn, $username, $password)) {
                throw new RuntimeException("FTP authentication failed for user: {$username}");
            }

            @ftp_pasv($conn, true);

            $this->ensureRemoteDirectory($conn, $remotePath);
            $remoteFile = ($remotePath !== '' ? $remotePath . '/' : '') . 'deploy.zip';

            if (!@ftp_put($conn, $remoteFile, $localZipPath, FTP_BINARY)) {
                throw new RuntimeException("Failed to upload deploy.zip to {$remoteFile}");
            }
        } finally {
            @ftp_close($conn);
        }
    }

    private function ensureRemoteDirectory($conn, string $remotePath): void
    {
        if ($remotePath === '') {
            return;
        }

        $parts = array_filter(explode('/', $remotePath), fn ($p) => $p !== '');
        $current = '';

        foreach ($parts as $part) {
            $current .= ($current === '' ? '' : '/') . $part;
            if (@ftp_chdir($conn, '/' . $current) === false) {
                @ftp_mkdir($conn, '/' . $current);
            }
        }

        @ftp_chdir($conn, '/');
    }

    private function uploadViaCurl(
        string $localZipPath,
        string $protocol,
        string $host,
        string $username,
        string $password,
        string $remotePath,
        bool $secure,
        int $timeoutSec
    ): void {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Neither ext-ftp nor ext-curl is available for upload.');
        }

        $scheme = $protocol === 'sftp' ? 'sftp' : ($secure ? 'ftps' : 'ftp');
        $url = sprintf('%s://%s/%s/deploy.zip', $scheme, $host, $remotePath);

        $fp = fopen($localZipPath, 'rb');
        if (!$fp) {
            throw new RuntimeException("Unable to open local file: {$localZipPath}");
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_USERPWD => "{$username}:{$password}",
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $fp,
            CURLOPT_INFILESIZE => filesize($localZipPath),
            CURLOPT_FTP_CREATE_MISSING_DIRS => CURLFTP_CREATE_MISSING_DIRS,
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_RETURNTRANSFER => true,
        ]);

        curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        curl_close($ch);
        fclose($fp);

        if ($errno !== 0) {
            throw new RuntimeException("cURL upload error ({$errno}): {$error}");
        }
    }
}
