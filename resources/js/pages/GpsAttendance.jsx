import { useCallback, useEffect, useState } from 'react';
import { Alert, Badge, Button, Card, Col, Form, Modal, Row, Table } from 'react-bootstrap';
import { GeoAltFill } from 'react-bootstrap-icons';
import api from '../api/client';
import CorrectionModal from '../components/attendance/CorrectionModal';
import PageHeader from '../components/ui/PageHeader';
import { Empty, errorMessage, LoadError, Loading } from '../components/ui/States';
import StatusPill from '../components/ui/StatusPill';
import { useAuth } from '../context/AuthContext';
import { todayString } from '../utils/dates';
import { clock, duration, formatDate } from '../utils/format';
import { FLAG_LABELS, PROBLEM_LABELS } from '../utils/gpsAttendance';

const REVIEW = {
    none: { variant: 'green', label: 'Counted' },
    pending: { variant: 'amber', label: 'To review' },
    approved: { variant: 'green', label: 'Accepted' },
    rejected: { variant: 'red', label: 'Refused' },
    partial: { variant: 'amber', label: 'Punch Out refused' },
};

const monthStart = () => `${todayString().slice(0, 8)}01`;

export default function GpsAttendance() {
    const { can } = useAuth();
    const [filters, setFilters] = useState({ from: monthStart(), to: todayString(), employee_id: '', attention: false });
    const [page, setPage] = useState(1);
    const [people, setPeople] = useState([]);
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [selected, setSelected] = useState(null);
    const [dailyId, setDailyId] = useState(null);
    const [message, setMessage] = useState(null);

    const load = useCallback(() => {
        let current = true;
        setError('');
        const params = filters.attention
            // Everything waiting, whatever its date.
            ? { attention: 1, employee_id: filters.employee_id || undefined, page }
            : { from: filters.from || undefined, to: filters.to || undefined, employee_id: filters.employee_id || undefined, page };
        api.get('/attendance/gps', { params })
            .then((response) => { if (current) setData(response.data); })
            .catch((err) => { if (current) setError(errorMessage(err, 'GPS attendance could not be loaded.')); });

        return () => { current = false; };
    }, [filters, page]);

    useEffect(load, [load]);
    useEffect(() => {
        api.get('/employees/form-data').then((response) => setPeople(response.data.managers)).catch(() => {});
    }, []);

    const change = (values) => { setPage(1); setFilters((f) => ({ ...f, ...values })); };

    const correct = async (session) => {
        setMessage(null);
        try {
            const response = await api.post('/attendance/daily/ensure', { employee_id: session.employee.id, date: session.work_date });
            setSelected(null);
            setDailyId(response.data.data.id);
        } catch (err) {
            setSelected(null);
            setMessage({ variant: 'danger', text: errorMessage(err, 'The day could not be opened.') });
        }
    };

    return (
        <div>
            <PageHeader title="GPS Attendance" crumbs={[{ label: 'Attendance', to: '/attendance' }, { label: 'GPS Attendance' }]} />

            <Card className="data-card mb-3">
                <Card.Body>
                    <Row className="g-3 align-items-end">
                        <Col sm={6} lg={3}>
                            <Form.Group controlId="gps-employee">
                                <Form.Label>Employee</Form.Label>
                                <Form.Select value={filters.employee_id} onChange={(e) => change({ employee_id: e.target.value })}>
                                    <option value="">Everyone</option>
                                    {people.map((p) => <option key={p.id} value={p.id}>{p.first_name} {p.last_name} ({p.employee_code})</option>)}
                                </Form.Select>
                            </Form.Group>
                        </Col>
                        <Col xs={6} lg={2}>
                            <Form.Group controlId="gps-from">
                                <Form.Label>From</Form.Label>
                                <Form.Control type="date" value={filters.from} max={filters.to || undefined} disabled={filters.attention} onChange={(e) => change({ from: e.target.value })} />
                            </Form.Group>
                        </Col>
                        <Col xs={6} lg={2}>
                            <Form.Group controlId="gps-to">
                                <Form.Label>To</Form.Label>
                                <Form.Control type="date" value={filters.to} min={filters.from || undefined} disabled={filters.attention} onChange={(e) => change({ to: e.target.value })} />
                            </Form.Group>
                        </Col>
                        <Col lg={5}>
                            <Form.Check
                                type="switch" id="gps-attention" checked={filters.attention} onChange={(e) => change({ attention: e.target.checked })}
                                label={`Only what needs attention${data ? ` (${data.needs_attention})` : ''}`}
                            />
                        </Col>
                    </Row>
                </Card.Body>
            </Card>

            {message && <Alert variant={message.variant} dismissible onClose={() => setMessage(null)}>{message.text}</Alert>}
            {error && <LoadError message={error} onRetry={load} />}
            {!error && !data && <Loading />}
            {!error && data?.data.length === 0 && <Empty icon={<GeoAltFill />} title={filters.attention ? 'Nothing needs attention' : 'No phone punches in this period'} />}

            {!error && data?.data.length > 0 && (
                <Card className="data-card">
                    <Table responsive hover className="align-middle mb-0">
                        <thead>
                            <tr><th>Date</th><th>Employee</th><th>Punch In</th><th>Punch Out</th><th>Session time</th><th>Machine</th><th>Status</th><th /></tr>
                        </thead>
                        <tbody>
                            {data.data.map((s) => (
                                <tr key={s.id}>
                                    <td className="text-nowrap">{formatDate(s.work_date)}</td>
                                    <td>{s.employee.name}<div className="small text-muted">{s.employee.code}</div></td>
                                    <td><Punch event={s.events.find((e) => e.type === 'in')} date={s.work_date} /></td>
                                    <td><Punch event={s.events.find((e) => e.type === 'out')} date={s.work_date} missing={s.status === 'incomplete' ? 'Missing' : 'Still working'} warn={s.status === 'incomplete'} /></td>
                                    <td className="text-nowrap">{duration(s.worked_minutes)}</td>
                                    <td className="small">{s.machine_punches.map(clock).join(', ') || '—'}</td>
                                    <td>
                                        <StatusPill {...REVIEW[s.review_status]} />
                                        <div className="mt-1 d-flex flex-wrap gap-1">{s.flags.map((f) => <Badge key={f} bg="warning" text="dark">{FLAG_LABELS[f] || f}</Badge>)}</div>
                                    </td>
                                    <td className="text-end"><Button size="sm" variant="outline-primary" onClick={() => setSelected(s)}>Open</Button></td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                    {data.last_page > 1 && (
                        <Card.Footer className="d-flex justify-content-between align-items-center bg-white">
                            <Button size="sm" variant="light" className="border" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
                            <span className="small">Page {data.current_page} of {data.last_page}</span>
                            <Button size="sm" variant="light" className="border" disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>Next</Button>
                        </Card.Footer>
                    )}
                </Card>
            )}

            {selected && (
                <SessionModal
                    session={selected} onClose={() => setSelected(null)}
                    onCorrect={can('attendance.edit') ? () => correct(selected) : null}
                    canReview={can('attendance.review')}
                    onReviewed={(text) => { setSelected(null); setMessage({ variant: 'success', text }); load(); }}
                />
            )}
            <CorrectionModal dailyId={dailyId} onClose={() => setDailyId(null)} onSaved={() => { setDailyId(null); setMessage({ variant: 'success', text: 'The day was corrected. The original punches are kept.' }); load(); }} />
        </div>
    );
}

function Punch({ event, date, missing, warn }) {
    if (!event) return <span className={warn ? 'text-danger' : 'text-muted'}>{missing}</span>;

    return (
        <>
            <span className="fw-medium text-nowrap">{clock(event.time)}{event.date !== date && ` (${formatDate(event.date)})`}</span>
            <div className="small text-muted"><Place event={event} /></div>
        </>
    );
}

function Place({ event }) {
    if (event.latitude === null) return <>No location: {PROBLEM_LABELS[event.location_problem]}</>;

    const at = `${event.latitude},${event.longitude}`;
    return (
        <a href={`https://www.openstreetmap.org/?mlat=${event.latitude}&mlon=${event.longitude}#map=17/${event.latitude}/${event.longitude}`} target="_blank" rel="noopener noreferrer" title={`Open ${at} on OpenStreetMap`}>
            <GeoAltFill aria-hidden /> Map, within {Math.round(event.accuracy).toLocaleString('en-IN')} m
        </a>
    );
}

function SessionModal({ session, onClose, onCorrect, canReview, onReviewed }) {
    const [reason, setReason] = useState('');
    const [saving, setSaving] = useState('');
    const [error, setError] = useState('');
    const punchIn = session.events.find((e) => e.type === 'in');
    const punchOut = session.events.find((e) => e.type === 'out');
    const onlyOutUnlocated = punchIn?.source === 'gps' && punchOut?.source === 'manual';

    const decide = async (decision) => {
        setSaving(decision);
        setError('');
        try {
            const { data } = await api.post(`/attendance/gps/${session.id}/review`, { decision, reason });
            onReviewed(data.message);
        } catch (err) {
            setError(errorMessage(err, 'Your decision was not saved.'));
            setSaving('');
        }
    };
    const disabled = saving !== '' || reason.trim().length < 3;

    return (
        <Modal show onHide={onClose} centered size="lg" scrollable>
            <Modal.Header closeButton><Modal.Title className="h5">{session.employee.name}, {formatDate(session.work_date)}</Modal.Title></Modal.Header>
            <Modal.Body>
                <Row className="g-3">
                    {session.events.map((e) => (
                        <Col md={6} key={e.type}>
                            <h3 className="h6">{e.type === 'in' ? 'Punch In' : 'Punch Out'}</h3>
                            <dl className="gps-details small mb-0">
                                <dt>Recorded</dt><dd>{clock(e.time)}, {formatDate(e.date)}</dd>
                                <dt>Phone clock</dt><dd>{clock(e.phone_time.slice(11, 16))}, {formatDate(e.phone_time.slice(0, 10))}</dd>
                                <dt>Location</dt><dd><Place event={e} />{e.latitude !== null && <div>{e.latitude}, {e.longitude}</div>}</dd>
                                {e.note && <><dt>Employee says</dt><dd>{e.note}</dd></>}
                                <dt>Opened in</dt><dd>{e.device || '—'}</dd>
                                <dt>Browser</dt><dd>{e.user_agent || '—'}</dd>
                                <dt>IP address</dt><dd>{e.ip_address || '—'}</dd>
                            </dl>
                        </Col>
                    ))}
                </Row>
                {session.machine_punches.length > 0 && <p className="mt-3 mb-0">Biometric machine that day: {session.machine_punches.map(clock).join(', ')}. The day runs from the first punch to the last, from either source. Breaks are not deducted.</p>}
                {session.flags.includes('crossed_midnight') && <p className="mt-3 mb-0">The Punch Out was after midnight. It counts for {formatDate(session.work_date)}, the day the session started.</p>}
                {session.flags.includes('too_long') && <Alert variant="warning" className="mt-3 mb-0 small">The Punch Out came too long after the Punch In, so it was probably forgotten. It is kept but does not count. Correct the day with the real time.</Alert>}
                {session.flags.includes('month_locked') && <Alert variant="warning" className="mt-3 mb-0 small">Payroll for that month was already locked, so the Punch Out does not change the day. Use a payroll adjustment if needed.</Alert>}
                {session.review_note && <p className="mt-3 mb-0">{session.reviewed_by || 'HR'}: {session.review_note}</p>}
                <p className="small text-muted mt-3 mb-0">A phone's location can be faked. Treat it as supporting information, not as proof.</p>

                {canReview && session.is_own && <Alert variant="info" className="mt-3 mb-0">Someone else must review your own attendance.</Alert>}
                {canReview && !session.is_own && (
                    <Form.Group controlId="gps-reason" className="mt-3">
                        <Form.Label>Reason for your decision</Form.Label>
                        <Form.Control as="textarea" rows={2} maxLength={500} value={reason} onChange={(e) => setReason(e.target.value)} />
                        <Form.Text>The employee sees it. The original punches are kept.</Form.Text>
                    </Form.Group>
                )}
                {error && <Alert variant="danger" className="mt-3 mb-0">{error}</Alert>}
            </Modal.Body>
            <Modal.Footer>
                {onCorrect && <Button variant="outline-secondary" className="me-auto" onClick={onCorrect}>Correct the day</Button>}
                {canReview && !session.is_own && (
                    <>
                        {onlyOutUnlocated && session.review_status !== 'partial' && <Button variant="outline-danger" disabled={disabled} onClick={() => decide('partial')}>Refuse Punch Out only</Button>}
                        {session.review_status !== 'rejected' && <Button variant="danger" disabled={disabled} onClick={() => decide('rejected')}>Refuse</Button>}
                        {session.review_status !== 'approved' && <Button disabled={disabled} onClick={() => decide('approved')}>Accept</Button>}
                    </>
                )}
            </Modal.Footer>
        </Modal>
    );
}
