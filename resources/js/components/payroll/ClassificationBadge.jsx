import { Badge } from 'react-bootstrap';

/** Shows when a payroll run is demonstration data or not yet confirmed. */
export default function ClassificationBadge({ classification }) {
    if (!classification || classification.label === 'live') return null;
    const demo = classification.label === 'demo';

    return (
        <Badge bg={demo ? 'danger' : 'secondary'} className="ms-2" title={classification.reason}>
            {demo ? 'DEMO' : 'UNVERIFIED'}
        </Badge>
    );
}
