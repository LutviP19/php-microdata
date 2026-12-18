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

    // Clear user identity
    Identity::clear();

    // Clean all active sessions
    Session::destroy();

    // Clear Cookies
    Cookie::unset('PHPSESSID');
    Cookie::unset(config("session.sess_name"));

    // Clean Refresh token
    $oldRefreshTokenKey = str_replace('session', 'refresh_token', sessionKeyFormat($userId));
    delCache($oldRefreshTokenKey);
    Cookie::unset('user_id');
}

// set the redirect URL according to the isRemember flag
$loginUrl = !$isRemember ? trim((string) url('/login')) : trim((string) url('/lock-screen'));
if ($loginUrl === '') {
    $loginUrl = !$isRemember ? '/login' : '/lock-screen';
}

if (isHtmx()) {
    // For HTMX, just use HX-Redirect so it doesn't conflict with HX-Trigger /hx-get
    header('HX-Redirect: ' . $loginUrl);
    http_response_code(200);
    exit;
}

// For regular/manual requests: use 302 Found + Location then stop execution
header('Location: ' . $loginUrl, true, 302);
exit;