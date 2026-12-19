<?php
declare(strict_types=1);
namespace VazinCMS;

use RuntimeException;

/**
 * An explicitly provisioned, local release service for read-only installations.
 * The application cannot pass a path, command, credential or download address.
 */
final class CoreUpdateBridge
{
    private const SOCKET = '/run/vazincms-update/request.sock';

    public static function configured(): bool
    {
        if (getenv('VAZINCMS_UPDATE_SOCKET') !== self::SOCKET
            || !is_string(getenv('VAZINCMS_STORAGE_PATH')) || getenv('VAZINCMS_STORAGE_PATH') === '') return false;
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        return $host !== '' && rtrim((string) getenv('APP_URL'), '/') === 'https://' . $host;
    }

    public static function available(): bool
    {
        return self::configured() && function_exists('stream_socket_client')
            && @filetype(self::SOCKET) === 'socket' && is_writable(self::SOCKET);
    }

    public static function request(array $release): string
    {
        if (!self::available() || !preg_match('/^12\.0\.[1-9][0-9]{0,3}$/D', $release['version'])
            || !preg_match('/^[0-9a-f]{64}$/D', $release['sha256'])) throw new RuntimeException('Unavailable');
        $id = bin2hex(random_bytes(16));
        $message = json_encode(['id'=>$id, 'from'=>Version::current(), 'version'=>$release['version'],
            'sha256'=>$release['sha256']], JSON_THROW_ON_ERROR) . "\n";
        $socket = @stream_socket_client('unix://' . self::SOCKET, $errno, $error, 3);
        if (!$socket) throw new RuntimeException('Unavailable');
        try {
            stream_set_timeout($socket, 4);
            if (fwrite($socket, $message) !== strlen($message) || fgets($socket, 100) !== "accepted\n") {
                throw new RuntimeException('Not accepted');
            }
        } finally {
            fclose($socket);
        }
        return $id;
    }

    public static function status(): ?array
    {
        if (!self::configured()) return null;
        $path = dirname(self::SOCKET) . '/status.json';
        if (!is_file($path) || is_link($path)) return null;
        $data = json_decode((string) @file_get_contents($path, false, null, 0, 2048), true);
        if (!is_array($data) || !is_string($data['id'] ?? null)
            || !preg_match('/^[0-9a-f]{32}$/D', $data['id'])
            || !is_string($data['version'] ?? null) || !preg_match('/^12\.0\.\d{1,4}$/D', $data['version'])
            || !in_array($data['state'] ?? null, ['pending','applied','failed'], true)) return null;
        return ['id'=>$data['id'], 'version'=>$data['version'], 'state'=>$data['state']];
    }
}
