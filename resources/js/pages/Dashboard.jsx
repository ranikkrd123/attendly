import { useEffect, useState } from 'react';
import { Alert, Card, Col, ProgressBar, Row, Spinner } from 'react-bootstrap';
import { Link } from 'react-router-dom';
import {
    PeopleFill,
    CheckCircleFill,
    XCircleFill,
    ClockFill,
    CalendarCheckFill,
    CashStack,
    PersonPlusFill,
    AwardFill,
    MegaphoneFill,
    CalendarPlusFill,
    FileEarmarkTextFill,
    PersonBadgeFill,
    BarChartFill,
    CalendarEventFill,
} from 'react-bootstrap-icons';
import {
    Area,
    AreaChart,
    CartesianGrid,
    Cell,
    Legend,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import api from '../api/client';
import { useAuth } from '../context/AuthContext';
import { PALETTE } from '../components/reports/reportColors';
import EmployeeAvatar from '../components/EmployeeAvatar';
import { formatINR } from '../utils/format';

const money = (n) => {
    const v = Number(n || 0);
    if (v >= 100000) return `₹${(v / 100000).toFixed(2)} L`;
    return formatINR(v);
};

function StatCard({ icon, colorClass, label, value, sub, to }) {
    const inner = (
        <>
            <div className="d-flex justify-content-between align-items-start">
                <div className={`stat-icon ${colorClass}`}>{icon}</div>
            </div>
            <div className="stat-value mt-3">{value}</div>
            <div className="stat-label">{label}</div>
            {sub && <div className="small text-muted mt-1">{sub}</div>}
        </>
    );
    return to
        ? <Link to={to} className="stat-card">{inner}</Link>
        : <div className="stat-card">{inner}</div>;
}

function CardShell({ title, action, children, bodyClass = '' }) {
    return (
        <Card className="h-100">
            <Card.Body className={bodyClass}>
                <div className="d-flex justify-content-between align-items-center mb-3">
                    <h6 className="hrms-card-title">{title}</h6>
                    {action}
                </div>
                {children}
            </Card.Body>
        </Card>
    );
}

function whenLabel(days, isToday) {
    if (isToday) return 'Today';
    if (days === 1) return '1 Day';
    return `${days} Days`;
}

function AnnouncementFeed({ items }) {
    if (!items || items.length === 0) {
        return <p className="text-muted text-center py-4 mb-0">No announcements yet.</p>;
    }
    return items.map((a) => (
        <Link to="/announcements" key={a.id} className="feed-item text-decoration-none text-body">
            <span className="feed-avatar"><MegaphoneFill /></span>
            <div className="flex-grow-1 min-w-0">
                <div className="fw-medium text-truncate">{a.title}</div>
                <div className="small text-muted">{a.day_label}</div>
            </div>
            {a.priority !== 'normal' && (
                <span className={`pill-badge ${a.priority === 'urgent' ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning-emphasis'}`}>
                    {a.priority}
                </span>
            )}
        </Link>
    ));
}

function EventFeed({ items }) {
    if (!items || items.length === 0) {
        return <p className="text-muted text-center py-4 mb-0">No upcoming events.</p>;
    }
    return items.map((e) => (
        <Link to="/notice-board" key={e.id} className="feed-item text-decoration-none text-body">
            <span className="feed-avatar"><CalendarEventFill /></span>
            <div className="flex-grow-1 min-w-0">
                <div className="fw-medium text-truncate">{e.title}</div>
                <div className="small text-muted">{e.day_label}{e.location ? ` · ${e.location}` : ''}</div>
            </div>
        </Link>
    ));
}

/* ---------------- Admin ---------------- */

function AdminDashboard({ data }) {
    const s = data.stats;
    const trend = data.attendance_trend || [];
    const leave = (data.leave_summary || []).map((l) => ({ name: l.name, value: l.days }));
    const depts = data.department_distribution || [];
    const totalLeave = leave.reduce((a, b) => a + b.value, 0);

    return (
        <>
            <Row className="g-3 mb-4">
                <Col xl={2} md={4} sm={6}>
                    <StatCard icon={<PeopleFill />} colorClass="soft-purple" label="Total Employees"
                        value={s.total_employees} to="/employees" />
                </Col>
                <Col xl={2} md={4} sm={6}>
                    <StatCard icon={<CheckCircleFill />} colorClass="soft-green" label="Present Today"
                        value={s.present_today} to="/attendance" />
                </Col>
                <Col xl={2} md={4} sm={6}>
                    <StatCard icon={<XCircleFill />} colorClass="soft-red" label="Absent Today"
                        value={s.absent_today} to="/attendance" />
                </Col>
                <Col xl={2} md={4} sm={6}>
                    <StatCard icon={<ClockFill />} colorClass="soft-amber" label="Late Today"
                        value={s.late_today} to="/attendance" />
                </Col>
                <Col xl={2} md={4} sm={6}>
                    <StatCard icon={<CalendarCheckFill />} colorClass="soft-blue" label="On Leave"
                        value={s.on_leave_today} to="/leave" />
                </Col>
                {s.payroll_this_month !== null && (
                    <Col xl={2} md={4} sm={6}>
                        <StatCard icon={<CashStack />} colorClass="soft-teal" label="Payroll This Month"
                            value={money(s.payroll_this_month)} to="/payroll" />
                    </Col>
                )}
            </Row>

            <Row className="g-3 mb-3">
                <Col lg={6}>
                    <CardShell title="Attendance Overview">
                        <ResponsiveContainer width="100%" height={260}>
                            <AreaChart data={trend} margin={{ top: 5, right: 10, left: -18, bottom: 0 }}>
                                <defs>
                                    <linearGradient id="gPresent" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="5%" stopColor="#059669" stopOpacity={0.35} />
                                        <stop offset="95%" stopColor="#059669" stopOpacity={0} />
                                    </linearGradient>
                                    <linearGradient id="gAbsent" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="5%" stopColor="#dc2626" stopOpacity={0.3} />
                                        <stop offset="95%" stopColor="#dc2626" stopOpacity={0} />
                                    </linearGradient>
                                </defs>
                                <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#e5e7eb" />
                                <XAxis dataKey="label" tick={{ fontSize: 11 }} interval="preserveStartEnd" />
                                <YAxis tick={{ fontSize: 11 }} allowDecimals={false} />
                                <Tooltip />
                                <Legend iconType="circle" />
                                <Area type="monotone" dataKey="present" name="Present" stroke="#059669" fill="url(#gPresent)" strokeWidth={2} />
                                <Area type="monotone" dataKey="absent" name="Absent" stroke="#dc2626" fill="url(#gAbsent)" strokeWidth={2} />
                                <Area type="monotone" dataKey="leave" name="Leave" stroke="#2563eb" fill="none" strokeWidth={2} />
                            </AreaChart>
                        </ResponsiveContainer>
                    </CardShell>
                </Col>

                <Col lg={3} md={6}>
                    <CardShell title="Leave Summary">
                        {leave.length === 0 ? (
                            <p className="text-muted text-center py-5 mb-0">No approved leave yet.</p>
                        ) : (
                            <>
                                <ResponsiveContainer width="100%" height={170}>
                                    <PieChart>
                                        <Pie data={leave} dataKey="value" nameKey="name" innerRadius={45} outerRadius={70} paddingAngle={2}>
                                            {leave.map((_, i) => <Cell key={i} fill={PALETTE[i % PALETTE.length]} />)}
                                        </Pie>
                                        <Tooltip />
                                    </PieChart>
                                </ResponsiveContainer>
                                <div className="mt-2">
                                    {leave.map((l, i) => (
                                        <div key={l.name} className="d-flex justify-content-between align-items-center small py-1">
                                            <span className="d-flex align-items-center gap-2">
                                                <span style={{ width: 10, height: 10, borderRadius: 3, background: PALETTE[i % PALETTE.length], display: 'inline-block' }} />
                                                {l.name}
                                            </span>
                                            <span className="text-muted">{l.value} ({totalLeave ? Math.round((l.value / totalLeave) * 100) : 0}%)</span>
                                        </div>
                                    ))}
                                </div>
                            </>
                        )}
                    </CardShell>
                </Col>

                <Col lg={3} md={6}>
                    <CardShell title="Upcoming Birthdays" action={<Link to="/employees" className="small text-decoration-none">View all</Link>}>
                        <BirthdayList birthdays={data.upcoming_birthdays} />
                    </CardShell>
                </Col>
            </Row>

            <Row className="g-3 mb-3">
                <Col lg={3} md={6}>
                    <CardShell title="Department Wise">
                        {depts.length === 0 ? (
                            <p className="text-muted text-center py-5 mb-0">No employees.</p>
                        ) : (
                            <>
                                <ResponsiveContainer width="100%" height={160}>
                                    <PieChart>
                                        <Pie data={depts} dataKey="count" nameKey="name" innerRadius={42} outerRadius={68} paddingAngle={2}>
                                            {depts.map((_, i) => <Cell key={i} fill={PALETTE[i % PALETTE.length]} />)}
                                        </Pie>
                                        <Tooltip />
                                    </PieChart>
                                </ResponsiveContainer>
                                <div className="mt-2">
                                    {depts.slice(0, 5).map((d, i) => (
                                        <div key={d.name} className="d-flex justify-content-between align-items-center small py-1">
                                            <span className="d-flex align-items-center gap-2 text-truncate">
                                                <span style={{ width: 10, height: 10, borderRadius: 3, background: PALETTE[i % PALETTE.length], display: 'inline-block' }} />
                                                {d.name}
                                            </span>
                                            <span className="text-muted">{d.count}</span>
                                        </div>
                                    ))}
                                </div>
                            </>
                        )}
                    </CardShell>
                </Col>

                <Col lg={3} md={6}>
                    <CardShell title="Recent Joiners" action={<Link to="/employees" className="small text-decoration-none">View all</Link>}>
                        {(!data.recent_joiners || data.recent_joiners.length === 0) ? (
                            <p className="text-muted text-center py-5 mb-0">No recent joiners.</p>
                        ) : data.recent_joiners.map((j) => (
                            <div className="feed-item" key={j.id || j.name}>
                                <EmployeeAvatar
                                    employeeId={j.id}
                                    name={j.name}
                                    hasProfilePhoto={j.has_profile_photo}
                                    className="feed-avatar"
                                />
                                <div className="flex-grow-1 min-w-0">
                                    <div className="fw-medium text-truncate">{j.name}</div>
                                    <div className="small text-muted text-truncate">{j.designation || '—'}</div>
                                </div>
                                <span className="small text-muted">{j.day_label}</span>
                            </div>
                        ))}
                    </CardShell>
                </Col>

                <Col lg={3} md={6}>
                    <CardShell title="Work Anniversaries">
                        {(!data.work_anniversaries || data.work_anniversaries.length === 0) ? (
                            <p className="text-muted text-center py-5 mb-0">None in the next 30 days.</p>
                        ) : data.work_anniversaries.map((a, i) => (
                            <div className="feed-item" key={i}>
                                <span className="feed-avatar"><AwardFill /></span>
                                <div className="flex-grow-1 min-w-0">
                                    <div className="fw-medium text-truncate">{a.name}</div>
                                    <div className="small text-muted">{a.day_label}</div>
                                </div>
                                <span className="pill-badge">{a.years} {a.years === 1 ? 'Year' : 'Years'}</span>
                            </div>
                        ))}
                    </CardShell>
                </Col>

                <Col lg={3} md={6}>
                    <CardShell title="Upcoming Holidays" action={<Link to="/holidays" className="small text-decoration-none">Manage</Link>}>
                        {(!data.upcoming_holidays || data.upcoming_holidays.length === 0) ? (
                            <p className="text-muted text-center py-5 mb-0">No upcoming holidays.</p>
                        ) : data.upcoming_holidays.map((h) => (
                            <div className="feed-item" key={h.id}>
                                <span className="feed-avatar"><CalendarEventFill /></span>
                                <div className="flex-grow-1 min-w-0">
                                    <div className="fw-medium text-truncate">{h.name}</div>
                                    <div className="small text-muted">{new Date(h.date).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' })}</div>
                                </div>
                            </div>
                        ))}
                    </CardShell>
                </Col>
            </Row>

            <Row className="g-3 mb-3">
                <Col lg={6}>
                    <CardShell title="Announcements" action={<Link to="/announcements" className="small text-decoration-none">View all</Link>}>
                        <AnnouncementFeed items={data.recent_announcements} />
                    </CardShell>
                </Col>
                <Col lg={6}>
                    <CardShell title="Upcoming Events" action={<Link to="/notice-board" className="small text-decoration-none">View all</Link>}>
                        <EventFeed items={data.upcoming_events} />
                    </CardShell>
                </Col>
            </Row>

            <Card>
                <Card.Body>
                    <h6 className="hrms-card-title mb-3">Quick Access</h6>
                    <Row className="g-2 text-center">
                        <QuickTile to="/attendance" icon={<CheckCircleFill />} color="soft-green" label="Attendance" />
                        <QuickTile to="/leave" icon={<CalendarCheckFill />} color="soft-amber" label="Leave" />
                        <QuickTile to="/payroll" icon={<CashStack />} color="soft-teal" label="Payroll" />
                        <QuickTile to="/employees" icon={<PersonPlusFill />} color="soft-purple" label="Add Employee" />
                        <QuickTile to="/reports" icon={<BarChartFill />} color="soft-blue" label="Reports" />
                        <QuickTile to="/holidays" icon={<CalendarPlusFill />} color="soft-red" label="Holidays" />
                        <QuickTile to="/announcements" icon={<MegaphoneFill />} color="soft-amber" label="Announcements" />
                        <QuickTile to="/notice-board" icon={<CalendarEventFill />} color="soft-purple" label="Notice Board" />
                        <QuickTile to="/salary-structures" icon={<FileEarmarkTextFill />} color="soft-blue" label="Salary" />
                    </Row>
                </Card.Body>
            </Card>
        </>
    );
}

/* ---------------- Employee ---------------- */

function EmployeeDashboard({ data }) {
    const m = data.month_summary;
    const profile = data.profile;
    return (
        <>
            {profile && !profile.is_complete && (
                <Alert variant="warning" className="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                    <div className="flex-grow-1">
                        <div className="fw-semibold mb-1">Complete your profile — currently {profile.percent}%</div>
                        <div className="small mb-2">
                            Upload Aadhaar, PAN, qualification, profile photo, and contact details to reach 100%.
                        </div>
                        <ProgressBar now={profile.percent} variant="warning" style={{ height: 8, maxWidth: 320 }} />
                    </div>
                    <Link to="/my-profile" className="btn btn-warning btn-sm fw-semibold">Complete profile</Link>
                </Alert>
            )}

            {profile?.is_complete && (
                <Alert variant="success" className="mb-4 py-2">
                    <CheckCircleFill className="me-2" />Your employee profile is 100% complete.
                </Alert>
            )}

            <Row className="g-3 mb-4">
                <Col xl={3} md={6}>
                    <StatCard icon={<CheckCircleFill />} colorClass="soft-green" label="Present (This Month)" value={m.present} to="/my-attendance" />
                </Col>
                <Col xl={3} md={6}>
                    <StatCard icon={<XCircleFill />} colorClass="soft-red" label="Absent (This Month)" value={m.absent} to="/my-attendance" />
                </Col>
                <Col xl={3} md={6}>
                    <StatCard icon={<CalendarCheckFill />} colorClass="soft-amber" label="Leave (This Month)" value={m.leave} to="/my-leave" />
                </Col>
                <Col xl={3} md={6}>
                    <StatCard icon={<ClockFill />} colorClass="soft-blue" label="Late Days (This Month)" value={m.late} to="/my-attendance" />
                </Col>
            </Row>

            <Row className="g-3 mb-3">
                <Col lg={7}>
                    <CardShell title={`Leave Balances (${new Date(data.today).getFullYear()})`}
                        action={<Link to="/my-leave" className="small text-decoration-none">Apply / view</Link>}>
                        {data.balances.length === 0 ? (
                            <p className="text-muted text-center py-4 mb-0">No leave balances allocated.</p>
                        ) : data.balances.map((b) => (
                            <div className="feed-item" key={b.code}>
                                <span className="feed-avatar"><CalendarCheckFill /></span>
                                <div className="flex-grow-1">
                                    <div className="fw-medium">{b.name} <span className="text-muted small">({b.code})</span></div>
                                    <div className="small text-muted">{b.used} used of {b.total}</div>
                                </div>
                                <span className="pill-badge">{b.remaining} left</span>
                            </div>
                        ))}
                    </CardShell>
                </Col>
                <Col lg={5}>
                    <CardShell title="Upcoming Birthdays">
                        <BirthdayList birthdays={data.upcoming_birthdays} />
                    </CardShell>
                </Col>
            </Row>

            <Row className="g-3">
                <Col lg={4}>
                    <CardShell title="Upcoming Holidays">
                        {data.upcoming_holidays.length === 0 ? (
                            <p className="text-muted text-center py-4 mb-0">No upcoming holidays.</p>
                        ) : data.upcoming_holidays.map((h) => (
                            <div className="feed-item" key={h.id}>
                                <span className="feed-avatar"><CalendarEventFill /></span>
                                <div className="flex-grow-1">
                                    <div className="fw-medium">{h.name}</div>
                                    <div className="small text-muted">{new Date(h.date).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' })}</div>
                                </div>
                            </div>
                        ))}
                    </CardShell>
                </Col>
                <Col lg={4}>
                    <CardShell title="Upcoming Events" action={<Link to="/notice-board" className="small text-decoration-none">View all</Link>}>
                        <EventFeed items={data.upcoming_events} />
                    </CardShell>
                </Col>
                <Col lg={4}>
                    <CardShell title="Announcements" action={<Link to="/announcements" className="small text-decoration-none">View all</Link>}>
                        <AnnouncementFeed items={data.recent_announcements} />
                    </CardShell>
                </Col>
            </Row>

            <Row className="g-3 mt-0">
                <Col lg={12}>
                    <Card className="h-100">
                        <Card.Body>
                            <h6 className="hrms-card-title mb-3">Quick Access</h6>
                            <Row className="g-2">
                                <QuickTile to="/my-attendance" icon={<CheckCircleFill />} color="soft-green" label="Attendance" span={4} />
                                <QuickTile to="/my-leave" icon={<CalendarCheckFill />} color="soft-amber" label="Apply Leave" span={4} />
                                <QuickTile to="/my-payslips" icon={<PersonBadgeFill />} color="soft-teal" label="Payslips" span={4} />
                                <QuickTile to="/my-profile" icon={<PersonBadgeFill />} color="soft-purple" label="My Profile" span={4} />
                                <QuickTile to="/announcements" icon={<MegaphoneFill />} color="soft-blue" label="Announcements" span={4} />
                                <QuickTile to="/notice-board" icon={<CalendarEventFill />} color="soft-purple" label="Notice Board" span={4} />
                            </Row>
                        </Card.Body>
                    </Card>
                </Col>
            </Row>
        </>
    );
}

function BirthdayList({ birthdays }) {
    if (!birthdays || birthdays.length === 0) {
        return <p className="text-muted text-center py-5 mb-0">No birthdays in 30 days.</p>;
    }
    return birthdays.slice(0, 5).map((b) => (
        <div className="feed-item" key={b.id || b.employee_code}>
            <EmployeeAvatar
                employeeId={b.id}
                name={b.name}
                hasProfilePhoto={b.has_profile_photo}
                className="feed-avatar soft-red"
            />
            <div className="flex-grow-1 min-w-0">
                <div className="fw-medium text-truncate">{b.name}</div>
                <div className="small text-muted">{b.day_label}</div>
            </div>
            <span className={`pill-badge${b.is_today ? ' birthday-today' : ''}`}>
                {whenLabel(b.days_until, b.is_today)}
            </span>
        </div>
    ));
}

function QuickTile({ to, icon, color, label, span = 3 }) {
    return (
        <Col xs={6} sm={4} md={span === 4 ? 4 : 3} lg={span === 4 ? 4 : true}>
            <Link to={to} className="quick-tile">
                <span className={`quick-icon ${color}`}>{icon}</span>
                <span className="small fw-medium">{label}</span>
            </Link>
        </Col>
    );
}

export default function Dashboard() {
    const { user, isAdmin } = useAuth();
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;
        (async () => {
            setLoading(true);
            setError('');
            try {
                const { data } = await api.get('/dashboard');
                if (active) setData(data);
            } catch (err) {
                if (active) setError(err.response?.data?.message || 'Failed to load dashboard.');
            } finally {
                if (active) setLoading(false);
            }
        })();
        return () => { active = false; };
    }, []);

    const today = new Date().toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });

    return (
        <div>
            <div className="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
                <div>
                    <h4 className="page-title mb-1">Dashboard</h4>
                    <p className="text-muted mb-0">
                        Welcome back, {user?.name?.split(' ')[0]}! Here's what's happening {isAdmin ? 'in your organization' : 'with you'}.
                    </p>
                </div>
                <span className="badge bg-white text-dark border px-3 py-2 d-flex align-items-center gap-2">
                    <CalendarCheckFill className="text-primary" /> {today}
                </span>
            </div>

            {error && <Alert variant="danger">{error}</Alert>}

            {loading ? (
                <div className="text-center py-5"><Spinner animation="border" /></div>
            ) : data ? (
                data.role === 'admin'
                    ? <AdminDashboard data={data} />
                    : <EmployeeDashboard data={data} />
            ) : null}
        </div>
    );
}
