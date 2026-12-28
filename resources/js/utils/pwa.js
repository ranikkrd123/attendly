import { useSyncExternalStore } from 'react';

const UPDATE_CHECK_MS = 15 * 60 * 1000;

let state = {
    online: navigator.onLine,
    installed: isStandalone(),
    installPrompt: null,
    updateReady: false,
};
const listeners = new Set();

function set(changes) {
    state = { ...state, ...changes };
    listeners.forEach((listener) => listener());
}

export function usePwa() {
    return useSyncExternalStore((listener) => {
        listeners.add(listener);
        return () => listeners.delete(listener);
    }, () => state);
}

export function isStandalone() {
    return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

export function isIos() {
    return /iPad|iPhone|iPod/.test(navigator.userAgent)
        // iPads present themselves as a Mac.
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

/** Shows the browser's own install dialog. It can be used once per page load. */
export async function promptInstall() {
    const prompt = state.installPrompt;
    if (!prompt) return false;

    set({ installPrompt: null });
    prompt.prompt();
    const { outcome } = await prompt.userChoice;

    return outcome === 'accepted';
}

/** The built file name changes with every build, so it identifies the version. */
const currentBuild = new URL(import.meta.url).pathname.split('/').pop();

async function checkForUpdate() {
    try {
        const response = await fetch('/build/manifest.json', { cache: 'no-store' });
        if (!response.ok) return;
        const files = Object.values(await response.json()).map((entry) => entry.file.split('/').pop());
        if (!files.includes(currentBuild)) set({ updateReady: true });
    } catch {
        /* offline: check again later */
    }
}

export function startPwa() {
    window.addEventListener('online', () => set({ online: true }));
    window.addEventListener('offline', () => set({ online: false }));

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        set({ installPrompt: event });
    });
    window.addEventListener('appinstalled', () => set({ installed: true, installPrompt: null }));

    // The Back button can bring back a finished page from memory, after a logout too.
    window.addEventListener('pageshow', (event) => { if (event.persisted) window.location.reload(); });

    if (!import.meta.env.PROD) return;

    // A page opened before an update asks for files that no longer exist.
    window.addEventListener('vite:preloadError', (event) => {
        event.preventDefault();
        if (sessionStorage.getItem('attendly_reloaded_for') === currentBuild) {
            set({ updateReady: true });
            return;
        }
        sessionStorage.setItem('attendly_reloaded_for', currentBuild);
        window.location.reload();
    });

    let lastCheck = Date.now();
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && Date.now() - lastCheck > UPDATE_CHECK_MS) {
            lastCheck = Date.now();
            checkForUpdate();
        }
    });

    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register(`/sw.js?v=${encodeURIComponent(currentBuild)}`).catch(() => {});
    }
}
