<?php
use App\Core\Auth\Identity;

// dd($userData);

// dd(Identity::get());
// dd(decryptData(Identity::get('user_id')));
// dd(Identity::get('uid'));
// dd(Identity::get('authToken'));
// dd(Identity::get('fingerprint'));
// dd(Identity::get('name'));
// dd(Identity::get());
// dd($_SESSION, true);

$isRemember = (bool) Identity::get('isRemember');
$userId = Identity::get('uid');
$fingerprint = get_device_fingerprint(!config('app.debug'), $userId);
Identity::set(['fingerprint' => $fingerprint]);

// $userSession = getAuthSession();
$userSession = Identity::get();
// dd($_SESSION);
// dd($userSession);

$bearerToken = getBearerToken() 
               ?? getIdentityToken() 
               ?? (isset($userSession['authToken']['access_token']) ? $userSession['authToken']['access_token'] : '');
$name = $userSession['name'] ?? Identity::get('name') ?? 'Demo User';
// dd($bearerToken);

$headers = [
    'X-API-KEY'     => str_replace('base64:', '', (string) config('api.key')),
    'Authorization' => 'Bearer ' . (string) ($bearerToken ?? ''),
];

if ($isRemember) {
    // Data from the current authenticated request/session
    $accessToken  = (string) $bearerToken;
    $refreshToken = (string) (getIdentityToken('refresh_token') ?? (isset($userSession['authToken']['refresh_token']) ? $userSession['authToken']['refresh_token'] : ''));
    $expiresInSec = (int) config('session.exptime', 7200);
    $expiresAtMs  = (int) (time() + $expiresInSec) * 1000;

    $authInitPayload = [
        'email'        => $userSession['email'],
        'uniqid'       => $userSession['uniqid'],
        'fingerprint'  => $userSession['fingerprint'],
        'apiKey'       => str_replace('base64:', '', (string) config('api.key')),
        'accessToken'  => $accessToken,
        'refreshToken' => $refreshToken,
        'expiresAtMs'  => $expiresAtMs,
    ];
    // dd($authInitPayload);
}
?>
<!DOCTYPE html>
<html lang="<?= config('app.lang', 'en'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars((string) config('app.name')) ?></title>
    
    <script src="<?= asset('js/tailwindcss.js'); ?>"></script>
    <script defer src="<?= asset('js/alpinejs-cdn.min.js'); ?>"></script>
    <script src="<?= asset('js/htmx.min.js'); ?>"></script>

    <?php if (isset($authInitPayload)): ?>
    <script>
    window.__authStore = <?= json_encode(
        $authInitPayload,
        JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;
    </script>
    <?php endif; ?>

    <style>
        [x-cloak] { display: none !important; }

        /* 1. Desain Global Scrollbar untuk #main-content */
        #main-content::-webkit-scrollbar {
            width: 6px;
        }
        #main-content::-webkit-scrollbar-track {
            background: transparent; 
        }
        #main-content::-webkit-scrollbar-thumb {
            background: #374151;
            border-radius: 10px;
            border: 2px solid transparent;
        }
        #main-content::-webkit-scrollbar-thumb:hover {
            background: #4b5563;
        }
        /* Firefox Support */
        #main-content {
            scrollbar-width: thin;
            scrollbar-color: #374151 transparent;
        }

        /* Custom scrollbar untuk log agar serasi dengan dark mode */
        #log-container::-webkit-scrollbar {
            width: 8px;
        }
        #log-container::-webkit-scrollbar-track {
            background: #2d2d2d;
        }
        #log-container::-webkit-scrollbar-thumb {
            background: #4a4a4a;
            border-radius: 4px;
        }
    </style>
</head>
<body 
    hx-headers='<?= htmlspecialchars((string) json_encode($headers, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>' 
    class="bg-gray-900 text-gray-100 font-sans antialiased overflow-hidden" 
    x-data="{ sidebarOpen: false, openLogout: false, userMenuOpen: false, activePage: '<?= $page ?>' }"
    @popstate.window="
        let path = window.location.pathname.split('/').pop();
        activePage = path || 'dashboard';
    "
    >

    <nav class="bg-gray-800 border-b border-gray-700 px-4 py-3 flex items-center justify-between">
        <div class="flex items-center space-x-3">
            <button @click="sidebarOpen = !sidebarOpen" class="md:hidden text-gray-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
            </button>
            <span class="text-xl font-bold tracking-wider text-indigo-400 uppercase">PHP<span class="text-white text-sm font-light italic">Microdata</span></span>
        </div>

        <div class="flex items-center space-x-4">
            <span class="text-xs bg-green-900 text-green-300 px-2 py-1 rounded-full animate-pulse font-mono">SYSTEM ACTIVE</span>
            
            <div class="relative" x-data="{ userMenuOpen: false }" @click.away="userMenuOpen = false">
                <button 
                    @click="userMenuOpen = !userMenuOpen"
                    class="w-8 h-8 rounded-full bg-indigo-600 flex items-center justify-center text-xs font-bold hover:bg-indigo-500 transition focus:outline-none ring-2 ring-indigo-900">
                    <?= get_initials($name) ?>
                </button>

                <div 
                    x-show="userMenuOpen"
                    x-cloak
                    x-transition:enter="transition ease-out duration-100"
                    x-transition:enter-start="transform opacity-0 scale-95"
                    x-transition:enter-end="transform opacity-100 scale-100"
                    x-transition:leave="transition ease-in duration-75"
                    x-transition:leave-start="transform opacity-100 scale-100"
                    x-transition:leave-end="transform opacity-0 scale-95"
                    class="absolute right-0 mt-2 w-48 bg-gray-900 border border-gray-800 rounded-lg shadow-xl py-2 z-50">
                    
                    <div class="px-4 py-2 border-b border-gray-800 mb-2">
                        <p class="text-xs text-gray-400">Signed in as</p>
                        <p class="text-sm font-semibold text-white truncate">
                            <?= htmlspecialchars($name) ?>
                        </p>
                    </div>

                    <a href="/user-profile" 
                       hx-get="/user-profile" 
                       hx-target="#main-content" 
                       hx-push-url="true"
                       @click="userMenuOpen = false"
                       class="block px-4 py-2 text-sm text-gray-300 hover:bg-indigo-600 hover:text-white transition">
                       My Profile
                    </a>

                    <a href="/user-settings" 
                       hx-get="/user-settings" 
                       hx-target="#main-content" 
                       hx-push-url="true"
                       @click="userMenuOpen = false"
                       class="block px-4 py-2 text-sm text-gray-300 hover:bg-indigo-600 hover:text-white transition">
                       Settings
                    </a>

                    <div class="border-t border-gray-800 mt-2"></div>
                    
                    <button 
                        @click="openLogout = true; userMenuOpen = false" 
                        class="w-full text-left block px-4 py-2 text-sm text-red-400 hover:bg-red-900/30 transition">
                        <?= !empty($isRemember) ? 'Lock Session' : 'Sign Out'; ?>
                    </button>
                </div>
            </div>
        </div>
        
    </nav>

    <div class="flex h-screen overflow-hidden">
        <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'" 
               class="fixed inset-y-0 left-0 z-50 w-64 bg-gray-800 transform transition-transform duration-300 ease-in-out md:relative md:translate-x-0 border-r border-gray-700">

           <div class="flex items-center justify-between px-6 py-5 border-b border-gray-700 md:hidden ">
                <span class="text-xl font-bold text-indigo-400">CRON<span class="text-white font-light">JOB</span></span>
                <button @click="sidebarOpen = false" class="text-gray-400 hover:text-white">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>

            <nav class="mt-10 px-4 space-y-2">
                <button 
                    hx-get="<?= url('dashboard'); ?>" 
                    hx-push-url="true" 
                    hx-target="#main-content" 
                    @click="activePage = 'dashboard'; sidebarOpen = false"
                    :class="activePage === 'dashboard' ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:bg-gray-700/50'"
                    class="w-full flex items-center px-4 py-3 rounded-lg group transition">
                    <svg 
                    :class="activePage === 'dashboard' ? 'text-indigo-400' : ''" 
                    class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    Dashboard
                </button>

                <button 
                    hx-get="<?= url('monitoring'); ?>" 
                    hx-push-url="true" 
                    hx-target="#main-content" 
                    @click="activePage = 'monitoring'; sidebarOpen = false"
                    :class="activePage === 'monitoring' ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:bg-gray-700/50'"
                    class="w-full flex items-center px-4 py-3 rounded-lg group transition">
                    <svg 
                    :class="activePage === 'monitoring' ? 'text-indigo-400' : ''" 
                    class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M22 12h-4l-3 9L9 3l-3 9H2">
                    </path></svg>
                    Monitoring
                </button>

                <button 
                    hx-get="<?= url('settings'); ?>" 
                    hx-push-url="true" 
                    hx-target="#main-content" 
                    @click="activePage = 'settings'; sidebarOpen = false"
                    :class="activePage === 'settings' ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:bg-gray-700/50'"
                    class="w-full flex items-center px-4 py-3 rounded-lg group transition">
                    <svg 
                    :class="activePage === 'settings' ? 'text-indigo-400' : ''" 
                    class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    Settings
                </button>

                <button 
                    hx-get="<?= url('settingsX'); ?>" 
                    hx-target="#main-content" 
                    hx-push-url="true"
                    @click="activePage = 'settingsx'; sidebarOpen = false"
                    :class="activePage === 'settingsx' ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:bg-gray-700/50'"
                    class="w-full flex items-center px-4 py-3 rounded-lg group transition">
                    <svg 
                    :class="activePage === 'settingsx' ? 'text-indigo-400' : ''" 
                    class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    Settings X 
                </button>
            </nav>
        </aside>

        <main class="flex flex-col h-screen w-full overflow-hidden bg-gray-900">
            <div id="main-content" class="flex-1 p-6 pb-10 overflow-y-auto scrollbar-thin scrollbar-thumb-gray-700 scrollbar-track-transparent">
                <?php
                    $viewPath = views_path("partial/{$page}.php");
                    safelyIncludeFile($viewPath);
                ?>
            </div>
        </main>
    </div>

<!-- ModalBox -->
<div 
    x-show="openLogout" 
    x-cloak
    @keydown.escape.window="openLogout = false"
    class="fixed inset-0 z-[100] flex items-center justify-center p-4">
    
    <div 
        x-show="openLogout"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-200"
        @click="openLogout = false"
        class="fixed inset-0 bg-black/80 backdrop-blur-sm"></div>

    <div 
        x-show="openLogout"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="ease-in duration-200"
        class="relative w-full max-w-md p-6 bg-gray-900 border border-gray-800 rounded-2xl shadow-2xl">
        
        <div class="text-center">
            <div class="mx-auto flex items-center justify-center h-14 w-14 rounded-full bg-red-900/20 mb-4 border border-red-900/50">
                <svg class="h-7 w-7 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                </svg>
            </div>
            <h3 class="text-xl font-bold text-white">Konfirmasi Logout</h3>
            <p class="mt-2 text-sm text-gray-400 leading-relaxed">
                Apakah Anda yakin ingin mengakhiri sesi terminal ini? <br>
                Akses ke dashboard akan ditutup.
            </p>
        </div>

        <div class="mt-8 flex space-x-3">
            <button 
                type="button"
                @click="openLogout = false"
                class="flex-1 px-4 py-2.5 text-sm font-medium text-gray-400 bg-gray-800/50 border border-gray-700 rounded-xl hover:bg-gray-800 hover:text-white transition-all duration-200">
                Batalkan
            </button>
            <button 
                type="button" 
                hx-post="<?= attrUrl('/logout') ?>" 
                hx-disabled-elt="this"
                class="flex-1 px-4 py-2.5 text-sm font-medium text-white bg-red-600 rounded-xl hover:bg-red-700 shadow-lg shadow-red-600/30 transition-all duration-200 flex items-center justify-center group">
                <span class="group-[.htmx-request]:hidden">Ya, Keluar</span>
                <svg class="animate-spin h-5 w-5 text-white hidden group-[.htmx-request]:block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
            </button>
        </div>
    </div>
</div>

<!-- App JS Script -->
<script src="<?= asset('js/app.js'); ?>"></script>
<?php if ($isRemember): ?>
    <script src="<?= asset('js/auth-refresh.js'); ?>"></script>
<?php else: ?>
    <script src="<?= asset('js/auth-lock.js'); ?>"></script>
<?php endif; ?>

<script>
// Example - Listen for background updates from Electron
if (window.electronAPI) {
    
    // Debug Notifications
    // Example 1: Directing user to a specific route on your PHP server
    window.electronAPI.sendNotification(
      'New Message Received', 
      'Click to view your inbox.', 
      'http://localhost:8000/monitoring'
    );

    // Example 2: Navigating to a settings page
    window.electronAPI.sendNotification(
      'Update Available', 
      'Click here to configure settings.', 
      'http://localhost:8000/settings'
    );

    // Listen for navigation requests from notification clicks
    window.electronAPI.onNavigate((url) => {
      console.log('Notification clicked! Navigating with HTMX to:', url);

      // HTMX smooth content swap without a full browser reload
      if (window.htmx) {
        htmx.ajax('GET', url, { target: '#main-content', swap: 'innerHTML' });
      } else {
        // Fallback if HTMX isn't initialized yet
        window.location.href = url;
      }
    });
  }
</script>

</body>
</html>