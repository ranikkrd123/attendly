import { useCallback, useEffect, useState } from 'react';
import { Alert, Button, Card, Modal, Spinner } from 'react-bootstrap';
import { ChevronLeft, ChevronRight, ExclamationCircleFill, Fingerprint, GeoAltFill } from 'react-bootstrap-icons';
import api from '../api/client';
import PunchCard from '../components/attendance/PunchCard';
import DemoDaysNotice from '../components/attendance/DemoDaysNotice';
import PageHeader from '../components/ui/PageHeader';
import { errorMessage, LoadError, Loading } from '../components/ui/States';
import { MONTHS, statusMeta } from '../utils/attendance';
import { todayString } from '../utils/dates';
import { clock, duration, shiftClock } from '../utils/format';
import { reviewText } from '../utils/gpsAttendance';

const pad = (n) => String(n).padStart(2, '0');
const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

export default function MyAttendance() {
    const today = todayString();
    const [thisYear, thisMonth] = today.split('-').map(Number);
    const [period, setPeriod] = useState({ year: thisYear, month: thisMonth });
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [openDay, setOpenDay] = useState(null);
    const { year, month } = period;

    const load = useCallback(() => {
        let current = true;
        setData(null);
        setError('');
        api.get('/attendance/my', { params: { month, year } })
            .then((response) => { if (current) setData(response.data); })
            .catch((err) => { if (current) setError(errorMessage(err, 'Your attendance could not be loaded.')); });

        // A slow reply for an earlier month must not replace the one now shown.
        return () => { current = false; };
    }, [month, year]);

    useEffect(load, [load]);

    const move = (step) => {
        const next = new Date(year, month - 1 + step, 1);
        setPeriod({ year: next.getFullYear(), month: next.getMonth() + 1 });
    };
    const isLatest = year === thisYear && month === thisMonth;

    const employee = data?.employee;
    const days = employee
        ? Array.from({ length: data.days_in_month }, (_, i) => i + 1)
            .map((d) => ({ date: `${year}-${pad(month)}-${pad(d)}`, number: d, ...employee.days[d] }))
            .filter((d) => d.date <= today && d.status)
            .reverse()
        : [];

    return (
        <div className="employee-page">
            <PageHeader title="Attendance" />

            {isLatest && <PunchCard onRecorded={load} />}

            <div className="month-picker mb-3">
                <Button variant="light" className="border" onClick={() => move(-1)} aria-label="Previous month"><ChevronLeft /></Button>
                <div className="fw-semibold" aria-live="polite">{MONTHS[month - 1]} {year}</div>
                <Button variant="light" className="border" onClick={() => move(1)} disabled={isLatest} aria-label="Next month"><ChevronRight /></Button>
            </div>

            {error && <LoadError message={error} onRetry={load} />}
            {!error && !data && <Loading />}

            {employee && (
                <>
                    <DemoDaysNotice count={data.demo_days_excluded} />

                    <div className="summary-grid mb-3">
                        {[['Present', employee.summary.present + employee.summary.wfh, 'green'], ['Absent', employee.summary.absent, 'red'],
                            ['Leave', employee.summary.leave + employee.summary.half_day, 'amber'], ['Late', employee.summary.late, 'blue']].map(([label, value, tone]) => (
                            <div key={label} className={`summary-figure soft-${tone}`}>
                                <div className="summary-value">{value}</div>
                                <div className="summary-label">{label}</div>
                            </div>
                        ))}
                    </div>

                    <Card className="data-card">
                        {days.length === 0 && <Card.Body className="text-center text-muted py-5">No attendance to show for this month.</Card.Body>}
                        {days.map((day) => {
                            const meta = statusMeta(day.status);
                            return (
                                <button type="button" key={day.date} className="day-row" onClick={() => setOpenDay(day)}>
                                    <span className="day-number">
                                        <span className="fw-bold">{day.number}</span>
                                        <span className="small text-muted">{WEEKDAYS[new Date(year, month - 1, day.number).getDay()]}</span>
                                    </span>
                                    <span className="flex-grow-1 min-w-0">
                                        {day.check_in ? (
                                            <>
                                                <span className="d-block fw-medium">{shiftClock(day.check_in, day.check_in_next_day)} – {shiftClock(day.check_out, day.check_out_next_day)}</span>
                                                <span className="d-block small text-muted">
                                                    {day.missing_checkout ? <span className="text-danger">Missing punch</span> : `${duration(day.work_minutes)} from first to last punch`}
                                                    {day.late_minutes > 0 && ` · ${day.late_minutes} min late`}
                                                </span>
                                            </>
                                        ) : <span className="text-muted">{day.holiday_name || (day.status === 'absent' ? 'No punches' : '')}</span>}
                                    </span>
                                    <span className="day-status" style={{ background: meta.bg, color: meta.color }}>{day.status === 'pending' ? 'Not recorded yet' : meta.label}</span>
                                </button>
                            );
                        })}
                    </Card>

                    <p className="small text-muted mt-3">
                        Attendance comes from Punch In and Punch Out, and from the biometric machine once HR imports its records. If a day looks wrong, contact HR.
                    </p>
                </>
            )}

            {openDay && <DayDetails day={openDay} onClose={() => setOpenDay(null)} />}
        </div>
    );
}

function DayDetails({ day, onClose }) {
    const [punches, setPunches] = useState(null);
    const [sessions, setSessions] = useState([]);
    const [error, setError] = useState('');
    const meta = statusMeta(day.status);

    useEffect(() => {
        let current = true;
        api.get(`/attendance/my/${day.date}`)
            .then(({ data }) => { if (current) { setPunches(data.data.punches); setSessions(data.data.sessions); } })
            .catch((err) => { if (current) setError(errorMessage(err, 'The punches could not be loaded.')); });
        return () => { current = false; };
    }, [day.date]);

    const title = new Date(`${day.date}T00:00`).toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

    return (
        <Modal show onHide={onClose} centered>
            <Modal.Header closeButton><Modal.Title className="h6">{title}</Modal.Title></Modal.Header>
            <Modal.Body>
                <span className="day-status" style={{ background: meta.bg, color: meta.color }}>{day.status === 'pending' ? 'Not recorded yet' : meta.label}</span>
                {day.holiday_name && <span className="ms-2">{day.holiday_name}</span>}

                <div className="time-grid my-3">
                    <div><div className="small text-muted">First punch</div><div className="fw-semibold">{shiftClock(day.check_in, day.check_in_next_day)}</div></div>
                    <div><div className="small text-muted">Last punch</div><div className="fw-semibold">{shiftClock(day.check_out, day.check_out_next_day)}</div></div>
                    <div><div className="small text-muted">First to last punch</div><div className="fw-semibold">{duration(day.work_minutes)}</div></div>
                </div>
                {day.work_minutes > 0 && <p className="small text-muted mb-2">Breaks are not deducted.</p>}

                {day.missing_checkout && (
                    <Alert variant="warning" className="small py-2"><ExclamationCircleFill className="me-2" />There is no check-out for this day, so the time between first and last punch is not known.</Alert>
                )}
                {day.late_minutes > 0 && <p className="small mb-2">Late by {day.late_minutes} minutes.</p>}
                {day.is_corrected && <p className="small mb-2">HR has corrected this day.</p>}

                <h3 className="h6 mt-3">Recorded punches</h3>
                {error && <div className="small text-danger">{error}</div>}
                {!error && !punches && <Spinner animation="border" size="sm" />}
                {punches?.length === 0 && <div className="small text-muted">No punches are recorded for this day.</div>}
                {punches?.map((p, i) => (
                    <div key={i} className="line-item">
                        <span>{p.direction ? <GeoAltFill className="me-2 text-primary" /> : <Fingerprint className="me-2 text-primary" />}{shiftClock(p.time, p.next_day)}</span>
                        <span className="small text-muted">{p.direction && `${p.direction === 'in' ? 'Punch In' : 'Punch Out'} · `}{p.source}</span>
                    </div>
                ))}
                {sessions.filter(reviewText).map((s) => (
                    <Alert key={s.id} variant="info" className="small py-2 mt-3 mb-0">
                        Phone punches at {clock(s.started)}{s.ended && ` and ${clock(s.ended)}`}: {reviewText(s)}.{s.review_note && ` ${s.review_note}`}
                    </Alert>
                ))}
            </Modal.Body>
        </Modal>
    );
}
