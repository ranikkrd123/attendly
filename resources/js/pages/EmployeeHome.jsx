import { useCallback, useEffect, useState } from 'react';
import { Alert, Card, Col, ProgressBar, Row } from 'react-bootstrap';
import { Link } from 'react-router-dom';
import {
    BellFill, CalendarCheckFill, CalendarEventFill, CashStack, ChevronRight, Diagram3Fill, FileEarmarkTextFill,
    LaptopFill, MegaphoneFill, QuestionCircleFill, ReceiptCutoff,
} from 'react-bootstrap-icons';
import api from '../api/client';
import PunchCard from '../components/attendance/PunchCard';
import EmployeeAvatar from '../components/EmployeeAvatar';
import InstallCard from '../components/pwa/InstallCard';
import { errorMessage, LoadError, Loading } from '../components/ui/States';
import { useAuth } from '../context/AuthContext';
import { useNotifications } from '../context/NotificationContext';
import { MONTHS, statusMeta } from '../utils/attendance';
import { clock, duration, formatDate, formatINR, timeAgo } from '../utils/format';

export default function EmployeeHome() {
    const [data, setData] = useState(null);
    const [error, setError] = useState('');

    const load = useCallback(() => {
        setError('');
        api.get('/dashboard')
            .then((response) => setData(response.data))
            .catch((err) => setError(errorMessage(err, 'Your dashboard could not be loaded.')));
    }, []);

    useEffect(load, [load]);

    if (error) return <LoadError message={error} onRetry={load} />;
    if (!data) return <Loading />;

    const { employee, month_summary: month, profile } = data;
    const monthName = MONTHS[Number(data.today.slice(5, 7)) - 1];

    return (
        <div className="employee-page">
            <section className="home-hero mb-3">
                <EmployeeAvatar
                    employeeId={employee.id}
                    name={employee.name}
                    hasProfilePhoto={employee.has_profile_photo}
                    className="directory-avatar lg"
                />
                <div className="min-w-0">
                    <h1 className="home-hero-name">{employee.name}</h1>
                    <div className="home-hero-line">Employee ID {employee.employee_code}</div>
                    <div className="home-hero-line">{[employee.designation, employee.department].filter(Boolean).join(' · ')}</div>
                </div>
            </section>

            <PunchCard onRecorded={load} />
            <InstallCard />

            {!profile.is_complete && (
                <Link to="/my-profile" className="notice-row mb-3">
                    <div className="flex-grow-1">
                        <div className="fw-semibold">Complete your profile ({profile.percent}%)</div>
                        <ProgressBar now={profile.percent} variant="warning" className="my-2" style={{ height: 6 }} />
                        <div className="small">{profile.missing_count} item(s) pending</div>
                    </div>
                    <ChevronRight />
                </Link>
            )}

            <Row className="g-3">
                <Col lg={6}><Today today={data.today_attendance} date={data.today} /></Col>

                <Col lg={6}>
                    <Section title={`${monthName} attendance`} to="/my-attendance" link="View month">
                        <div className="summary-grid">
                            <Figure label="Present" value={month.present} tone="green" />
                            <Figure label="Absent" value={month.absent} tone="red" />
                            <Figure label="Leave" value={month.leave} tone="amber" />
                            <Figure label="Late" value={month.late} tone="blue" />
                        </div>
                    </Section>
                </Col>

                <Col lg={6}>
                    <Section title="Leave balance" to="/my-leave" link="Apply or view">
                        {data.pending_leaves > 0 && <Alert variant="warning" className="py-2 small">{data.pending_leaves} request(s) waiting for approval</Alert>}
                        {data.balances.length === 0 && <p className="text-muted mb-0">No leave balance has been added yet.</p>}
                        {data.balances.map((b) => (
                            <div className="line-item" key={b.code}>
                                <div>
                                    <div className="fw-medium">{b.name}</div>
                                    <div className="small text-muted">{b.used} used of {b.total}</div>
                                </div>
                                <div className="fs-5 fw-bold">{b.remaining}</div>
                            </div>
                        ))}
                    </Section>
                </Col>

                <Col lg={6}><LatestPayslip payslip={data.latest_payslip} /></Col>
                <Col lg={6}><RecentNotifications /></Col>

                <Col lg={6}>
                    <Section title="Announcements" to="/announcements">
                        {data.recent_announcements.length === 0 && <p className="text-muted mb-0">No announcements yet.</p>}
                        {data.recent_announcements.slice(0, 3).map((a) => (
                            <FeedRow key={a.id} to="/announcements" icon={<MegaphoneFill />} title={a.title} sub={a.day_label} />
                        ))}
                    </Section>
                </Col>

                <Col lg={6}>
                    <Section title="Upcoming holidays">
                        {data.upcoming_holidays.length === 0 && <p className="text-muted mb-0">No upcoming holidays.</p>}
                        {data.upcoming_holidays.slice(0, 3).map((h) => (
                            <FeedRow key={h.id} icon={<CalendarEventFill />} title={h.name} sub={formatDate(h.date)} />
                        ))}
                    </Section>
                </Col>

                {data.upcoming_events.length > 0 && (
                    <Col lg={6}>
                        <Section title="Upcoming events" to="/notice-board">
                            {data.upcoming_events.slice(0, 3).map((e) => (
                                <FeedRow key={e.id} to="/notice-board" icon={<CalendarEventFill />} title={e.title} sub={[e.day_label, e.location].filter(Boolean).join(' · ')} />
                            ))}
                        </Section>
                    </Col>
                )}

                {data.upcoming_birthdays.length > 0 && (
                    <Col lg={6}>
                        <Section title="Upcoming birthdays">
                            {data.upcoming_birthdays.slice(0, 3).map((b) => (
                                <div className="feed-item" key={b.id}>
                                    <EmployeeAvatar employeeId={b.id} name={b.name} hasProfilePhoto={b.has_profile_photo} className="feed-avatar soft-red" />
                                    <div className="min-w-0">
                                        <div className="fw-medium text-truncate">{b.name}</div>
                                        <div className="small text-muted">{b.is_today ? 'Today' : b.day_label}</div>
                                    </div>
                                </div>
                            ))}
                        </Section>
                    </Col>
                )}

                <Col xs={12}><MoreLinks /></Col>
            </Row>
        </div>
    );
}

function Section({ title, to, link = 'View all', children }) {
    return (
        <Card className="h-100">
            <Card.Body>
                <div className="d-flex justify-content-between align-items-center mb-2 card-heading">
                    <h2 className="hrms-card-title">{title}</h2>
                    {to && <Link to={to} className="card-link-small">{link}</Link>}
                </div>
                {children}
            </Card.Body>
        </Card>
    );
}

function Today({ today, date }) {
    const meta = statusMeta(today.status);
    const waiting = today.status === 'pending';

    return (
        <Section title="Today">
            <div className="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <div className="fw-semibold">{formatDate(date)}</div>
                    {today.shift && (
                        <div className="small text-muted">
                            {today.shift.name} · {clock(today.shift.start_time)} to {clock(today.shift.end_time)}
                        </div>
                    )}
                </div>
                <span className="day-status" style={{ background: meta.bg, color: meta.color }}>{waiting ? 'Not recorded yet' : meta.label || '—'}</span>
            </div>
            <div className="time-grid">
                <Time label="First punch" value={clock(today.check_in)} />
                <Time label="Last punch" value={clock(today.check_out)} />
                <Time label="First to last punch" value={duration(today.work_minutes)} />
            </div>
            {today.work_minutes !== null && <div className="small text-muted mt-2">Breaks are not deducted.</div>}
            {today.missing_checkout && <div className="small text-muted mt-2">No check-out yet today.</div>}
            {waiting && (
                <div className="small text-muted mt-2">
                    Attendance appears after HR imports the biometric machine records.
                </div>
            )}
        </Section>
    );
}

function Time({ label, value }) {
    return (
        <div>
            <div className="small text-muted">{label}</div>
            <div className="fw-semibold">{value}</div>
        </div>
    );
}

function Figure({ label, value, tone }) {
    return (
        <div className={`summary-figure soft-${tone}`}>
            <div className="summary-value">{value}</div>
            <div className="summary-label">{label}</div>
        </div>
    );
}

function LatestPayslip({ payslip }) {
    return (
        <Section title="Latest payslip" to="/my-payslips">
            {payslip ? (
                <Link to="/my-payslips" className="line-item text-decoration-none text-reset">
                    <div className="d-flex align-items-center gap-3">
                        <span className="stat-icon soft-green"><CashStack /></span>
                        <div>
                            <div className="fw-medium">{MONTHS[payslip.month - 1]} {payslip.year}</div>
                            <div className="small text-muted">Net pay</div>
                        </div>
                    </div>
                    <div className="fs-5 fw-bold">{formatINR(payslip.net_pay)}</div>
                </Link>
            ) : <p className="text-muted mb-0">No payslips yet. They appear here once payroll is finalised.</p>}
        </Section>
    );
}

function RecentNotifications() {
    const { items, unread, loadList } = useNotifications();

    useEffect(() => { loadList(); }, [loadList]);

    return (
        <Section title={unread > 0 ? `Notifications (${unread} new)` : 'Notifications'} to="/notifications">
            {items.length === 0 && <p className="text-muted mb-0">You are all caught up.</p>}
            {items.slice(0, 3).map((n) => (
                <FeedRow key={n.id} to="/notifications" icon={<BellFill />} title={n.title} sub={timeAgo(n.created_at)} strong={!n.read_at} />
            ))}
        </Section>
    );
}

function FeedRow({ to, icon, title, sub, strong = true }) {
    const Tag = to ? Link : 'div';

    return (
        <Tag to={to} className="feed-item text-decoration-none text-body">
            <span className="feed-avatar">{icon}</span>
            <div className="flex-grow-1 min-w-0">
                <div className={`text-truncate ${strong ? 'fw-medium' : ''}`}>{title}</div>
                <div className="small text-muted">{sub}</div>
            </div>
        </Tag>
    );
}

function MoreLinks() {
    const { can } = useAuth();
    const links = [
        { to: '/my-leave', label: 'Apply for leave', icon: <CalendarCheckFill />, color: 'amber' },
        { to: '/my-documents', label: 'Documents', icon: <FileEarmarkTextFill />, color: 'blue' },
        { to: '/reimbursement', label: 'Reimbursements', icon: <ReceiptCutoff />, color: 'teal' },
        { to: '/my-assets', label: 'My assets', icon: <LaptopFill />, color: 'purple' },
        ...(can('directory.view') ? [{ to: '/directory', label: 'Directory', icon: <Diagram3Fill />, color: 'green' }] : []),
        { to: '/help', label: 'Help & Support', icon: <QuestionCircleFill />, color: 'red' },
    ];

    return (
        <Section title="More">
            <div className="tile-grid">
                {links.map((l) => (
                    <Link key={l.to} to={l.to} className="quick-tile">
                        <span className={`quick-icon soft-${l.color}`}>{l.icon}</span>
                        <span className="small fw-medium">{l.label}</span>
                    </Link>
                ))}
            </div>
        </Section>
    );
}
