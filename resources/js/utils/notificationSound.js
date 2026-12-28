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

export function requestBrowserNotificationPermission() {
    if (typeof Notification === 'undefined' || Notification.permission !== 'default') {
        return Promise.resolve(Notification?.permission ?? 'denied');
    }

    return Notification.requestPermission();
}

export function showBrowserNotification(title, body, onClick) {
    if (typeof Notification === 'undefined' || Notification.permission !== 'granted') {
        return;
    }

    try {
        const n = new Notification(title, {
            body: body || '',
            icon: '/favicon.ico',
            tag: `hrms-${Date.now()}`,
        });

        if (onClick) {
            n.onclick = () => {
                window.focus();
                onClick();
                n.close();
            };
        }

        window.setTimeout(() => n.close(), 8000);
    } catch {
        /* ignore */
    }
}
