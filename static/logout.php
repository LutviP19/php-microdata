<?php

declare(strict_types=1);

use App\Core\Auth\Identity;
use App\Core\Support\Session;
use App\Core\Support\Cookie;


$userSession = Identity::get();
// dd($_SESSION);
// dd($userSession);

$isRemember = Identity::get('isRemember');
$userId = Identity::get('uid');
$fingerprint = get_device_fingerprint(!config('app.debug'), $userId);
Identity::set(['fingerprint' => $fingerprint]);

if (!$isRemember) {
    // delete cache by userId
    delCache("user_abilities:{$userId}");
    delCache("client_token:{$userId}");
    delCache(sessionKeyFormat($userId));

    // Bersihkan indentitas user
    Identity::clear();

    // Bersihkan semua session aktif
    Session::destroy();

    // Bersihkan Cookie
    Cookie::unset('PHPSESSID');
    Cookie::unset(config("session.sess_name"));

    // Bersihkan Refresh token
    $refreshTokenKey = str_replace('session', 'refresh_token', sessionKeyFormat($userId));
    delCache(sessionKeyFormat($refreshTokenKey));
    Cookie::unset('user_id');
}

// set Url redirect sesuai flag isRemember
$loginUrl = !$isRemember ? trim((string) url('/login')) : trim((string) url('/lock-screen'));
if ($loginUrl === '') {
    $loginUrl = !$isRemember ? '/login' : '/lock-screen';
}

if (isHtmx()) {
    // Untuk HTMX, cukup gunakan HX-Redirect saja agar tidak bentrok dengan HX-Trigger / hx-get
    header('HX-Redirect: ' . $loginUrl);
    http_response_code(200);
    exit;
}

// Untuk request biasa/manual: gunakan 302 Found + Location lalu hentikan eksekusi
header('Location: ' . $loginUrl, true, 302);
exit;