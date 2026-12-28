import { useState } from 'react';
import { Button, Card } from 'react-bootstrap';
import { BoxArrowUp, CheckCircleFill, Download, X } from 'react-bootstrap-icons';
import { isIos, promptInstall, usePwa } from '../../utils/pwa';

const DISMISSED_KEY = 'attendly_install_dismissed_at';
const HIDE_FOR_MS = 30 * 24 * 60 * 60 * 1000;

const recentlyDismissed = () => Date.now() - Number(localStorage.getItem(DISMISSED_KEY) || 0) < HIDE_FOR_MS;

/**
 * Offers to install the app. On the dashboard it appears only when it can be used and
 * can be hidden. With `always` (Help page) it also explains what to do otherwise.
 */
export default function InstallCard({ always = false }) {
    const { installed, installPrompt } = usePwa();
    const [dismissed, setDismissed] = useState(recentlyDismissed);
    const ios = isIos();

    if (installed) {
        return always ? (
            <Card className="mb-3">
                <Card.Body className="d-flex align-items-center gap-3">
                    <span className="stat-icon soft-green"><CheckCircleFill /></span>
                    <div>
                        <div className="fw-semibold">Attendly is installed</div>
                        <div className="small text-muted">Open it from your home screen.</div>
                    </div>
                </Card.Body>
            </Card>
        ) : null;
    }

    if (!always && (dismissed || (!installPrompt && !ios))) return null;

    const hide = () => {
        localStorage.setItem(DISMISSED_KEY, String(Date.now()));
        setDismissed(true);
    };

    return (
        <Card className="install-card mb-3">
            <Card.Body className="d-flex align-items-start gap-3">
                <img src="/icons/icon-192.png" alt="" width="44" height="44" />
                <div className="flex-grow-1 min-w-0">
                    <div className="fw-semibold">Install Attendly</div>
                    {installPrompt && (
                        <>
                            <div className="small text-muted mb-2">Open it from your home screen like any other app.</div>
                            <Button size="sm" onClick={promptInstall}><Download className="me-1" /> Install</Button>
                        </>
                    )}
                    {!installPrompt && ios && (
                        <div className="small text-muted">
                            In Safari, tap Share <BoxArrowUp aria-hidden /> and then <strong>Add to Home Screen</strong>.
                            You will sign in once more in the installed app.
                        </div>
                    )}
                    {!installPrompt && !ios && (
                        <div className="small text-muted">
                            Open your browser menu and choose <strong>Install app</strong> or <strong>Add to Home screen</strong>.
                            If you do not see it, use Chrome or Edge.
                        </div>
                    )}
                </div>
                {!always && (
                    <button type="button" className="btn btn-link text-muted p-1" onClick={hide} aria-label="Hide">
                        <X size={20} />
                    </button>
                )}
            </Card.Body>
        </Card>
    );
}
