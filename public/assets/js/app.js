// Redirect to login
document.body.addEventListener("doRedirect", function(evt){
    window.location.href = evt.detail;
});

const LOGIN_URL = '/login';
const LEAD_MS = 7200; // 7200 seconds
const CLOCK_SKEW_TOLERANCE_MS = 60; // Tolerance of clock difference of 60 seconds
const REFRESH_LEAD_MS = (LEAD_MS - CLOCK_SKEW_TOLERANCE_MS) * 1000; // LEAD_MS in milliseconds

function setAuthTokens({ email, uniqid, fingerprint, accessToken, refreshToken, expiresAtMs = 0 }) {
    const resolvedExpMs = expiresAtMs > 0 ? expiresAtMs : LEAD_MS * 1000;

    window.__authStore = {
        ...(window.__authStore || {}),
        email: email || '',
        uniqid: uniqid || '',
        fingerprint: fingerprint || '',
        accessToken: accessToken || '',
        refreshToken: refreshToken || (window.__authStore?.refreshToken || ''),
        expiresAtMs: resolvedExpMs,
    };
}

async function refreshAccessToken() {
    const store = window.__authStore || {};
    const email = store.email || '';
    const password = store.uniqid || '';
    const fingerprint = store.fingerprint || '';
    const refreshToken = store.refreshToken || '';
    if (!refreshToken) {
        throw new Error('Refresh token is not available');
    }

    const formData = new FormData();
    formData.append('refresh_token', refreshToken);

    if (email) {
        formData.append('email', email);
    }
    if (password) {
        formData.append('password', password);
    }
    if (fingerprint) {
        formData.append('fingerprint', fingerprint);
    }

    const res = await fetch('/auth/refresh', {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
        },
        credentials: 'same-origin',
        body: formData,
    });

    if (!res.ok) {
        window.location.assign(LOGIN_URL);
        // throw new Error(`Refresh failed with status ${res.status}`);
    }

    const payload = await res.json();
    const accountData = payload?.data?.account ?? payload?.account ?? {};
    const tokenData = payload?.data?.token ?? payload?.token ?? {};
    const nextAccess = tokenData.access_token || '';
    const nextRefresh = tokenData.refresh_token || refreshToken;
    const nextExpMs = Date.now() + (LEAD_MS * 1000);

    if (!nextAccess) {        
        window.location.assign(LOGIN_URL);
        // throw new Error('Response refresh does not return access_token');
    }

    setAuthTokens({
        email: accountData.email || '',
        uniqid: accountData.uniqid || '',
        fingerprint: accountData.fingerprint || '',
        accessToken: nextAccess,
        refreshToken: nextRefresh,
        expiresAtMs: nextExpMs,
    });

    return nextAccess;
}

const IDLE_TIMEOUT_MS = 5 * 60 * 1000; // 10 minutes of no activity = idle
const IDLE_LOCKED_MS = 8 * 60 * 1000; // 15 minutes of no activity = locked
const LOCK_SCREEN_URL = '/lock-screen';

let refreshTimerId = null;
let idleStopTimerId = null;
let idleLockScreenTimer = null;
let lastActivityAt = Date.now();
let wasIdleOrHidden = false;
let isRedirectingToLockScreen = false;

// If the user returns to the page after the 15 minute limit has passed
function redirectToLockScreen() {    

    const now = Date.now();
    
    if ((now - lastActivityAt) < IDLE_LOCKED_MS) {
        isRedirectingToLockScreen = false;
        return;
    }

    const store = window.__authStore || {};
    const expiresAtMs = Number(store.expiresAtMs || 0);
    const remainingMs = expiresAtMs - now;

    stopRefreshTimer();
    stopIddleTimer();
    stopLockScreenTimer();
    wasIdleOrHidden = false;
    isRedirectingToLockScreen = true;

    if (isRedirectingToLockScreen && remainingMs <= 0) { 
        window.__authStore = null;
        window.location.assign(LOGIN_URL);
    }
    
    window.location.assign(LOCK_SCREEN_URL);
}

function onUserActivity() {
    const now = Date.now();
    const returningFromIdle = wasIdleOrHidden || ((now - lastActivityAt) >= IDLE_TIMEOUT_MS);

    lastActivityAt = now;
    wasIdleOrHidden = false;

    stopIddleTimer();

    idleStopTimerId = setTimeout(() => {
        wasIdleOrHidden = true;
        stopRefreshTimer();
    }, IDLE_TIMEOUT_MS);


    stopLockScreenTimer();

    idleLockScreenTimer = setTimeout(() => {
        redirectToLockScreen();
    }, IDLE_LOCKED_MS);

    if (!document.hidden) {
        scheduleNextRefresh();
        if (returningFromIdle) {
            redirectToLockScreen();
            refreshAccessToken();
        }
    }
}

function stopRefreshTimer() {
    if (refreshTimerId !== null) {
        clearTimeout(refreshTimerId);
        refreshTimerId = null;
    }
}

function stopIddleTimer() {
    if (idleStopTimerId !== null) {
        clearTimeout(idleStopTimerId);
        idleStopTimerId = null;
    }
}

function stopLockScreenTimer() {
    if (idleLockScreenTimer !== null) {
        clearTimeout(idleLockScreenTimer);
        idleLockScreenTimer = null;
    }
}

function scheduleNextRefresh() {
    stopRefreshTimer();
    
    if (document.hidden) return;
    if ((Date.now() - lastActivityAt) >= IDLE_TIMEOUT_MS) return;

    refreshTimerId = setTimeout(() => {
        if (document.hidden || isRedirectingToLockScreen || (Date.now() - lastActivityAt) >= IDLE_TIMEOUT_MS) {
            
            return;
        }

        refreshAccessToken()
            .then(() => {
                scheduleNextRefresh();
            })
            .catch(() => {
                scheduleNextRefresh();
            });
    }, REFRESH_LEAD_MS);
}

function resetIdleWatcher() {
    lastActivityAt = Date.now();

    stopIddleTimer();

    // Turn off the refresh timer exactly when the idle duration is reached
    idleStopTimerId = setTimeout(() => {
        stopRefreshTimer();
    }, IDLE_TIMEOUT_MS);


    stopLockScreenTimer();

    idleLockScreenTimer = setTimeout(() => {
        redirectToLockScreen();
    }, IDLE_LOCKED_MS);

    if (!document.hidden) {
        scheduleNextRefresh();
    }
}

['pointerdown', 'keydown', 'scroll', 'touchstart', 'mousemove'].forEach((eventName) => {
    window.addEventListener(eventName, resetIdleWatcher, { passive: true });
    window.addEventListener(eventName, onUserActivity, { passive: true });
});

document.addEventListener('visibilitychange', () => {

    if (document.hidden) {
        wasIdleOrHidden = true;
        
        stopRefreshTimer();        
    } else {
        resetIdleWatcher();
        onUserActivity();
    }
});

// Start activity monitoring when the script loads
resetIdleWatcher();

// Refresh Token + Lock Screen
document.addEventListener('htmx:configRequest', (event) => {
    
    const store = window.__authStore || {};
    const currentToken = store.accessToken || '';
    const expiresAtMs = Number(store.expiresAtMs || 0);
    const remainingMs = expiresAtMs - Date.now();

    if (currentToken && remainingMs > 0) {

        redirectToLockScreen();

        // If the current token has not expired in time, do not immediately throw it into /login
        if (expiresAtMs > Date.now() && currentToken) {
            const headers = { ...(event.detail.headers || {}) };
            headers['Authorization'] = `Bearer ${currentToken}`;
            if (typeof event.detail.issueRequest === 'function') {
                event.detail.headers = headers;
                event.detail.issueRequest(true);
            }
            return;
        }
        
    } else {
        window.__authStore = null;
        window.location.assign(LOGIN_URL);
    }

    if (currentToken) {
        event.detail.headers['Authorization'] = `Bearer ${currentToken}`;
    }
});



// // Listen for background updates from Electron
// if (window.electronAPI) {
    
//     // Debug Notifications
//     // Example 1: Directing user to a specific route on your PHP server
//     window.electronAPI.sendNotification(
//       'New Message Received', 
//       'Click to view your inbox.', 
//       'http://localhost:8000/monitoring'
//     );

//     // Example 2: Navigating to a settings page
//     window.electronAPI.sendNotification(
//       'Update Available', 
//       'Click here to configure settings.', 
//       'http://localhost:8000/settings'
//     );

//     // Listen for navigation requests from notification clicks
//     window.electronAPI.onNavigate((url) => {
//       console.log('Notification clicked! Navigating with HTMX to:', url);

//       // HTMX smooth content swap without a full browser reload
//       if (window.htmx) {
//         htmx.ajax('GET', url, { target: '#main-content', swap: 'innerHTML' });
//       } else {
//         // Fallback if HTMX isn't initialized yet
//         window.location.href = url;
//       }
//     });
//   }