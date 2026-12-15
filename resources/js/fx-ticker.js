/**
 * Masaüstü üst bilgi kartı (3D döviz kuru ticker) modülü.
 *
 * EUR → USD → GBP → RUB sırasıyla her 3 saniyede bir 3D flip geçişi yapar.
 * Üzerine gelindiğinde, odaklanıldığında veya sekme gizlendiğinde duraklar.
 */

/**
 * Bir sonraki slayt indeksini döngüsel olarak hesaplar.
 *
 * @param {number} current
 * @param {number} total
 * @returns {number}
 */
export function nextTickerIndex(current, total) {
    if (!Number.isFinite(total) || total <= 0) {
        return 0;
    }

    const safeTotal = Math.floor(total);
    if (!Number.isFinite(current) || current < 0) {
        return 0;
    }

    return (Math.floor(current) + 1) % safeTotal;
}

/**
 * Verilen kök altındaki tüm `[data-fx-ticker]` bileşenlerini başlatır.
 *
 * @param {ParentNode} [root=document]
 */
export function initFxTickers(root = document) {
    if (!root || typeof root.querySelectorAll !== 'function') {
        return;
    }

    const tickers = root.querySelectorAll('[data-fx-ticker]');

    tickers.forEach((el) => {
        if (!(el instanceof HTMLElement) || el.dataset.fxTickerReady === '1') {
            return;
        }
        el.dataset.fxTickerReady = '1';

        const slides = Array.from(el.querySelectorAll('[data-fx-ticker-slide]'));
        const dots = Array.from(el.querySelectorAll('[data-fx-ticker-dot]'));

        if (slides.length <= 1) {
            return;
        }

        const rawInterval = Number.parseInt(el.dataset.fxTickerInterval ?? '3000', 10);
        const intervalMs = Number.isFinite(rawInterval) && rawInterval >= 500 ? rawInterval : 3000;

        let currentIndex = slides.findIndex((slide) => slide.classList.contains('is-active'));
        if (currentIndex < 0) {
            currentIndex = 0;
            slides[0].classList.add('is-active');
            slides[0].setAttribute('aria-hidden', 'false');
        }

        let hovered = false;
        let focused = false;
        let timerId = null;

        const syncDots = (activeIdx) => {
            dots.forEach((dot, idx) => {
                const isActive = idx === activeIdx;
                dot.classList.toggle('is-active', isActive);
                if (isActive) {
                    dot.setAttribute('aria-current', 'true');
                } else {
                    dot.removeAttribute('aria-current');
                }
            });
        };

        const step = () => {
            const prevSlide = slides[currentIndex];
            const nextIndex = nextTickerIndex(currentIndex, slides.length);
            const nextSlide = slides[nextIndex];

            prevSlide.classList.remove('is-active', 'is-entering');
            prevSlide.classList.add('is-leaving');
            prevSlide.setAttribute('aria-hidden', 'true');

            nextSlide.classList.remove('is-leaving');
            nextSlide.classList.add('is-entering');
            // Reflow tetikleyerek giriş açısının CSS transition ile yumuşak dönmesini sağla.
            void nextSlide.offsetWidth;
            nextSlide.classList.remove('is-entering');
            nextSlide.classList.add('is-active');
            nextSlide.setAttribute('aria-hidden', 'false');

            window.setTimeout(() => {
                prevSlide.classList.remove('is-leaving');
            }, 500);

            currentIndex = nextIndex;
            syncDots(currentIndex);
        };

        const stop = () => {
            if (timerId !== null) {
                window.clearInterval(timerId);
                timerId = null;
            }
        };

        const start = () => {
            if (timerId !== null || hovered || focused || document.hidden) {
                return;
            }
            timerId = window.setInterval(step, intervalMs);
        };

        el.addEventListener('mouseenter', () => {
            hovered = true;
            stop();
        });

        el.addEventListener('mouseleave', () => {
            hovered = false;
            start();
        });

        el.addEventListener('focusin', () => {
            focused = true;
            stop();
        });

        el.addEventListener('focusout', () => {
            focused = el.contains(document.activeElement);
            if (!focused) {
                start();
            }
        });

        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                stop();
            } else {
                start();
            }
        });

        syncDots(currentIndex);
        start();
    });
}
