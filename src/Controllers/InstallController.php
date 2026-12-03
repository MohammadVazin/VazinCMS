<?php
declare(strict_types=1);

namespace VazinCMS\Controllers;

use InvalidArgumentException;
use RuntimeException;
use Throwable;
use VazinCMS\{Security, StandaloneInstallation, UiLocale, View};

final class InstallController
{
    public function handle(): void
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        if (StandaloneInstallation::ready()) {
            header('Location: /login', true, 303);
            return;
        }
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
            header('Allow: GET, HEAD, POST');
            http_response_code(405);
            return;
        }

        $setup = StandaloneInstallation::webSetupPending() ? StandaloneInstallation::webSetup() : null;
        $setupUiLocale = UiLocale::detect() === 'fa' ? 'fa' : 'en';
        $old = [];
        $error = null;
        $available = $setup !== null;
        if (!$available) {
            http_response_code(503);
        } elseif ($method === 'POST') {
            try {
                Security::verifyCsrfToken(self::field('_csrf'));
            } catch (RuntimeException) {
                $error = 'session';
            }
            if ($error === null) {
                $provided = self::field('setup_key');
                if (strlen($provided) > 128 || !hash_equals($setup['key'], $provided)) {
                    http_response_code(403);
                    $error = 'key';
                } else {
                    $old = [
                        'site_name' => self::field('site_name'),
                        'default_locale' => self::field('default_locale'),
                        'name' => self::field('name'),
                        'email' => self::field('email'),
                    ];
                    try {
                        StandaloneInstallation::install(
                            $setup['origin'], $old['name'], $old['email'], self::field('password'),
                            $old['site_name'], $old['default_locale']
                        );
                        // The installed marker is the durable gate even if the host denies unlink.
                        @unlink($setup['path']);
                        unset($_SESSION['_csrf']);
                        header('Location: /login', true, 303);
                        return;
                    } catch (InvalidArgumentException) {
                        http_response_code(422);
                        $error = 'fields';
                    } catch (Throwable $failure) {
                        error_log('[VazinCMS setup] ' . $failure::class);
                        http_response_code(409);
                        $error = 'install';
                    }
                }
            }
        }
        $title = $setupUiLocale === 'fa' ? 'نصب وزین CMS' : 'Install VazinCMS';
        View::render('install', compact('available', 'old', 'error', 'title', 'setupUiLocale'));
    }

    private static function field(string $key): string
    {
        $value = $_POST[$key] ?? null;
        return is_string($value) && strlen($value) <= 1024 ? $value : '';
    }
}
