// Redirect to login
document.body.addEventListener("doRedirect", function(evt){
    window.location.href = evt.detail;
});

const LOGIN_URL = '/login';
const LOCK_SCREEN_URL = '/lock-screen';

const LEAD_MS = 7200; // 7200 seconds
const CLOCK_SKEW_TOLERANCE_MS = 60; // Tolerance of clock difference of 60 seconds
const REFRESH_LEAD_MS = (LEAD_MS - CLOCK_SKEW_TOLERANCE_MS) * 1000; // LEAD_MS in milliseconds

const IDLE_TIMEOUT_MS = 10 * 60 * 1000; // 10 minutes of no activity = idle
const IDLE_LOCKED_MS = 15 * 60 * 1000; // 15 minutes of no activity = locked
const RETURN_CHECK_COOLDOWN_MS = 250;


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
    const now = Date.now();
    const store = window.__authStore || {};
    const email = store.email || '';
    const password = store.uniqid || '';
    const fingerprint = store.fingerprint || '';
    const refreshToken = store.refreshToken || '';

    if (!refreshToken) {
        window.location.assign(LOGIN_URL);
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


let refreshTimerId = null;
let idleStopTimerId = null;
let idleLockScreenTimer = null;
let lastActivityAt = Date.now();
let wasIdleOrHidden = false;
let isRedirectingToLockScreen = false;
let lastReturnCheckAt = 0;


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

// On mouse/keyboard has activity
function onUserActivity() {

    const now = Date.now();
    // Save the previous activity timestamp BEFORE lastActivityAt is updated
    const oldLastActivityAt = lastActivityAt;
    const idleDurationMs = now - oldLastActivityAt;

    const exceededIdleTimeout = idleDurationMs >= IDLE_TIMEOUT_MS;
    const exceededLockTimeout = idleDurationMs >= IDLE_LOCKED_MS;
    const returningFromIdle = wasIdleOrHidden && exceededIdleTimeout;

    const store = window.__authStore || {};
    const expiresAtMs = Number(store.expiresAtMs || 0);
    const remainingMs = Math.max(0, expiresAtMs - now);

    // Update lastActivityAt to the current activity time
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
        if (exceededLockTimeout) {
            redirectToLockScreen();
            return;
        }

        scheduleNextRefresh();

        // Only refresh token if it returns from idle/hidden, has not passed the stop-refresh limit,
        // and the token's remaining lifespan is still there
        if (returningFromIdle && remainingMs > 0) {
            refreshAccessToken().catch(() => {});
        }
    }
}

// While window get focus
function handleWindowReturn(source = 'unknown') {    

    if (isRedirectingToLockScreen) return;
    if (document.hidden) return;

    const now = Date.now();
    // If visibilitychange has just started, ignore the focus that comes next
    if (source === 'focus' && (now - lastReturnCheckAt) < RETURN_CHECK_COOLDOWN_MS) {
        return;
    }
    // Prevent double execution if visibilitychange and focus are called close together
    if ((now - lastReturnCheckAt) < RETURN_CHECK_COOLDOWN_MS) {
        return;
    }
    lastReturnCheckAt = now;

    const idleDurationMs = now - lastActivityAt;
    const exceededLockTimeout = idleDurationMs >= IDLE_LOCKED_MS;
    const exceededIdleTimeout = idleDurationMs >= IDLE_TIMEOUT_MS;

    if (exceededLockTimeout) {
        stopLockScreenTimer();
        redirectToLockScreen();
        return;
    }

    if (wasIdleOrHidden && exceededIdleTimeout) {
        wasIdleOrHidden = false;
        refreshAccessToken().catch(() => {});
    }
}

function scheduleNextRefresh() {
    stopRefreshTimer();
    
    if (document.hidden) return;
    if ((Date.now() - lastActivityAt) >= IDLE_TIMEOUT_MS) return;

    refreshTimerId = setTimeout(() => {
        if (document.hidden || isRedirectingToLockScreen || (Date.now() - lastActivityAt) >= IDLE_TIMEOUT_MS) {
            stopRefreshTimer();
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
    
    // Turn off the refresh timer exactly when the idle duration is reached
    stopIddleTimer();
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

// 1. User activity directly within the page
['pointerdown', 'keydown', 'scroll', 'touchstart', 'mousemove'].forEach((eventName) => {
    window.addEventListener(eventName, onUserActivity, { passive: true });
});

// 2. Losing window focus
window.addEventListener('blur', () => {
    if (isRedirectingToLockScreen) return;
    wasIdleOrHidden = true;
    stopRefreshTimer();
});

// 3. Return to the tab /window
document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        wasIdleOrHidden = true;
        stopRefreshTimer();
    } else {
        handleWindowReturn('visibilitychange');
    }
});

window.addEventListener('focus', () => {
    handleWindowReturn('focus');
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