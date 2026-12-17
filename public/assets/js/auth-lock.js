// Auto lock screen after idle (auth-lock.js)

const LOCK_SCREEN_URL = '/lock-screen';
const IDLE_LOCKED_MS = 25 * 60 * 1000; // 25 minutes of no activity = locked

let lockScreenTimerId = null;
let lastActivityAt = Date.now();
let isRedirectingToLockScreen = false;

function stopLockScreenTimer() {
    if (lockScreenTimerId !== null) {
        clearTimeout(lockScreenTimerId);
        lockScreenTimerId = null;
    }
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

    // Only redirect if the lock screen timeout has actually expired
    if (idleDurationMs < IDLE_LOCKED_MS) {
        scheduleLockScreenTimer(IDLE_LOCKED_MS - idleDurationMs);
        return;
    }

    isRedirectingToLockScreen = true;
    stopLockScreenTimer();

    window.location.assign(LOCK_SCREEN_URL);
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

    lastActivityAt = now;
    scheduleLockScreenTimer(IDLE_LOCKED_MS);
}

function handleWindowReturn() {
    if (isRedirectingToLockScreen || document.hidden) {
        return;
    }

    const idleDurationMs = Date.now() - lastActivityAt;

    if (idleDurationMs >= IDLE_LOCKED_MS) {
        redirectToLockScreen();
        return;
    }

    scheduleLockScreenTimer(IDLE_LOCKED_MS - idleDurationMs);
}

function resetIdleWatcher() {
    lastActivityAt = Date.now();
    isRedirectingToLockScreen = false;
    scheduleLockScreenTimer(IDLE_LOCKED_MS);
}

['pointerdown', 'keydown', 'scroll', 'touchstart', 'mousemove'].forEach((eventName) => {
    window.addEventListener(eventName, onUserActivity, { passive: true });
});

document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
        handleWindowReturn();
    }
});

window.addEventListener('focus', () => {
    handleWindowReturn();
});

resetIdleWatcher();
