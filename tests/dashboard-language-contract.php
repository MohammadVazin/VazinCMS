<?php
declare(strict_types=1);

use VazinCMS\UiLocale;

require dirname(__DIR__).'/src/UiLocale.php';

$assert = static function (bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException('Dashboard language check failed: '.$test);
};

UiLocale::boot('en');
UiLocale::adminLabels();
$brand = UiLocale::protect('مدیریت و صفحه');
$html = UiLocale::html('<h1>خوش آمدید، '.$brand.'</h1><label>پروفایل سایت</label><p>نوشته‌ای نامشخص</p>');
$assert(str_contains($html, '<h1>Welcome, مدیریت و صفحه</h1>'), 'owner name unchanged');
$assert(str_contains($html, '<label>Site profile</label>'), 'complete label');
$assert(str_contains($html, '<p>نوشته‌ای نامشخص</p>'), 'no word fragments');
$assert(UiLocale::t('در انتظار بررسی') === 'Pending review', 'review state');
UiLocale::boot('fa');
UiLocale::adminLabels();
$assert(UiLocale::direction() === 'rtl' && UiLocale::html('پروفایل سایت') === 'پروفایل سایت', 'Persian');
echo "DASHBOARD_LANGUAGE=PASS\n";
