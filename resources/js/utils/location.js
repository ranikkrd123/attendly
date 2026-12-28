const PROBLEMS = { 1: 'denied', 2: 'unavailable', 3: 'timeout' };

export const PROBLEM_TEXT = {
    denied: 'Location permission is off for Attendly. Allow it in your browser or phone settings, then try again.',
    unavailable: 'Your phone could not find its location. Turn on location (GPS), move near a window or outside, then try again.',
    timeout: 'Finding your location took too long. Move near a window or outside, then try again.',
    unsupported: 'This browser cannot give a location. Open Attendly over a secure (https) address in Chrome or Safari.',
};

/**
 * Asks for the location once, now. Nothing is watched and no earlier position is reused.
 * Rejects with { problem } when there is none.
 */
export function captureLocation() {
    return new Promise((resolve, reject) => {
        if (!window.isSecureContext || !navigator.geolocation) {
            reject({ problem: 'unsupported' });
            return;
        }

        navigator.geolocation.getCurrentPosition(
            ({ coords, timestamp }) => {
                if (!(coords.accuracy > 0)) {
                    reject({ problem: 'unavailable' });
                    return;
                }
                resolve({
                    latitude: coords.latitude,
                    longitude: coords.longitude,
                    accuracy: coords.accuracy,
                    captured_at: new Date(timestamp).toISOString(),
                });
            },
            (error) => reject({ problem: PROBLEMS[error.code] || 'unavailable' }),
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
        );
    });
}
