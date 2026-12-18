// Auto refresh token (keep session alive) & auto lock screen when idle

const LOCK_SCREEN_URL = '/lock-screen';

const TOKEN_LIFETIME_SEC = 7200; // 7200 seconds
const CLOCK_SKEW_TOLERANCE_SEC = 60; // Tolerance of clock difference of 60 seconds
const REFRESH_LEAD_MS = Math.max(5000, (TOKEN_LIFETIME_SEC - CLOCK_SKEW_TOLERANCE_SEC) * 1000);

const IDLE_TIMEOUT_MS = 10 * 60 * 1000; // 10 minutes of no activity = idle
const IDLE_LOCKED_MS = 25 * 60 * 1000; // 25 minutes of no activity = locked
const RETURN_CHECK_COOLDOWN_MS = 250;

let refreshTimerId = null;
let idleStopTimerId = null;
let lockScreenTimerId = null;
let refreshInFlightPromise = null;

let lastActivityAt = Date.now();
let wasIdleOrHidden = false;
let isRedirectingToLockScreen = false;
let lastReturnCheckAt = 0;

function setAuthTokens({ email, uniqid, fingerprint, accessToken, refreshToken, expiresAtMs = 0 }) {
    const resolvedExpMs = expiresAtMs > 0
        ? expiresAtMs
        : Date.now() + (TOKEN_LIFETIME_SEC * 1000);

    window.__authStore = {
        ...(window.__authStore || {}),
        email: email ?? (window.__authStore?.email || ''),
        uniqid: uniqid ?? (window.__authStore?.uniqid || ''),
        fingerprint: fingerprint ?? (window.__authStore?.fingerprint || ''),
        accessToken: accessToken ?? (window.__authStore?.accessToken || ''),
        refreshToken: refreshToken ?? (window.__authStore?.refreshToken || ''),
        expiresAtMs: resolvedExpMs,
    };
}

function getRefreshDelayMs(now = Date.now()) {
    const store = window.__authStore || {};
    const expiresAtMs = Number(store.expiresAtMs || 0);
    const skewMs = CLOCK_SKEW_TOLERANCE_SEC * 1000;

    if (Number.isFinite(expiresAtMs) && expiresAtMs > 0) {
        const remainingBeforeExpiryMs = expiresAtMs - skewMs - now;
        return Math.max(1000, Math.min(REFRESH_LEAD_MS, remainingBeforeExpiryMs));
    }

    return REFRESH_LEAD_MS;
}

function shouldKeepSessionAlive(now = Date.now()) {
    if (isRedirectingToLockScreen || document.hidden) {
        return false;
    }

    const idleDurationMs = now - lastActivityAt;
    if (idleDurationMs >= IDLE_LOCKED_MS || idleDurationMs >= IDLE_TIMEOUT_MS) {
        return false;
    }

    return Boolean(window.__authStore?.refreshToken);
}

async function refreshAccessToken() {
    if (refreshInFlightPromise) {
        return refreshInFlightPromise;
    }

    const store = window.__authStore || {};
    const email = store.email || '';
    const password = store.uniqid || '';
    const fingerprint = store.fingerprint || '';
    const refreshToken = store.refreshToken || '';

    if (!refreshToken) {
        return null;
    }

    const formData = new FormData();
    formData.append('refresh_token', refreshToken);
    formData.append('remember_me', 1);

    if (email) {
        formData.append('email', email);
    }
    if (password) {
        formData.append('password', password);
    }
    if (fingerprint) {
        formData.append('fingerprint', fingerprint);
    }

    refreshInFlightPromise = (async () => {
        try {
            const res = await fetch('/auth/refresh', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                },
                credentials: 'same-origin',
                body: formData,
            });

            if (!res.ok) {
                throw new Error(`Refresh failed with status ${res.status}`);
            }

            const payload = await res.json();
            const accountData = payload?.data?.account ?? payload?.account ?? {};
            const tokenData = payload?.data?.token ?? payload?.token ?? {};
            const nextAccess = tokenData.access_token || '';
            const nextRefresh = tokenData.refresh_token || refreshToken;
            const nextExpMs = Date.now() + (TOKEN_LIFETIME_SEC * 1000);

            if (!nextAccess) {
                throw new Error('Response refresh does not return access_token');
            }

            setAuthTokens({
                email: accountData.email || email,
                uniqid: accountData.uniqid || password,
                fingerprint: accountData.fingerprint || fingerprint,
                accessToken: nextAccess,
                refreshToken: nextRefresh,
                expiresAtMs: nextExpMs,
            });

            return nextAccess;
        } finally {
            refreshInFlightPromise = null;
        }
    })();

    return refreshInFlightPromise;
}

function stopRefreshTimer() {
    if (refreshTimerId !== null) {
        clearTimeout(refreshTimerId);
        refreshTimerId = null;
    }
}

function stopIdleTimer() {
    if (idleStopTimerId !== null) {
        clearTimeout(idleStopTimerId);
        idleStopTimerId = null;
    }
}

function stopLockScreenTimer() {
    if (lockScreenTimerId !== null) {
        clearTimeout(lockScreenTimerId);
        lockScreenTimerId = null;
    }
}

function scheduleIdleTimer(delayMs = IDLE_TIMEOUT_MS) {
    stopIdleTimer();
    idleStopTimerId = setTimeout(() => {
        wasIdleOrHidden = true;
        stopRefreshTimer();
    }, Math.max(0, delayMs));
}

function scheduleLockScreenTimer(delayMs = IDLE_LOCKED_MS) {
    stopLockScreenTimer();
    lockScreenTimerId = setTimeout(() => {
        redirectToLockScreen();
    }, Math.max(0, delayMs));
}

function redirectToLockScreen() {
    if (isRedirectingToLockScreen) {
        return;
    }

    const idleDurationMs = Date.now() - lastActivityAt;
    if (idleDurationMs < IDLE_LOCKED_MS) {
        scheduleLockScreenTimer(IDLE_LOCKED_MS - idleDurationMs);
        return;
    }

    isRedirectingToLockScreen = true;
    wasIdleOrHidden = false;

    stopRefreshTimer();
    stopIdleTimer();
    stopLockScreenTimer();

    window.location.assign(LOCK_SCREEN_URL);
}

function scheduleNextRefresh() {
    stopRefreshTimer();

    const now = Date.now();
    if (!shouldKeepSessionAlive(now)) {
        return;
    }

    const delayMs = getRefreshDelayMs(now);
    refreshTimerId = setTimeout(async () => {
        const tickNow = Date.now();
        if (!shouldKeepSessionAlive(tickNow)) {
            stopRefreshTimer();
            return;
        }

        try {
            await refreshAccessToken();
        } catch {
            // Let the next refresh cycle retry as long as the session is still active
        }

        scheduleNextRefresh();
    }, delayMs);
}

function onUserActivity() {
    if (isRedirectingToLockScreen) {
        return;
    }

    const now = Date.now();
    const idleDurationMs = now - lastActivityAt;

    if (idleDurationMs >= IDLE_LOCKED_MS) {
        if (!document.hidden) {
            redirectToLockScreen();
        }
        return;
    }

    const returningFromIdle = wasIdleOrHidden && idleDurationMs >= IDLE_TIMEOUT_MS;

    lastActivityAt = now;
    wasIdleOrHidden = false;

    scheduleIdleTimer(IDLE_TIMEOUT_MS);
    scheduleLockScreenTimer(IDLE_LOCKED_MS);

    if (!document.hidden) {
        scheduleNextRefresh();

        if (returningFromIdle) {
            refreshAccessToken().catch(() => {});
        }
    }
}

function handleWindowReturn(source = 'unknown') {
    if (isRedirectingToLockScreen || document.hidden) {
        return;
    }

    const now = Date.now();
    if (source === 'focus' && (now - lastReturnCheckAt) < RETURN_CHECK_COOLDOWN_MS) {
        return;
    }
    if ((now - lastReturnCheckAt) < RETURN_CHECK_COOLDOWN_MS) {
        return;
    }
    lastReturnCheckAt = now;

    const idleDurationMs = now - lastActivityAt;

    if (idleDurationMs >= IDLE_LOCKED_MS) {
        redirectToLockScreen();
        return;
    }

    scheduleLockScreenTimer(IDLE_LOCKED_MS - idleDurationMs);

    if (idleDurationMs >= IDLE_TIMEOUT_MS) {
        stopRefreshTimer();
        if (wasIdleOrHidden) {
            wasIdleOrHidden = false;
            refreshAccessToken().catch(() => {});
        }
    } else {
        wasIdleOrHidden = false;
        scheduleIdleTimer(IDLE_TIMEOUT_MS - idleDurationMs);
        scheduleNextRefresh();
    }
}

function resetIdleWatcher() {
    lastActivityAt = Date.now();
    wasIdleOrHidden = false;
    isRedirectingToLockScreen = false;

    scheduleIdleTimer(IDLE_TIMEOUT_MS);
    scheduleLockScreenTimer(IDLE_LOCKED_MS);

    if (!document.hidden) {
        scheduleNextRefresh();
    }
}

['pointerdown', 'keydown', 'scroll', 'touchstart', 'mousemove'].forEach((eventName) => {
    window.addEventListener(eventName, onUserActivity, { passive: true });
});

window.addEventListener('blur', () => {
    if (isRedirectingToLockScreen) {
        return;
    }
    wasIdleOrHidden = true;
    stopRefreshTimer();
});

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

document.addEventListener('htmx:configRequest', (event) => {
    const now = Date.now();
    if ((now - lastActivityAt) >= IDLE_LOCKED_MS) {
        event.preventDefault();
        redirectToLockScreen();
        return;
    }

    const store = window.__authStore || {};
    const currentToken = store.accessToken || '';
    const expiresAtMs = Number(store.expiresAtMs || 0);

    if (currentToken) {
        event.detail.headers['Authorization'] = `Bearer ${currentToken}`;
    }

    // If the token is nearing expiration and has not locked screen, refresh it first before the HTMX request is sent
    if (
        store.refreshToken
        && Number.isFinite(expiresAtMs)
        && expiresAtMs > 0
        && (expiresAtMs - now) <= (CLOCK_SKEW_TOLERANCE_SEC * 1000)
    ) {
        event.preventDefault();
        refreshAccessToken()
            .then((freshToken) => {
                if (freshToken) {
                    event.detail.headers['Authorization'] = `Bearer ${freshToken}`;
                }
                if (typeof event.detail.issueRequest === 'function') {
                    event.detail.issueRequest(true);
                }
            })
            .catch(() => {
                if (typeof event.detail.issueRequest === 'function') {
                    event.detail.issueRequest(true);
                }
            });
    }
});

resetIdleWatcher();
