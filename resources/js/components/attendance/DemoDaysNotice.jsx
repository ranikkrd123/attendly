import { Alert } from 'react-bootstrap';

/** Explains why days without real punches now count as absent. */
export default function DemoDaysNotice({ count }) {
    if (!count) return null;

    return (
        <Alert variant="warning">
            {count} day{count === 1 ? '' : 's'} of demonstration attendance {count === 1 ? 'is' : 'are'} left out of this month.
            Those days show as absent unless real attendance exists, so check them before using these figures.
        </Alert>
    );
}
