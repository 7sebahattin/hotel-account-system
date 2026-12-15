/**
 * Oturum hareketsizlik zaman aşımı istemci denetleyicisi.
 *
 * Sunucu tarafındaki EnforceSessionInactivity ara katmanını destekler:
 * sayfa belirlenen süreden uzun süre açık kalırsa sayfayı yeniler, böylece
 * sunucu oturumu sonlandırıp kullanıcıyı giriş ekranına yönlendirir.
 */

let initialized = false;

export function initSessionTimeout() {
    if (initialized) {
        return;
    }

    const body = document.body;

    if (!body || !body.dataset || !body.dataset.idleTimeoutSeconds) {
        return;
    }

    const timeoutSeconds = parseInt(body.dataset.idleTimeoutSeconds, 10);

    if (Number.isNaN(timeoutSeconds) || timeoutSeconds <= 0) {
        return;
    }

    initialized = true;

    const pageLoadedAt = Date.now();
    const thresholdMs = (timeoutSeconds + 2) * 1000;
    let reloading = false;

    const checkTimeout = () => {
        if (reloading) {
            return;
        }

        if (Date.now() - pageLoadedAt >= thresholdMs) {
            reloading = true;
            window.location.reload();
        }
    };

    window.setInterval(checkTimeout, 15_000);

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            checkTimeout();
        }
    });

    window.addEventListener('pageshow', () => {
        checkTimeout();
    });
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            if (document.body?.dataset?.idleTimeoutSeconds) {
                initSessionTimeout();
            }
        });
    } else if (document.body?.dataset?.idleTimeoutSeconds) {
        initSessionTimeout();
    }
}
