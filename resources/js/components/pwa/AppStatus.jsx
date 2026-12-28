import { Button } from 'react-bootstrap';
import { ArrowClockwise, WifiOff } from 'react-bootstrap-icons';
import { usePwa } from '../../utils/pwa';

/** Tells people when they are offline or running an old version. */
export default function AppStatus() {
    const { online, updateReady } = usePwa();

    if (!online) {
        return (
            <div className="app-status app-status-offline" role="status">
                <WifiOff size={16} />
                <span>You are offline. Information may be out of date, and nothing can be saved.</span>
            </div>
        );
    }

    if (updateReady) {
        return (
            <div className="app-status app-status-update" role="status">
                <span>A new version of Attendly is ready.</span>
                <Button size="sm" variant="light" onClick={() => window.location.reload()}>
                    <ArrowClockwise className="me-1" /> Update
                </Button>
            </div>
        );
    }

    return null;
}
