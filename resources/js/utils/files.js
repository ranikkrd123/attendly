import api from '../api/client';
import { isIos, isStandalone } from './pwa';

const KEEP_URL_MS = 60 * 1000;

async function fetchBlob(url) {
    const { data } = await api.get(url, { responseType: 'blob' });

    return data;
}

function release(url) {
    window.setTimeout(() => URL.revokeObjectURL(url), KEEP_URL_MS);
}

async function deliver(blob, filename) {
    // An app installed on an iPhone has no downloads list. The share sheet can save or open the file.
    if (isIos() && isStandalone()) {
        const file = new File([blob], filename, { type: blob.type });
        if (navigator.canShare?.({ files: [file] })) {
            try {
                await navigator.share({ files: [file] });
                return;
            } catch (error) {
                if (error.name === 'AbortError') return;
            }
        }
    }

    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    release(url);
}

/** Download a private file. It is fetched with the signed-in session and never cached. */
export async function saveFile(url, filename) {
    await deliver(await fetchBlob(url), filename);
}

/** Open a private file in a new tab where the browser allows it, otherwise download it. */
export async function openFile(url, filename) {
    // Browsers only allow a new tab directly after the tap, so open it before fetching.
    const tab = isStandalone() ? null : window.open('', '_blank');

    try {
        const blob = await fetchBlob(url);
        if (!tab) {
            await deliver(blob, filename);
            return;
        }
        const objectUrl = URL.createObjectURL(blob);
        tab.location.replace(objectUrl);
        release(objectUrl);
    } catch (error) {
        tab?.close();
        throw error;
    }
}
