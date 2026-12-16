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

$userId = Identity::get('uid') ;
$fingerprint = get_device_fingerprint(!config('app.debug'), $userId);
Identity::set(['fingerprint' => $fingerprint]);

$userSession = Identity::get();
// dd($_SESSION);
// dd($userSession);

$email  = isset($userSession['email']) ? (string) $userSession['email'] : '';
$refreshToken = (string) (getIdentityToken('refresh_token') ?? '');
$loginUrl = function_exists('url') ? url('login') : '/login';

if ($email === '' || $refreshToken === '') {
    if (!headers_sent()) {
        header('Location: ' . $loginUrl, true);
    } else {
        echo '<script>window.location.replace(' . json_encode($loginUrl) . ');</script>';
    }
    die;
}
?>
<!DOCTYPE html>
<html lang="<?= config('app.lang', 'en'); ?>" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="htmx-config" content='{"responseHandling": [{"code":".*", "swap": true}]}' /> <!--all responses are swapped-->
    <title>Re-Login | PHP Microdata</title>   
    
    <script src="<?= asset('js/htmx.min.js'); ?>"></script>
    <script defer src="<?= asset('js/alpinejs-cdn.min.js'); ?>"></script>
    <script src="<?= asset('js/tailwindcss.js'); ?>"></script>

    <script>
        (() => {
            const AUTO_REFRESH_INTERVAL_MS = 90 * 1000; // 1,5 minute
            let pendingReloadWhenVisible = false;

            function reloadPageSafely() {
                if (document.hidden) {
                    pendingReloadWhenVisible = true;
                    return;
                }
                window.location.reload();
            }

            setInterval(reloadPageSafely, AUTO_REFRESH_INTERVAL_MS);

            document.addEventListener('visibilitychange', () => {
                if (!document.hidden && pendingReloadWhenVisible) {
                    pendingReloadWhenVisible = false;
                    window.location.reload();
                }
            });
        })();
    </script>

    <style>
        [x-cloak] { display: none !important; }
        .htmx-indicator { display: none; }
        .htmx-request .htmx-indicator { display: inline; }
        .htmx-request.btn-content { display: none; }
    </style>
</head>
<body class="h-full bg-black text-gray-100 font-sans selection:bg-indigo-500/30">

    <div class="min-h-screen flex items-center justify-center relative overflow-hidden px-4">
        <div class="absolute top-0 -left-4 w-72 h-72 bg-indigo-900/20 rounded-full blur-[120px]"></div>
        <div class="absolute bottom-0 -right-4 w-72 h-72 bg-purple-900/20 rounded-full blur-[120px]"></div>

        <div class="max-w-md w-full space-y-8 relative">
            
            <div class="text-center">
                <div class="mx-auto h-12 w-12 bg-indigo-600 rounded-xl flex items-center justify-center mb-4 shadow-lg shadow-indigo-500/20">
                    <svg class="h-8 w-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                </div>
                <h2 class="text-3xl font-bold tracking-tight text-white">PHP <span class="text-indigo-500">Microdata</span></h2>
                <p class="mt-2 text-sm text-gray-500 font-mono">Restricted Access Terminal</p>
            </div>

            <div class="bg-gray-900/50 backdrop-blur-xl border border-gray-800 p-8 rounded-2xl shadow-2xl">
                <form x-data="{ 
                    showError: false, 
                    errorTitle: '',
                    errorMessage: '',
                    handleError(evt) {
                        const xhr = evt.detail.xhr;
                        if (xhr.status !== 200 && xhr.status !== 201) {

                            // Invalid Refresh Token || Empty session
                            const isSessionOrTokenInvalid = [403].includes(xhr.status);
                            if (isSessionOrTokenInvalid) {
                                window.location.assign('/login');
                            }

                            this.showError = true;
                            try {
                                let res = JSON.parse(xhr.responseText);
                                
                                // Capture nested error structures (such as errors.busy or general validation errors)
                                this.errorTitle =  res.message;
                                if (res.errors) {
                                    if (res.errors.busy && Array.isArray(res.errors.busy)) {
                                        this.errorMessage = res.errors.busy.join(', ');
                                    } else {
                                        // Retrieve the first available array/error messages from the errors object
                                        let firstKey = Object.keys(res.errors)[0];
                                        let errVal = res.errors[firstKey];
                                        this.errorMessage = Array.isArray(errVal) ? errVal.join(', ') : errVal;
                                    }
                                } else {
                                    this.errorMessage = res.message || 'An error occurred on the server.';
                                }
                            } catch (e) {
                                this.errorMessage = xhr.responseText || 'An error occurred in the system.';
                            }
                        } else {

                            const RETURN_URL_KEY = '__auth_return_url';

                            function isSafeInternalUrl(url) {
                                if (!url || typeof url !== 'string') return false;
                                try {
                                    const parsed = new URL(url, window.location.origin);
                                    if (parsed.origin !== window.location.origin) return false;
                                    // Avoid looping back to the lock-screen or login page
                                    if (['/lock-screen', '/login'].includes(parsed.pathname)) return false;
                                    return parsed.pathname + parsed.search + parsed.hash;
                                } catch {
                                    return false;
                                }
                            }

                            function getReturnTargetUrl(fallback = '/dashboard') {
                                // 1. Top priority: URL saved before going to /lock-screen or /login
                                const savedUrl = sessionStorage.getItem(RETURN_URL_KEY);
                                const validSaved = isSafeInternalUrl(savedUrl);
                                if (validSaved) return validSaved;

                                // 2. Fallback to document.referrer if it comes from a valid internal page
                                const validReferrer = isSafeInternalUrl(document.referrer);
                                if (validReferrer) return validReferrer;

                                // 3. Default fallback
                                return fallback;
                            }

                            let res = JSON.parse(xhr.responseText);

                            // Successful login: retrieve access token and refresh token from res.data.token
                            const tokenData = res?.data?.token ?? {};
                            const accessToken = tokenData.access_token ?? '';
                            const refreshToken = tokenData.refresh_token ?? '';

                            const lastPageUrl = getReturnTargetUrl('/dashboard');
                            //console.log(`Last visited page URL: ${lastPageUrl}`);

                            window.__authToken = {
                                accessToken,
                                refreshToken,
                                account: res?.data?.account ?? null,
                            };
                            //console.log(accessToken);

                            this.showError = false;
                            this.errorTitle = '';
                            this.errorMessage = '';

                            // Clean the destination URL so that it is not reused in the next login
                            sessionStorage.removeItem(RETURN_URL_KEY);

                            // Redirect to the original page (or /dashboard if it doesn't exist)
                            window.location.replace(lastPageUrl);
                        }
                    }
                }"
                hx-post="/auth/refresh" 
                hx-target="#result" 
                hx-disabled-elt="find button[type='submit']" 
                @htmx::before-request="showError = false" 
                @htmx:after-request="handleError(event)"
                class="space-y-5">

                    <!-- Container to display response error messages from the server -->
                    <div id="result" 
                        x-show="showError" 
                        x-cloak
                        class="mb-6 p-4 rounded-xl bg-red-950/40 border border-red-800/60 text-red-400 text-sm flex items-start space-x-3 shadow-lg shadow-red-950/20 backdrop-blur-sm transition-all duration-300">
                        
                        <!-- Warning Icon -->
                        <svg class="w-5 h-5 mt-0.5 shrink-0 text-red-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path>
                        </svg>

                        <!--Error Message Text -->
                        <div class="flex-1 space-y-1">
                            <p class="font-semibold tracking-wide text-red-300" x-text="errorTitle"></p>
                            <p class="text-red-400/90 leading-relaxed" x-text="errorMessage"></p>
                        </div>
                    </div>
                    
                    <div>
                        <input type="hidden" name="email" value="<?= $email; ?>" autocomplete="off" required />
                        <input type="hidden" name="fingerprint" value="<?= $fingerprint; ?>" autocomplete="off" required />
                        <input type="hidden" name="refresh_token" value="<?= $refreshToken; ?>" autocomplete="off" required />
                    </div>

                    <?php if (config('app.debug')): ?>
                    <div>
                        <label for="unlock-secret-input" class="block text-xs font-semibold text-gray-400 uppercase tracking-wider mb-2">
                            Password
                        </label>
                        <div class="relative">
                            <input id="unlock-secret-input"
                                type="password"
                                name="password"
                                autocomplete="new-password"
                                autocorrect="off"
                                autocapitalize="off"
                                spellcheck="false"
                                data-lpignore="true"
                                data-1p-ignore="true"
                                data-bwignore="true"
                                readonly
                                required
                                class="w-full bg-black/50 border border-gray-700 rounded-xl pl-4 pr-11 py-3 text-white placeholder-gray-600 focus:outline-none focus:ring-2 focus:ring-indigo-500/50 focus:border-indigo-500 transition-all"
                                placeholder="••••••••"
                                onfocus="this.removeAttribute('readonly');"
                                onpointerdown="this.removeAttribute('readonly');" />

                            <button type="button"
                                    aria-label="Tampilkan password"
                                    aria-pressed="false"
                                    onclick="togglePasswordVisibility(this, 'unlock-secret-input')"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-300 focus:outline-none">
                                <!-- Ikon Mata Terbuka (tampil saat mode password tersembunyi) -->
                                <svg data-icon="show" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <!-- Ikon Mata Tertutup (tampil saat mode teks terlihat) -->
                                <svg data-icon="hide" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <?php else: ?>
                    <div>
                        <label for="unlock-key-box" class="block text-xs font-semibold text-gray-400 uppercase tracking-wider mb-2">
                            Password
                        </label>
                        <div class="relative">
                            <input id="unlock-key-box"
                                type="text"
                                name="pass_unlock_field"
                                autocomplete="off"
                                autocorrect="off"
                                autocapitalize="off"
                                spellcheck="false"
                                inputmode="text"
                                data-lpignore="true"
                                data-1p-ignore="true"
                                data-bwignore="true"
                                readonly
                                required
                                style="-webkit-text-security: disc;"
                                class="w-full bg-black/50 border border-gray-700 rounded-xl pl-4 pr-11 py-3 text-white placeholder-gray-600 focus:outline-none focus:ring-2 focus:ring-indigo-500/50 focus:border-indigo-500 transition-all"
                                placeholder="••••••••"
                                onfocus="unlockFieldReady(this);"
                                onpointerdown="unlockFieldReady(this);" />

                            <button type="button"
                                    aria-label="Tampilkan input"
                                    aria-pressed="false"
                                    onclick="toggleSecretMask(this, 'unlock-key-box')"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-200 focus:outline-none">
                                <svg data-icon="show" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg data-icon="hide" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <?php endif; ?>

                    <button type="submit" 
                            class="w-full bg-indigo-600 hover:bg-indigo-500 text-white font-bold py-3 rounded-xl transition-all duration-200 transform active:scale-[0.98] shadow-lg shadow-indigo-600/20 flex items-center justify-center">
                        <span class="htmx-indicator mr-2">
                            <svg class="animate-spin h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                        </span>
                        <span>AUTHENTICATE</span>
                    </button>
                </form>
            </div>

            <p class="text-center text-xs text-gray-600 font-mono">
                &copy; 2026 PMD.IO // SYSTEM_STABLE_V2
            </p>
        </div>

    </div>

    <script>
    document.body.addEventListener('htmx:configRequest', function(event) {
        // const path = event.detail.path || '';
        const token = window.__authToken?.accessToken || '';
        
        if (token) {
            event.detail.headers['Authorization'] = `Bearer ${token}`;
        }
    });

    function unlockFieldReady(inputEl) {
        if (!inputEl) return;
        inputEl.removeAttribute('readonly');
    }

    function toggleSecretMask(buttonEl, inputId) {
        const inputEl = document.getElementById(inputId);
        if (!inputEl || !buttonEl) return;

        unlockFieldReady(inputEl);

        const isMasked = inputEl.style.webkitTextSecurity !== 'none';
        inputEl.style.webkitTextSecurity = isMasked ? 'none' : 'disc';

        buttonEl.setAttribute('aria-pressed', String(isMasked));
        buttonEl.setAttribute('aria-label', isMasked ? 'Sembunyikan input' : 'Tampilkan input');

        const showIcon = buttonEl.querySelector('[data-icon="show"]');
        const hideIcon = buttonEl.querySelector('[data-icon="hide"]');

        if (showIcon) showIcon.classList.toggle('hidden', isMasked);
        if (hideIcon) hideIcon.classList.toggle('hidden', !isMasked);

        inputEl.focus();
    }

    function togglePasswordVisibility(buttonEl, inputId) {
        const inputEl = document.getElementById(inputId);
        if (!inputEl || !buttonEl) return;

        inputEl.removeAttribute('readonly');

        const isRevealed = inputEl.type === 'text';
        inputEl.type = isRevealed ? 'password' : 'text';

        buttonEl.setAttribute('aria-pressed', String(!isRevealed));
        buttonEl.setAttribute('aria-label', !isRevealed ? 'Sembunyikan password' : 'Tampilkan password');

        const showIcon = buttonEl.querySelector('[data-icon="show"]');
        const hideIcon = buttonEl.querySelector('[data-icon="hide"]');

        if (showIcon) showIcon.classList.toggle('hidden', !isRevealed);
        if (hideIcon) hideIcon.classList.toggle('hidden', isRevealed);

        inputEl.focus();
    }
    </script>
</body>
</html>