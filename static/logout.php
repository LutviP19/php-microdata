<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    bp_session_start();
}

// Hancurkan session aktif terlebih dahulu
\App\Core\Support\Session::destroy();

// Jika perlu session ID baru setelah destroy, pastikan session aktif atau kirim header Set-Cookie yang bersih
$oldSessionId = session_id();
if ($oldSessionId !== '') {
    $headers = bp_session_regenerate_id($oldSessionId);
    if (is_array($headers) && $headers !== []) {
        setHeaders($headers);
    }
}

$loginUrl = trim((string) url('/login'));
if ($loginUrl === '') {
    $loginUrl = '/login';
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