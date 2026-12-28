const SOUND_PREF_KEY = 'hrms_notification_sound';

export function isNotificationSoundEnabled() {
    return localStorage.getItem(SOUND_PREF_KEY) !== 'off';
}

export function setNotificationSoundEnabled(enabled) {
    localStorage.setItem(SOUND_PREF_KEY, enabled ? 'on' : 'off');
}

/** Short two-tone chime via Web Audio (no external file). */
export function playNotificationSound() {
    if (!isNotificationSoundEnabled()) {
        return;
    }

    try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) {
            return;
        }

        const ctx = new AudioCtx();
        const now = ctx.currentTime;

        const playTone = (freq, start, duration) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.0001, start);
            gain.gain.exponentialRampToValueAtTime(0.18, start + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(start);
            osc.stop(start + duration + 0.05);
        };

        playTone(880, now, 0.12);
        playTone(1174.66, now + 0.14, 0.18);

        window.setTimeout(() => ctx.close(), 500);
    } catch {
        /* autoplay policy or unsupported — ignore */
    }
}

/** granted, denied, default (not asked yet) or unsupported. */
export function browserNotificationState() {
    return typeof Notification === 'undefined' ? 'unsupported' : Notification.permission;
}

/** Call only after the user presses a button. */
export function requestBrowserNotificationPermission() {
    return typeof Notification === 'undefined' ? Promise.resolve('unsupported') : Notification.requestPermission();
}

/** Shown through the service worker, because Android browsers accept nothing else. */
export async function showBrowserNotification(title, body, link) {
    if (browserNotificationState() !== 'granted') {
        return;
    }

    const options = { body: body || '', icon: '/icons/icon-192.png', tag: `hrms-${Date.now()}`, data: { path: link || '/notifications' } };

    try {
        const registration = await navigator.serviceWorker?.getRegistration();
        if (registration) {
            await registration.showNotification(title, options);
            return;
        }

        const n = new Notification(title, options);
        n.onclick = () => {
            window.focus();
            window.location.href = options.data.path;
        };
    } catch {
        /* ignore */
    }
}
