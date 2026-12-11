/*
 * Açık / koyu tema (CLAUDE.md §11.1, §11.7).
 *
 * İlk çözümleme `partials/theme-init` içindeki satır içi betikte yapılır (boyamadan
 * önce, yanıp sönme olmasın diye). Bu dosya yalnızca (1) düğmeyi bağlar,
 * (2) kullanıcı hiç seçim yapmadıysa işletim sistemi tercihindeki değişimi izler,
 * (3) tarayıcı çubuğu rengini (<meta name="theme-color">) temanın token'ına eşitler.
 * Tercih yalnızca bu tarayıcıda (localStorage) tutulur; sunucuya gitmez.
 */
const STORAGE_KEY = 'lemon-theme';
const root = document.documentElement;

function storedTheme() {
    try {
        const value = localStorage.getItem(STORAGE_KEY);
        return value === 'light' || value === 'dark' ? value : null;
    } catch {
        return null;
    }
}

function systemTheme() {
    return window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function syncChrome() {
    const dark = root.dataset.theme === 'dark';

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.setAttribute('aria-pressed', dark ? 'true' : 'false');
    });

    // Tarayıcı çubuğu: meta üzerindeki `data-token` hangi yüzeyle eşleşeceğini söyler.
    const meta = document.querySelector('meta[name="theme-color"][data-token]');
    if (meta) {
        const value = getComputedStyle(root).getPropertyValue(`--color-${meta.dataset.token}`).trim();
        if (value) meta.setAttribute('content', value);
    }
}

function applyTheme(theme) {
    root.dataset.theme = theme;
    syncChrome();
}

function initThemeToggle() {
    syncChrome();

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
            try {
                localStorage.setItem(STORAGE_KEY, next);
            } catch {
                // Depolama kapalıysa tercih yalnızca bu sayfa için geçerli kalır.
            }
            applyTheme(next);
        });
    });

    // Kullanıcı hiç seçim yapmadıysa işletim sistemi değişimini izle.
    window.matchMedia?.('(prefers-color-scheme: dark)').addEventListener?.('change', () => {
        if (storedTheme() === null) applyTheme(systemTheme());
    });

    // Başka sekmede değiştirilen tercih bu sekmeye de yansısın.
    window.addEventListener('storage', (event) => {
        if (event.key === STORAGE_KEY) applyTheme(storedTheme() ?? systemTheme());
    });
}

document.addEventListener('DOMContentLoaded', initThemeToggle);
