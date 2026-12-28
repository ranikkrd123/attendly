import { useCallback, useEffect, useState } from 'react';
import {
    Alert,
    Button,
    Card,
    Col,
    Form,
    Modal,
    Nav,
    Row,
    Spinner,
} from 'react-bootstrap';
import {
    Search,
    Funnel,
    PeopleFill,
    Diagram3Fill,
    EnvelopeFill,
    TelephoneFill,
    PersonBadgeFill,
    BuildingFill,
    AwardFill,
} from 'react-bootstrap-icons';
import api from '../api/client';
import PageHeader from '../components/ui/PageHeader';
import StatCard from '../components/ui/StatCard';
import Paginator from '../components/ui/Paginator';
import EmployeeAvatar from '../components/EmployeeAvatar';

const emptyFilters = { search: '', department_id: '', designation_id: '' };

function fmtDate(d) {
    if (!d) return '—';
    return new Date(d).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

function OrgEmployeeNode({ node, onSelect, depth = 0 }) {
    return (
        <div className={`org-node ${depth === 0 ? 'org-node-root' : ''}`}>
            <button type="button" className="org-card" onClick={() => onSelect(node.id)}>
                <EmployeeAvatar
                    employeeId={node.id}
                    name={node.name}
                    hasProfilePhoto={node.has_profile_photo}
                    className="org-avatar"
                />
                <span className="org-name">{node.name}</span>
                <span className="org-role">{node.designation || '—'}</span>
                {node.department && <span className="org-dept">{node.department}</span>}
                {node.direct_reports_count > 0 && (
                    <span className="org-reports">{node.direct_reports_count} reports</span>
                )}
            </button>
            {node.children?.length > 0 && (
                <div className="org-children">
                    {node.children.map((child) => (
                        <OrgEmployeeNode key={child.id} node={child} onSelect={onSelect} depth={depth + 1} />
                    ))}
                </div>
            )}
        </div>
    );
}

function OrgDepartmentNode({ node, onSelect }) {
    return (
        <div className="org-node org-node-root org-dept-group">
            <div className="org-dept-header">
                <BuildingFill className="me-2" size={16} />
                {node.name}
                <span className="ms-2 text-muted small">({node.employee_count})</span>
            </div>
            <div className="org-children org-children-flat">
                {node.children.map((child) => (
                    <OrgEmployeeNode key={child.id} node={child} onSelect={onSelect} depth={0} />
                ))}
            </div>
        </div>
    );
}

export default function Directory() {
    const [tab, setTab] = useState('search');
    const [stats, setStats] = useState(null);
    const [filters, setFilters] = useState({ departments: [], designations: [] });
    const [applied, setApplied] = useState(emptyFilters);
    const [draft, setDraft] = useState(emptyFilters);
    const [items, setItems] = useState([]);
    const [meta, setMeta] = useState(null);
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(12);
    const [loading, setLoading] = useState(true);
    const [alert, setAlert] = useState({ type: '', message: '' });

    const [orgChart, setOrgChart] = useState(null);
    const [orgLoading, setOrgLoading] = useState(false);

    const [profile, setProfile] = useState(null);
    const [profileLoading, setProfileLoading] = useState(false);

    useEffect(() => {
        api.get('/directory/filters').then(({ data }) => setFilters(data)).catch(() => {});
        api.get('/directory/stats').then(({ data }) => setStats(data)).catch(() => {});
    }, []);

    const loadSearch = useCallback(async () => {
        setLoading(true);
        try {
            const params = {
                ...Object.fromEntries(Object.entries(applied).filter(([, v]) => v !== '')),
                page,
                per_page: perPage,
            };
            const { data } = await api.get('/directory', { params });
            setItems(data.data);
            setMeta({
                current_page: data.current_page,
                last_page: data.last_page,
                from: data.from,
                to: data.to,
                total: data.total,
            });
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load directory.' });
        } finally {
            setLoading(false);
        }
    }, [applied, page, perPage]);

    const loadOrgChart = useCallback(async () => {
        setOrgLoading(true);
        try {
            const { data } = await api.get('/directory/org-chart');
            setOrgChart(data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load org chart.' });
        } finally {
            setOrgLoading(false);
        }
    }, []);

    useEffect(() => {
        if (tab === 'search') loadSearch();
    }, [tab, loadSearch]);

    useEffect(() => {
        if (tab === 'org-chart') loadOrgChart();
    }, [tab, loadOrgChart]);

    const openProfile = async (id) => {
        if (typeof id === 'string' && id.startsWith('dept-')) return;
        setProfileLoading(true);
        setProfile({ id });
        try {
            const { data } = await api.get(`/directory/${id}`);
            setProfile(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load profile.' });
            setProfile(null);
        } finally {
            setProfileLoading(false);
        }
    };

    const applyFilters = () => { setPage(1); setApplied({ ...draft }); };
    const resetFilters = () => { setDraft(emptyFilters); setApplied(emptyFilters); setPage(1); };

    return (
        <div>
            <PageHeader
                title="Employee Directory"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Directory' }]}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            {stats && (
                <Row className="g-3 mb-4">
                    <Col xl={4} md={6}>
                        <StatCard icon={<PeopleFill />} colorClass="soft-blue" label="Active Employees" value={stats.total_active} />
                    </Col>
                    <Col xl={4} md={6}>
                        <StatCard icon={<BuildingFill />} colorClass="soft-green" label="Departments" value={stats.departments} />
                    </Col>
                    <Col xl={4} md={6}>
                        <StatCard icon={<Diagram3Fill />} colorClass="soft-purple" label="In Org Chart" value={stats.with_manager} />
                    </Col>
                </Row>
            )}

            <Card className="data-card mb-3">
                <div className="data-toolbar flex-column align-items-stretch gap-3">
                    <Nav variant="tabs" className="border-0 notice-tabs">
                        <Nav.Item>
                            <Nav.Link active={tab === 'search'} onClick={() => setTab('search')}>
                                <Search className="me-2" size={15} /> Search
                            </Nav.Link>
                        </Nav.Item>
                        <Nav.Item>
                            <Nav.Link active={tab === 'org-chart'} onClick={() => setTab('org-chart')}>
                                <Diagram3Fill className="me-2" size={15} /> Org Chart
                            </Nav.Link>
                        </Nav.Item>
                    </Nav>

                    {tab === 'search' && (
                        <div className="d-flex flex-wrap align-items-center gap-2">
                            <div className="input-group input-group-sm" style={{ width: 240 }}>
                                <span className="input-group-text bg-white"><Search size={14} /></span>
                                <Form.Control
                                    placeholder="Name, code, email..."
                                    value={draft.search}
                                    onChange={(e) => setDraft({ ...draft, search: e.target.value })}
                                    onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                                />
                            </div>
                            <Form.Select size="sm" value={draft.department_id} onChange={(e) => setDraft({ ...draft, department_id: e.target.value })} style={{ width: 160 }}>
                                <option value="">All departments</option>
                                {filters.departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                            </Form.Select>
                            <Form.Select size="sm" value={draft.designation_id} onChange={(e) => setDraft({ ...draft, designation_id: e.target.value })} style={{ width: 160 }}>
                                <option value="">All designations</option>
                                {filters.designations.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                            </Form.Select>
                            <Button variant="light" className="border btn-sm" onClick={applyFilters}>
                                <Funnel className="me-1" size={13} /> Filter
                            </Button>
                            {(applied.search || applied.department_id || applied.designation_id) && (
                                <Button variant="link" className="btn-sm text-muted" onClick={resetFilters}>Reset</Button>
                            )}
                        </div>
                    )}
                </div>
            </Card>

            {tab === 'search' ? (
                loading ? (
                    <div className="text-center py-5"><Spinner animation="border" /></div>
                ) : items.length === 0 ? (
                    <Card className="data-card"><p className="text-muted text-center py-5 mb-0">No employees found.</p></Card>
                ) : (
                    <>
                        <Row className="g-3">
                            {items.map((emp) => (
                                <Col xl={3} lg={4} md={6} key={emp.id}>
                                    <Card className="data-card directory-card h-100" role="button" onClick={() => openProfile(emp.id)}>
                                        <Card.Body>
                                            <div className="d-flex align-items-start gap-3">
                                                <EmployeeAvatar
                                                    employeeId={emp.id}
                                                    name={emp.name}
                                                    hasProfilePhoto={emp.has_profile_photo}
                                                    className="directory-avatar"
                                                />
                                                <div className="min-w-0 flex-grow-1">
                                                    <h6 className="fw-semibold mb-0 text-truncate">{emp.name}</h6>
                                                    <div className="small text-muted">{emp.employee_code}</div>
                                                    <div className="small mt-1">{emp.designation || '—'}</div>
                                                    <div className="small text-muted">{emp.department || '—'}</div>
                                                </div>
                                            </div>
                                            <div className="directory-contact mt-3 small">
                                                {emp.email && (
                                                    <div className="text-truncate"><EnvelopeFill className="me-1 text-muted" size={12} />{emp.email}</div>
                                                )}
                                                {emp.phone && (
                                                    <div><TelephoneFill className="me-1 text-muted" size={12} />{emp.phone}</div>
                                                )}
                                            </div>
                                        </Card.Body>
                                    </Card>
                                </Col>
                            ))}
                        </Row>
                        {meta && (
                            <div className="mt-3">
                                <Paginator meta={meta} perPage={perPage} onPageChange={setPage} onPerPageChange={(n) => { setPerPage(n); setPage(1); }} />
                            </div>
                        )}
                    </>
                )
            ) : orgLoading ? (
                <div className="text-center py-5"><Spinner animation="border" /></div>
            ) : (
                <Card className="data-card">
                    <div className="p-3 border-bottom small text-muted">
                        {orgChart?.mode === 'department'
                            ? 'Showing department groups — assign reporting managers on the Employees page for a hierarchy view.'
                            : `${orgChart?.total_active ?? 0} employees · click a person for details`}
                    </div>
                    <div className="org-chart-scroll p-4">
                        {!orgChart?.roots?.length ? (
                            <p className="text-muted text-center py-5 mb-0">No active employees to display.</p>
                        ) : orgChart.mode === 'department' ? (
                            <div className="org-forest">
                                {orgChart.roots.map((node) => (
                                    <OrgDepartmentNode key={node.id} node={node} onSelect={openProfile} />
                                ))}
                            </div>
                        ) : (
                            <div className="org-forest org-forest-hierarchy">
                                {orgChart.roots.map((node) => (
                                    <OrgEmployeeNode key={node.id} node={node} onSelect={openProfile} />
                                ))}
                            </div>
                        )}
                    </div>
                </Card>
            )}

            <Modal show={!!profile} onHide={() => setProfile(null)} centered>
                <Modal.Header closeButton>
                    <Modal.Title>Employee Profile</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {profileLoading ? (
                        <div className="text-center py-4"><Spinner animation="border" size="sm" /></div>
                    ) : profile?.name && (
                        <>
                            <div className="text-center mb-4">
                                <EmployeeAvatar
                                    employeeId={profile.id}
                                    name={profile.name}
                                    hasProfilePhoto={profile.has_profile_photo}
                                    className="directory-avatar lg mx-auto mb-2"
                                />
                                <h5 className="fw-semibold mb-0">{profile.name}</h5>
                                <div className="text-muted small">{profile.employee_code}</div>
                            </div>
                            <Row className="g-3 small">
                                <Col xs={12} className="d-flex align-items-center gap-2">
                                    <AwardFill className="text-muted" /> {profile.designation || '—'}
                                </Col>
                                <Col xs={12} className="d-flex align-items-center gap-2">
                                    <BuildingFill className="text-muted" /> {profile.department || '—'}
                                </Col>
                                <Col xs={12} className="d-flex align-items-center gap-2">
                                    <PersonBadgeFill className="text-muted" /> Manager: {profile.manager_name || '—'}
                                </Col>
                                <Col xs={12} className="d-flex align-items-center gap-2">
                                    <EnvelopeFill className="text-muted" />
                                    {profile.email ? <a href={`mailto:${profile.email}`}>{profile.email}</a> : '—'}
                                </Col>
                                {profile.phone && (
                                    <Col xs={12} className="d-flex align-items-center gap-2">
                                        <TelephoneFill className="text-muted" />
                                        <a href={`tel:${profile.phone}`}>{profile.phone}</a>
                                    </Col>
                                )}
                                {profile.joining_date && (
                                    <Col xs={12} className="text-muted">Joined {fmtDate(profile.joining_date)}</Col>
                                )}
                            </Row>
                            {profile.direct_reports?.length > 0 && (
                                <div className="mt-4">
                                    <h6 className="small fw-semibold text-muted mb-2">Direct Reports ({profile.direct_reports.length})</h6>
                                    <div className="d-flex flex-column gap-1">
                                        {profile.direct_reports.map((r) => (
                                            <button
                                                key={r.id}
                                                type="button"
                                                className="btn btn-light border btn-sm text-start"
                                                onClick={() => openProfile(r.id)}
                                            >
                                                {r.name}
                                                <span className="text-muted ms-2">{r.designation}</span>
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={() => setProfile(null)}>Close</Button>
                </Modal.Footer>
            </Modal>
        </div>
    );
}
