import { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Button, Card, Form, Spinner } from 'react-bootstrap';
import { BoxArrowInRight, BoxArrowRight, CheckCircleFill, GeoAltFill } from 'react-bootstrap-icons';
import api from '../../api/client';
import { clock, duration, formatDate, shiftClock } from '../../utils/format';
import { reviewText } from '../../utils/gpsAttendance';
import { captureLocation, PROBLEM_TEXT } from '../../utils/location';
import { isStandalone, usePwa } from '../../utils/pwa';
import { errorMessage } from '../ui/States';

const NAMES = { in: 'Punch In', out: 'Punch Out' };

function newKey() {
    if (crypto.randomUUID) return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const hex = [...b].map((n) => n.toString(16).padStart(2, '0')).join('');

    return hex.replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5');
}

export default function PunchCard({ onRecorded }) {
    const { online } = usePwa();
    const [state, setState] = useState(null);
    const [loadError, setLoadError] = useState('');
    const [step, setStep] = useState(''); // '', locating or sending
    const [error, setError] = useState('');
    const [done, setDone] = useState('');
    const [exception, setException] = useState(null); // { type, problem }
    const [note, setNote] = useState('');
    // Kept when no reply arrived: trying again sends the same request, which the server records only once.
    const unanswered = useRef(null);
    const [canResend, setCanResend] = useState(false);

    const load = useCallback(() => {
        setLoadError('');
        api.get('/attendance/punch')
            .then(({ data }) => setState(data.data))
            .catch((err) => setLoadError(errorMessage(err, 'Punch In and Punch Out could not be loaded.')));
    }, []);

    useEffect(load, [load]);

    const send = async (request) => {
        setStep('sending');
        setError('');
        try {
            const { data } = await api.post(request.url, request.body);
            unanswered.current = null;
            setCanResend(false);
            setState(data.data);
            setDone(data.message);
            setException(null);
            setNote('');
            onRecorded?.();
        } catch (err) {
            if (err.response && err.response.status < 500) {
                unanswered.current = null;
                setCanResend(false);
                setError(errorMessage(err, 'Your punch was not recorded.'));
                // For example punched in on another device: show how things really are.
                if (err.response.status === 409) load();
            } else {
                unanswered.current = request;
                setCanResend(true);
                setError('No reply from Attendly, so your punch may not be recorded. Try again: it cannot be recorded twice.');
            }
        } finally {
            setStep('');
        }
    };

    const common = () => ({ idempotency_key: newKey(), device: isStandalone() ? 'Installed app' : 'Browser' });

    const punch = async (type) => {
        setDone('');
        setError('');
        setException(null);
        setStep('locating');
        try {
            const location = await captureLocation();
            await send({ url: `/attendance/punch/${type}`, body: { ...location, ...common() } });
        } catch ({ problem }) {
            setStep('');
            setException({ type, problem });
        }
    };

    const askHr = (e) => {
        e.preventDefault();
        send({
            url: '/attendance/punch/without-location',
            body: { type: exception.type, location_problem: exception.problem, note, captured_at: new Date().toISOString(), ...common() },
        });
    };

    if (loadError) {
        return <Alert variant="warning" className="d-flex justify-content-between align-items-center gap-2">{loadError}<Button size="sm" onClick={load}>Try again</Button></Alert>;
    }
    if (!state || !state.can_punch) return null;

    const { open, sessions } = state;
    const forgotten = open?.status === 'incomplete';
    // Within the limit, an open session from yesterday is most likely a shift that ran past midnight.
    const overnight = open && !forgotten && open.work_date < state.today;
    const busy = step !== '';
    const button = (type, variant) => (
        <Button variant={variant} className="punch-button" disabled={busy || !online || canResend} onClick={() => punch(type)}>
            {type === 'in' ? <BoxArrowInRight aria-hidden /> : <BoxArrowRight aria-hidden />} {NAMES[type]}
        </Button>
    );

    return (
        <Card className="data-card punch-card mb-3">
            <Card.Body>
                <div aria-live="polite">
                    <h2 className="hrms-card-title mb-1">
                        {!open && 'You are not punched in'}
                        {open && !forgotten && `Punched in since ${clock(open.started)}${open.started_date < state.today ? ' yesterday' : ''}`}
                        {forgotten && `No Punch Out on ${formatDate(open.work_date)}`}
                    </h2>
                    {forgotten && <p className="small mb-2">You punched in at {clock(open.started)} and did not punch out. If you are starting a new day, choose Punch In. HR will see the missing Punch Out.</p>}
                    {overnight && <p className="small mb-2">Finishing that shift? Choose Punch Out. If you forgot to punch out and are starting a new day, choose Punch In.</p>}
                    {open && !forgotten && reviewText(open) && <p className="small text-muted mb-2">{reviewText(open)}</p>}
                    {done && <Alert variant="success" className="py-2 my-2"><CheckCircleFill className="me-2" />{done}</Alert>}
                    {error && <Alert variant="danger" className="py-2 my-2">{error}</Alert>}
                </div>

                <div className="d-flex flex-wrap gap-2 my-2">
                    {canResend && <Button className="punch-button" disabled={busy || !online} onClick={() => send(unanswered.current)}>Try again</Button>}
                    {!canResend && open && !forgotten && button('out', 'primary')}
                    {!canResend && (!open || forgotten || overnight) && button('in', overnight ? 'outline-primary' : 'primary')}
                    {!canResend && forgotten && button('out', 'outline-primary')}
                </div>

                {busy && <div className="small my-2" role="status"><Spinner animation="border" size="sm" className="me-2" />{step === 'locating' ? 'Finding your location…' : 'Recording…'}</div>}
                {!online && <div className="small text-danger my-2">You are offline. Punching needs an internet connection.</div>}

                {exception && (
                    <Form onSubmit={askHr} className="punch-exception">
                        <p className="fw-semibold mb-1">{NAMES[exception.type]} was not recorded</p>
                        <p className="small">{PROBLEM_TEXT[exception.problem]}</p>
                        <Form.Group controlId="punch-note" className="mb-2">
                            <Form.Label className="small">Cannot fix it? Tell HR why. The time counts only if they accept it.</Form.Label>
                            <Form.Control as="textarea" rows={2} required minLength={5} maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} />
                        </Form.Group>
                        <Button type="submit" variant="outline-primary" disabled={busy || !online || canResend}>Send to HR</Button>
                    </Form>
                )}

                {sessions.map((s) => (
                    <div className="line-item" key={s.id}>
                        <span>{clock(s.started)} – {s.is_open ? 'now' : shiftClock(s.ended, s.ended_date > s.started_date)}</span>
                        <span className="small text-muted text-end">{reviewText(s) || (s.worked_minutes !== null ? duration(s.worked_minutes) : '')}</span>
                    </div>
                ))}

                <p className="small text-muted mb-0 mt-2"><GeoAltFill className="me-1" aria-hidden />Your location is recorded only when you tap Punch In or Punch Out. HR can see it.</p>
            </Card.Body>
        </Card>
    );
}
