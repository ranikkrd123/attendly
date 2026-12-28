import { useCallback, useEffect, useState } from 'react';
import { Alert, Button, Card, Col, Form, InputGroup, Modal, Row, Spinner } from 'react-bootstrap';
import { Link } from 'react-router-dom';
import {
    PeopleFill,
    PersonCheckFill,
    PersonDashFill,
    CalendarCheckFill,
    PersonPlusFill,
    Upload,
    Download,
    Funnel,
    Search,
} from 'react-bootstrap-icons';
import api from '../api/client';
import PageHeader from '../components/ui/PageHeader';
import StatCard from '../components/ui/StatCard';
import StatusPill from '../components/ui/StatusPill';
import RowActions from '../components/ui/RowActions';
import Paginator from '../components/ui/Paginator';
import EmployeeAvatar from '../components/EmployeeAvatar';
import { useAuth } from '../context/AuthContext';
import { todayString } from '../utils/dates';
import { formatINR } from '../utils/format';

const defaultSalary = (joiningDate = '') => ({
    enabled: true,
    has_existing: false,
    effective_from: joiningDate || todayString(),
    basic: '',
    hra: '',
    special_allowance: '',
    tds_amount: '',
    pf_applicable: true,
    esi_applicable: true,
    pt_applicable: true,
    remarks: 'Initial salary at joining',
});

const emptyForm = {
    employee_code: '',
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    whatsapp_phone: '',
    date_of_birth: '',
    bank_name: '',
    bank_account_no: '',
    bank_ifsc: '',
    department_id: '',
    designation_id: '',
    employment_type: '',
    manager_id: '',
    shift_id: '',
    joining_date: '',
    status: 'active',
    create_account: false,
    send_invitation: false,
    password: '',
};

const emptyFilters = { search: '', department_id: '', designation_id: '', shift_id: '', status: '' };

function fmtDate(d) {
    return d ? new Date(d).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }) : '—';
}

export default function Employees() {
    const { can } = useAuth();
    const canSetSalary = can('salary_structures.create');
    const newSalary = (joiningDate) => ({ ...defaultSalary(joiningDate), enabled: canSetSalary });
    const [items, setItems] = useState([]);
    const [meta, setMeta] = useState(null);
    const [loading, setLoading] = useState(true);
    const [stats, setStats] = useState(null);

    const [filters, setFilters] = useState(emptyFilters);
    const [applied, setApplied] = useState(emptyFilters);
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(10);

    const [options, setOptions] = useState({ departments: [], designations: [], shifts: [] });
    const [alert, setAlert] = useState({ type: '', message: '' });
    const [showModal, setShowModal] = useState(false);
    const [inviting, setInviting] = useState(false);
    const [editing, setEditing] = useState(null);
    const [viewing, setViewing] = useState(null);
    const [form, setForm] = useState(emptyForm);
    const [salary, setSalary] = useState(defaultSalary());
    const [salaryLoading, setSalaryLoading] = useState(false);
    const [saving, setSaving] = useState(false);
    const [statusTarget, setStatusTarget] = useState(null);
    const [statusForm, setStatusForm] = useState({ exit_date: '', reason: '' });
    const [statusError, setStatusError] = useState('');
    const [statusSaving, setStatusSaving] = useState(false);

    const loadOptions = useCallback(async () => {
        try {
            const { data } = await api.get('/employees/form-data');
            setOptions(data);
        } catch { /* ignore */ }
    }, []);

    const loadStats = useCallback(async () => {
        try {
            const { data } = await api.get('/employees/stats');
            setStats(data);
        } catch { /* ignore */ }
    }, []);

    const loadItems = useCallback(async () => {
        setLoading(true);
        try {
            const params = { ...Object.fromEntries(Object.entries(applied).filter(([, v]) => v !== '')), page, per_page: perPage };
            const { data } = await api.get('/employees', { params });
            setItems(data.data);
            setMeta({ current_page: data.current_page, last_page: data.last_page, from: data.from, to: data.to, total: data.total });
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load employees.' });
        } finally {
            setLoading(false);
        }
    }, [applied, page, perPage]);

    useEffect(() => { loadOptions(); loadStats(); }, [loadOptions, loadStats]);
    useEffect(() => { loadItems(); }, [loadItems]);

    const applyFilters = () => { setPage(1); setApplied({ ...filters }); };
    const resetFilters = () => { setFilters(emptyFilters); setApplied(emptyFilters); setPage(1); };

    const openCreate = () => {
        setEditing(null);
        setForm(emptyForm);
        setSalary(newSalary());
        setShowModal(true);
    };

    const loadSalaryForEdit = async (employeeId, joiningDate) => {
        setSalaryLoading(true);
        try {
            const { data } = await api.get(`/employees/${employeeId}`);
            const s = data.data.salary_summary;
            if (s) {
                const findAmount = (name) => s.components.find((c) => c.name.toLowerCase().includes(name.toLowerCase()))?.amount ?? '';
                setSalary({
                    enabled: false,
                    has_existing: true,
                    effective_from: s.effective_from,
                    basic: String(findAmount('basic') || ''),
                    hra: String(findAmount('hra') || ''),
                    special_allowance: String(findAmount('special') || ''),
                    tds_amount: String(s.tds_amount || ''),
                    pf_applicable: s.pf_applicable,
                    esi_applicable: s.esi_applicable,
                    pt_applicable: s.pt_applicable,
                    remarks: '',
                    existing_gross: s.gross,
                    existing_net: s.net,
                });
            } else {
                setSalary({ ...newSalary(joiningDate), enabled: false });
            }
        } catch {
            setSalary({ ...newSalary(joiningDate), enabled: false });
        } finally {
            setSalaryLoading(false);
        }
    };

    const changeInvitation = async (action) => {
        if (action === 'delete' && !window.confirm('Revoke this invitation? The emailed link will stop working.')) return;
        setInviting(true);
        try {
            const { data } = await api[action](`/employees/${editing.id}/invitation`);
            setAlert({ type: 'success', message: data.message });
            setShowModal(false);
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'The invitation could not be changed.' });
            setShowModal(false);
        } finally {
            setInviting(false);
        }
    };

    const openEdit = (item) => {
        setEditing(item);
        const joiningDate = item.joining_date ? item.joining_date.substring(0, 10) : '';
        setForm({
            employee_code: item.employee_code,
            first_name: item.first_name,
            last_name: item.last_name || '',
            email: item.email,
            phone: item.phone || '',
            whatsapp_phone: item.whatsapp_phone || '',
            date_of_birth: item.date_of_birth ? item.date_of_birth.substring(0, 10) : '',
            bank_name: item.bank_name || '',
            bank_account_no: item.bank_account_no || '',
            bank_ifsc: item.bank_ifsc || '',
            department_id: item.department_id || '',
            designation_id: item.designation_id || '',
            employment_type: item.employment_type || '',
            manager_id: item.manager_id || '',
            shift_id: item.shift_id || '',
            joining_date: joiningDate,
            status: item.status,
            create_account: false,
            send_invitation: false,
            password: '',
        });
        setSalary({ ...newSalary(joiningDate), enabled: false });
        setShowModal(true);
        if (canSetSalary) loadSalaryForEdit(item.id, joiningDate);
    };

    const openView = async (item) => {
        setViewing({ ...item, _loading: true });
        try {
            const { data } = await api.get(`/employees/${item.id}`);
            setViewing(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load employee details.' });
            setViewing(null);
        }
    };

    const buildSalaryPayload = () => {
        const components = [];
        if (salary.basic) components.push({ category: 'earning', name: 'Basic', amount: Number(salary.basic) });
        if (salary.hra) components.push({ category: 'earning', name: 'HRA', amount: Number(salary.hra) });
        if (salary.special_allowance) {
            components.push({ category: 'earning', name: 'Special Allowance', amount: Number(salary.special_allowance) });
        }
        return {
            enabled: true,
            effective_from: salary.effective_from,
            remarks: salary.remarks || null,
            pf_applicable: salary.pf_applicable,
            esi_applicable: salary.esi_applicable,
            pt_applicable: salary.pt_applicable,
            tds_amount: Number(salary.tds_amount) || 0,
            components,
        };
    };

    const handleSave = async (e) => {
        e.preventDefault();
        setSaving(true);
        setAlert({ type: '', message: '' });
        const payload = { ...form };
        if (salary.enabled) {
            const salaryPayload = buildSalaryPayload();
            if (salaryPayload.components.length === 0 || !salary.basic) {
                setAlert({ type: 'danger', message: 'Enter at least Basic salary when setting up salary structure.' });
                setSaving(false);
                return;
            }
            payload.salary_structure = salaryPayload;
        }
        try {
            if (editing) {
                const { data } = await api.put(`/employees/${editing.id}`, payload);
                setAlert({ type: data.invitation_sent === false ? 'warning' : 'success', message: data.message });
            } else {
                const { data } = await api.post('/employees', payload);
                setAlert({ type: data.invitation_sent === false ? 'warning' : 'success', message: data.message });
            }
            setShowModal(false);
            loadItems();
            loadStats();
        } catch (err) {
            const msg = err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Save failed.';
            setAlert({ type: 'danger', message: msg });
        } finally {
            setSaving(false);
        }
    };

    const openStatus = (item) => {
        setStatusTarget(item);
        setStatusForm({ exit_date: todayString(), reason: '' });
        setStatusError('');
    };

    const archiving = statusTarget?.status === 'active';

    const saveStatus = async (e) => {
        e.preventDefault();
        setStatusSaving(true);
        setStatusError('');
        try {
            const { data } = await api.post(
                `/employees/${statusTarget.id}/${archiving ? 'archive' : 'restore'}`,
                archiving ? statusForm : { reason: statusForm.reason },
            );
            setAlert({ type: 'success', message: data.message });
            setStatusTarget(null);
            loadItems();
            loadStats();
        } catch (err) {
            setStatusError(err.response?.data?.message || 'Could not save.');
        } finally {
            setStatusSaving(false);
        }
    };

    const exportCsv = () => {
        const headers = ['Code', 'Name', 'Email', 'Phone', 'Department', 'Designation', 'Joining Date', 'Status'];
        const rows = items.map((i) => [
            i.employee_code,
            `${i.first_name} ${i.last_name || ''}`.trim(),
            i.email,
            i.phone || '',
            i.department?.name || '',
            i.designation?.name || '',
            i.joining_date || '',
            i.status,
        ]);
        const csv = [headers, ...rows].map((r) => r.map((c) => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\n');
        const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
        const a = document.createElement('a');
        a.href = url;
        a.download = 'employees.csv';
        a.click();
        URL.revokeObjectURL(url);
    };

    const salaryGross = (Number(salary.basic) || 0) + (Number(salary.hra) || 0) + (Number(salary.special_allowance) || 0);

    return (
        <div>
            <PageHeader
                title="Employees"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Employees' }]}
                actions={can('employees.create') && (
                    <>
                        <Button variant="light" className="border" onClick={() => setAlert({ type: 'info', message: 'Bulk employee import is coming soon.' })}>
                            <Upload className="me-2" size={15} /> Import Employees
                        </Button>
                        <Button variant="primary" onClick={openCreate}>
                            <PersonPlusFill className="me-2" size={15} /> Add Employee
                        </Button>
                    </>
                )}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            <Row className="g-3 mb-4">
                <Col xl md={6} sm={6}>
                    <StatCard icon={<PeopleFill />} colorClass="soft-purple" label="Total Employees" value={stats?.total ?? '—'} />
                </Col>
                <Col xl md={6} sm={6}>
                    <StatCard icon={<PersonCheckFill />} colorClass="soft-green" label="Active Employees" value={stats?.active ?? '—'} />
                </Col>
                <Col xl md={6} sm={6}>
                    <StatCard icon={<CalendarCheckFill />} colorClass="soft-amber" label="On Leave" value={stats?.on_leave ?? '—'} />
                </Col>
                <Col xl md={6} sm={6}>
                    <StatCard icon={<PersonDashFill />} colorClass="soft-red" label="Inactive Employees" value={stats?.inactive ?? '—'} />
                </Col>
                <Col xl md={6} sm={6}>
                    <StatCard icon={<PersonPlusFill />} colorClass="soft-blue" label="New This Month" value={stats?.new_this_month ?? '—'} />
                </Col>
            </Row>

            <Card className="filter-card mb-3">
                <Card.Body>
                    <Row className="g-2 align-items-end">
                        <Col lg={4} md={12}>
                            <Form.Label className="small text-muted mb-1">Search</Form.Label>
                            <div className="input-group">
                                <span className="input-group-text bg-white"><Search size={14} /></span>
                                <Form.Control
                                    placeholder="Search by name, ID, email or phone..."
                                    value={filters.search}
                                    onChange={(e) => setFilters({ ...filters, search: e.target.value })}
                                    onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                                />
                            </div>
                        </Col>
                        <Col lg={2} md={3} sm={6}>
                            <Form.Label className="small text-muted mb-1">Department</Form.Label>
                            <Form.Select value={filters.department_id} onChange={(e) => setFilters({ ...filters, department_id: e.target.value })}>
                                <option value="">All Departments</option>
                                {options.departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                            </Form.Select>
                        </Col>
                        <Col lg={2} md={3} sm={6}>
                            <Form.Label className="small text-muted mb-1">Designation</Form.Label>
                            <Form.Select value={filters.designation_id} onChange={(e) => setFilters({ ...filters, designation_id: e.target.value })}>
                                <option value="">All Designations</option>
                                {options.designations.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                            </Form.Select>
                        </Col>
                        <Col lg={2} md={3} sm={6}>
                            <Form.Label className="small text-muted mb-1">Shift</Form.Label>
                            <Form.Select value={filters.shift_id} onChange={(e) => setFilters({ ...filters, shift_id: e.target.value })}>
                                <option value="">All Shifts</option>
                                {options.shifts.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                            </Form.Select>
                        </Col>
                        <Col lg={2} md={3} sm={6}>
                            <Form.Label className="small text-muted mb-1">Status</Form.Label>
                            <Form.Select value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
                                <option value="">All Status</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </Form.Select>
                        </Col>
                        <Col xs={12} className="d-flex gap-2 justify-content-end mt-2">
                            <Button variant="primary" onClick={applyFilters}>
                                <Funnel className="me-2" size={14} /> Filter
                            </Button>
                            <Button variant="light" className="border" onClick={resetFilters}>Reset</Button>
                        </Col>
                    </Row>
                </Card.Body>
            </Card>

            <Card className="data-card">
                <div className="data-toolbar">
                    <h6 className="hrms-card-title">Employee List</h6>
                    <Button variant="light" className="border btn-sm" onClick={exportCsv} disabled={items.length === 0}>
                        <Download className="me-2" size={14} /> Export CSV
                    </Button>
                </div>

                {loading ? (
                    <div className="text-center py-5"><Spinner animation="border" /></div>
                ) : items.length === 0 ? (
                    <p className="text-muted text-center py-5 mb-0">No employees found.</p>
                ) : (
                    <div className="table-responsive">
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>Employee</th>
                                    <th>Employee ID</th>
                                    <th>Department</th>
                                    <th>Designation</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Joining Date</th>
                                    <th>Profile</th>
                                    <th>Salary</th>
                                    <th>Status</th>
                                    <th className="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((item) => (
                                    <tr key={item.id}>
                                        <td>
                                            <div className="d-flex align-items-center gap-2">
                                                <EmployeeAvatar
                                                    employeeId={item.id}
                                                    firstName={item.first_name}
                                                    lastName={item.last_name}
                                                    hasProfilePhoto={item.has_profile_photo}
                                                    className="table-avatar"
                                                />
                                                <div className="min-w-0">
                                                    <div className="cell-primary text-truncate">{item.first_name} {item.last_name}</div>
                                                    <div className="cell-sub text-truncate">{item.designation?.name || '—'}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="cell-sub">{item.employee_code}</td>
                                        <td><span className="table-link">{item.department?.name || '—'}</span></td>
                                        <td>{item.designation?.name || '—'}</td>
                                        <td className="cell-sub">{item.email}</td>
                                        <td className="cell-sub">{item.phone || '—'}</td>
                                        <td className="cell-sub">{fmtDate(item.joining_date)}</td>
                                        <td>
                                            {item.profile_is_complete
                                                ? <StatusPill variant="green" label="100%" />
                                                : <StatusPill variant="amber" label={`${item.profile_completion_percent ?? 0}%`} />}
                                        </td>
                                        <td>
                                            {item.has_salary_structure
                                                ? <StatusPill variant="green" label="Set" />
                                                : <StatusPill variant="gray" label="Not set" />}
                                        </td>
                                        <td><StatusPill status={item.status} /></td>
                                        <td className="text-end">
                                            <RowActions
                                                onView={() => openView(item)}
                                                onEdit={can('employees.edit') ? () => openEdit(item) : undefined}
                                                onArchive={can('employees.delete') ? () => openStatus(item) : undefined}
                                                archived={item.status !== 'active'}
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {!loading && items.length > 0 && (
                    <Paginator meta={meta} onPage={setPage} perPage={perPage} onPerPage={(n) => { setPerPage(n); setPage(1); }} />
                )}
            </Card>

            {/* View modal */}
            <Modal show={!!viewing} onHide={() => setViewing(null)} centered>
                <Modal.Header closeButton>
                    <Modal.Title>Employee Details</Modal.Title>
                </Modal.Header>
                {viewing && (
                    <Modal.Body>
                        {viewing._loading ? (
                            <div className="text-center py-4"><Spinner animation="border" size="sm" /></div>
                        ) : (
                            <>
                        <div className="d-flex align-items-center gap-3 mb-3">
                            <EmployeeAvatar
                                employeeId={viewing.id}
                                firstName={viewing.first_name}
                                lastName={viewing.last_name}
                                hasProfilePhoto={viewing.has_profile_photo}
                                className="table-avatar"
                                style={{ width: 56, height: 56, fontSize: '1.2rem' }}
                            />
                            <div>
                                <h5 className="mb-0">{viewing.first_name} {viewing.last_name}</h5>
                                <div className="text-muted">{viewing.designation?.name || '—'} · {viewing.department?.name || '—'}</div>
                                <StatusPill status={viewing.status} />
                            </div>
                        </div>
                        <Row className="g-2 small">
                            <Col xs={6}><div className="text-muted">Employee ID</div><div className="fw-medium">{viewing.employee_code}</div></Col>
                            <Col xs={6}><div className="text-muted">Shift</div><div className="fw-medium">{viewing.shift?.name || '—'}</div></Col>
                            <Col xs={6}><div className="text-muted">Email</div><div className="fw-medium text-break">{viewing.email}</div></Col>
                            <Col xs={6}><div className="text-muted">Phone</div><div className="fw-medium">{viewing.phone || '—'}</div></Col>
                            <Col xs={6}><div className="text-muted">WhatsApp</div><div className="fw-medium">{viewing.whatsapp_phone || '—'}</div></Col>
                            <Col xs={6}><div className="text-muted">Joining Date</div><div className="fw-medium">{fmtDate(viewing.joining_date)}</div></Col>
                            <Col xs={6}><div className="text-muted">Employment Type</div><div className="fw-medium text-capitalize">{viewing.employment_type || '—'}</div></Col>
                            <Col xs={6}><div className="text-muted">Date of Birth</div><div className="fw-medium">{fmtDate(viewing.date_of_birth)}</div></Col>
                            {viewing.profile && (
                                <>
                                    <Col xs={12}><hr className="my-2" /><h6 className="text-secondary mb-2">Profile Completion</h6></Col>
                                    <Col xs={6}>
                                        <div className="text-muted">Progress</div>
                                        <div className="fw-medium">
                                            {viewing.profile.is_complete
                                                ? '100% Complete'
                                                : `${viewing.profile.percent}% (${viewing.profile.missing_count} pending)`}
                                        </div>
                                    </Col>
                                    {!viewing.profile.is_complete && (
                                        <Col xs={12}>
                                            <div className="small text-muted">
                                                {viewing.profile.items.length > 0 && 'Pending: '}{viewing.profile.items.filter((i) => !i.complete).map((i) => i.label).join(', ')}
                                            </div>
                                        </Col>
                                    )}
                                </>
                            )}
                            {viewing.exit_date && (
                                <>
                                    <Col xs={6}><div className="text-muted">Exit Date</div><div className="fw-medium">{fmtDate(viewing.exit_date)}</div></Col>
                                    <Col xs={6}><div className="text-muted">Exit Reason</div><div className="fw-medium">{viewing.exit_reason || '—'}</div></Col>
                                </>
                            )}
                            {viewing.can_view_salary && (
                                <Col xs={12}><hr className="my-2" /><h6 className="text-secondary mb-2">Salary Structure</h6></Col>
                            )}
                            {!viewing.can_view_salary ? null : viewing.salary_summary ? (
                                <>
                                    <Col xs={6}><div className="text-muted">Effective From</div><div className="fw-medium">{fmtDate(viewing.salary_summary.effective_from)}</div></Col>
                                    <Col xs={6}><div className="text-muted">Monthly Gross</div><div className="fw-medium">{formatINR(viewing.salary_summary.gross)}</div></Col>
                                    <Col xs={6}><div className="text-muted">Deductions</div><div className="fw-medium">{formatINR(viewing.salary_summary.deductions)}</div></Col>
                                    <Col xs={6}><div className="text-muted">Net (before statutory)</div><div className="fw-medium">{formatINR(viewing.salary_summary.net)}</div></Col>
                                    <Col xs={12}>
                                        <div className="small text-muted mb-1">Components</div>
                                        {viewing.salary_summary.components.map((c) => (
                                            <div key={`${c.category}-${c.name}`} className="d-flex justify-content-between small py-1 border-bottom">
                                                <span>{c.name}</span>
                                                <span>{formatINR(c.amount)}</span>
                                            </div>
                                        ))}
                                    </Col>
                                </>
                            ) : (
                                <Col xs={12}>
                                    <p className="text-muted small mb-0">No salary structure set. Edit employee to add initial salary or use <Link to="/salary-structures">Salary Structures</Link>.</p>
                                </Col>
                            )}
                        </Row>
                            </>
                        )}
                    </Modal.Body>
                )}
                <Modal.Footer>
                    <Button variant="secondary" onClick={() => setViewing(null)}>Close</Button>
                    {viewing && can('employees.edit') && <Button variant="primary" onClick={() => { openEdit(viewing); setViewing(null); }}>Edit</Button>}
                </Modal.Footer>
            </Modal>

            <Modal
                show={showModal}
                onHide={() => setShowModal(false)}
                size="lg"
                scrollable
                dialogClassName="employee-form-modal"
            >
                <Form onSubmit={handleSave}>
                    <Modal.Header closeButton>
                        <Modal.Title>{editing ? 'Edit Employee' : 'Add Employee'}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <Row className="g-3">
                            <Col md={4}>
                                <Form.Label>Employee Code</Form.Label>
                                <Form.Control value={form.employee_code} onChange={(e) => setForm({ ...form, employee_code: e.target.value })} required />
                                <Form.Text className="text-muted">Same as biometric machine ID</Form.Text>
                            </Col>
                            <Col md={4}>
                                <Form.Label>First Name</Form.Label>
                                <Form.Control value={form.first_name} onChange={(e) => setForm({ ...form, first_name: e.target.value })} required />
                            </Col>
                            <Col md={4}>
                                <Form.Label>Last Name</Form.Label>
                                <Form.Control value={form.last_name} onChange={(e) => setForm({ ...form, last_name: e.target.value })} />
                            </Col>
                            <Col md={4}>
                                <Form.Label>Email</Form.Label>
                                <Form.Control type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} required />
                            </Col>
                            <Col md={4}>
                                <Form.Label>Phone</Form.Label>
                                <Form.Control value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} />
                            </Col>
                            <Col md={4}>
                                <Form.Label>WhatsApp</Form.Label>
                                <Form.Control value={form.whatsapp_phone} onChange={(e) => setForm({ ...form, whatsapp_phone: e.target.value })} />
                                <Form.Text className="text-muted">Employee can also set this in My Profile.</Form.Text>
                            </Col>
                            <Col md={4}>
                                <Form.Label>Date of Birth</Form.Label>
                                <Form.Control type="date" value={form.date_of_birth} max={todayString()}
                                    onChange={(e) => setForm({ ...form, date_of_birth: e.target.value })} />
                            </Col>
                            <Col md={4}>
                                <Form.Label>Joining Date</Form.Label>
                                <Form.Control
                                    type="date"
                                    value={form.joining_date}
                                    onChange={(e) => {
                                        const joiningDate = e.target.value;
                                        setForm({ ...form, joining_date: joiningDate });
                                        if (salary.enabled && !salary.has_existing) {
                                            setSalary((s) => ({ ...s, effective_from: joiningDate || s.effective_from }));
                                        }
                                    }}
                                />
                            </Col>
                            <Col md={4}>
                                <Form.Label>Employment Type</Form.Label>
                                <Form.Select value={form.employment_type} onChange={(e) => setForm({ ...form, employment_type: e.target.value })}>
                                    <option value="">Not set</option>
                                    {['Permanent', 'Contract', 'Intern', 'Temporary'].map((t) => <option key={t} value={t.toLowerCase()}>{t}</option>)}
                                </Form.Select>
                            </Col>
                            <Col md={4}>
                                <Form.Label>Department</Form.Label>
                                <Form.Select value={form.department_id} onChange={(e) => setForm({ ...form, department_id: e.target.value })}>
                                    <option value="">Select...</option>
                                    {options.departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                                </Form.Select>
                            </Col>
                            <Col md={4}>
                                <Form.Label>Designation</Form.Label>
                                <Form.Select value={form.designation_id} onChange={(e) => setForm({ ...form, designation_id: e.target.value })}>
                                    <option value="">Select...</option>
                                    {options.designations.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                                </Form.Select>
                            </Col>
                            <Col md={4}>
                                <Form.Label>Reporting Manager</Form.Label>
                                <Form.Select value={form.manager_id} onChange={(e) => setForm({ ...form, manager_id: e.target.value })}>
                                    <option value="">None</option>
                                    {(options.managers || [])
                                        .filter((m) => !editing || m.id !== editing.id)
                                        .map((m) => (
                                            <option key={m.id} value={m.id}>
                                                {m.first_name} {m.last_name || ''} ({m.employee_code})
                                            </option>
                                        ))}
                                </Form.Select>
                            </Col>
                            <Col md={4}>
                                <Form.Label>Shift</Form.Label>
                                <Form.Select value={form.shift_id} onChange={(e) => setForm({ ...form, shift_id: e.target.value })}>
                                    <option value="">Select...</option>
                                    {options.shifts.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </Form.Select>
                            </Col>
                            <Col md={12}>
                                <hr className="my-2" />
                                <h6 className="text-secondary mb-0">Bank Details <span className="fw-normal small text-muted">(for salary bank advice)</span></h6>
                            </Col>
                            <Col md={4}>
                                <Form.Label>Bank Name</Form.Label>
                                <Form.Control value={form.bank_name} onChange={(e) => setForm({ ...form, bank_name: e.target.value })} />
                            </Col>
                            <Col md={4}>
                                <Form.Label>Account Number</Form.Label>
                                <Form.Control value={form.bank_account_no} onChange={(e) => setForm({ ...form, bank_account_no: e.target.value })} />
                            </Col>
                            <Col md={4}>
                                <Form.Label>IFSC</Form.Label>
                                <Form.Control value={form.bank_ifsc} onChange={(e) => setForm({ ...form, bank_ifsc: e.target.value.toUpperCase() })} />
                            </Col>
                            {canSetSalary && (
                                <Col md={12}>
                                    <hr className="my-2" />
                                    <div className="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                        <h6 className="text-secondary mb-0">
                                            Initial Salary Structure
                                            <span className="fw-normal small text-muted ms-2">(for payroll &amp; payslips)</span>
                                        </h6>
                                        <Form.Check
                                            type="switch"
                                            id="setup-salary"
                                            label={editing && salary.has_existing ? 'Update salary structure' : 'Set salary now'}
                                            checked={salary.enabled}
                                            onChange={(e) => setSalary((s) => ({ ...s, enabled: e.target.checked }))}
                                        />
                                    </div>
                                    {editing && salary.has_existing && !salary.enabled && (
                                        <p className="small text-muted mt-2 mb-0">
                                            Current gross: <strong>{formatINR(salary.existing_gross)}</strong> / month.
                                            Enable update to add a revision from its effective date, or use{' '}
                                            <Link to="/salary-structures">Salary Structures</Link> for detailed edits.
                                        </p>
                                    )}
                                </Col>
                            )}
                            {salary.enabled && (
                                <>
                                    {salaryLoading ? (
                                        <Col xs={12} className="text-center py-3"><Spinner animation="border" size="sm" /></Col>
                                    ) : (
                                        <>
                                            <Col md={4}>
                                                <Form.Label>Effective From</Form.Label>
                                                <Form.Control
                                                    type="date"
                                                    value={salary.effective_from}
                                                    onChange={(e) => setSalary((s) => ({ ...s, effective_from: e.target.value }))}
                                                    required
                                                />
                                            </Col>
                                            <Col md={4}>
                                                <Form.Label>Basic Salary</Form.Label>
                                                <InputGroup>
                                                    <InputGroup.Text>₹</InputGroup.Text>
                                                    <Form.Control
                                                        type="number"
                                                        min="0"
                                                        step="0.01"
                                                        value={salary.basic}
                                                        onChange={(e) => setSalary((s) => ({ ...s, basic: e.target.value }))}
                                                        required={salary.enabled}
                                                    />
                                                </InputGroup>
                                            </Col>
                                            <Col md={4}>
                                                <Form.Label>HRA</Form.Label>
                                                <InputGroup>
                                                    <InputGroup.Text>₹</InputGroup.Text>
                                                    <Form.Control
                                                        type="number"
                                                        min="0"
                                                        step="0.01"
                                                        value={salary.hra}
                                                        onChange={(e) => setSalary((s) => ({ ...s, hra: e.target.value }))}
                                                    />
                                                </InputGroup>
                                            </Col>
                                            <Col md={4}>
                                                <Form.Label>Special Allowance</Form.Label>
                                                <InputGroup>
                                                    <InputGroup.Text>₹</InputGroup.Text>
                                                    <Form.Control
                                                        type="number"
                                                        min="0"
                                                        step="0.01"
                                                        value={salary.special_allowance}
                                                        onChange={(e) => setSalary((s) => ({ ...s, special_allowance: e.target.value }))}
                                                    />
                                                </InputGroup>
                                            </Col>
                                            <Col md={4}>
                                                <Form.Label>Monthly TDS</Form.Label>
                                                <InputGroup>
                                                    <InputGroup.Text>₹</InputGroup.Text>
                                                    <Form.Control
                                                        type="number"
                                                        min="0"
                                                        step="0.01"
                                                        value={salary.tds_amount}
                                                        onChange={(e) => setSalary((s) => ({ ...s, tds_amount: e.target.value }))}
                                                    />
                                                </InputGroup>
                                            </Col>
                                            <Col md={4} className="d-flex align-items-end">
                                                <div className="small">
                                                    <span className="text-muted">Monthly gross:</span>{' '}
                                                    <strong>{formatINR(salaryGross)}</strong>
                                                </div>
                                            </Col>
                                            <Col xs={4}>
                                                <Form.Check type="switch" label="PF" checked={salary.pf_applicable}
                                                    onChange={(e) => setSalary((s) => ({ ...s, pf_applicable: e.target.checked }))} />
                                            </Col>
                                            <Col xs={4}>
                                                <Form.Check type="switch" label="ESI" checked={salary.esi_applicable}
                                                    onChange={(e) => setSalary((s) => ({ ...s, esi_applicable: e.target.checked }))} />
                                            </Col>
                                            <Col xs={4}>
                                                <Form.Check type="switch" label="Professional Tax" checked={salary.pt_applicable}
                                                    onChange={(e) => setSalary((s) => ({ ...s, pt_applicable: e.target.checked }))} />
                                            </Col>
                                            <Col xs={12}>
                                                <Form.Text className="text-muted">
                                                    PF, ESI &amp; PT are auto-calculated at payroll. For extra components (deductions, bonuses), use{' '}
                                                    <Link to="/salary-structures">Salary Structures</Link> after saving.
                                                </Form.Text>
                                            </Col>
                                        </>
                                    )}
                                </>
                            )}
                            {editing?.user?.invited_at && (
                                <Col md={12}>
                                    <hr className="my-2" />
                                    <div className="mb-2">Invited, but has not chosen a password yet.</div>
                                    <Button size="sm" variant="outline-primary" className="me-2" disabled={inviting} onClick={() => changeInvitation('post')}>
                                        {inviting ? 'Please wait...' : 'Send a new invitation'}
                                    </Button>
                                    <Button size="sm" variant="outline-danger" disabled={inviting} onClick={() => changeInvitation('delete')}>
                                        Revoke invitation
                                    </Button>
                                </Col>
                            )}
                            {(!editing || !editing.user_id) && (
                                <Col md={12}>
                                    <hr className="my-2" />
                                    <Form.Check
                                        type="switch"
                                        label="Create login account for this employee"
                                        checked={form.create_account}
                                        onChange={(e) => setForm({ ...form, create_account: e.target.checked })}
                                    />
                                    {form.create_account && (
                                        <Form.Check
                                            type="switch"
                                            id="send-invitation"
                                            className="mt-2"
                                            label="Email an invitation so they choose their own password"
                                            checked={form.send_invitation}
                                            onChange={(e) => setForm({ ...form, send_invitation: e.target.checked, password: '' })}
                                        />
                                    )}
                                    {form.create_account && !form.send_invitation && (
                                        <div className="mt-2">
                                            <Form.Label>Password</Form.Label>
                                            <Form.Control type="password" value={form.password} required minLength={10}
                                                autoComplete="new-password"
                                                placeholder="At least 10 characters, with letters and numbers"
                                                onChange={(e) => setForm({ ...form, password: e.target.value })} />
                                            <Form.Text className="text-muted">Employee logs in with the email above. Ask them to change this password after signing in.</Form.Text>
                                        </div>
                                    )}
                                </Col>
                            )}
                        </Row>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowModal(false)} disabled={saving}>Cancel</Button>
                        <Button type="submit" variant="primary" disabled={saving}>{saving ? 'Saving...' : 'Save'}</Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <Modal show={!!statusTarget} onHide={() => setStatusTarget(null)} centered>
                <Form onSubmit={saveStatus}>
                    <Modal.Header closeButton>
                        <Modal.Title>{archiving ? 'Archive Employee' : 'Restore Employee'}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <p>
                            {archiving
                                ? `${statusTarget?.first_name} ${statusTarget?.last_name || ''} will be signed out and can no longer log in. Attendance, leave, payslips and documents are kept.`
                                : `${statusTarget?.first_name} ${statusTarget?.last_name || ''} will be active again and can log in.`}
                        </p>
                        {statusError && <Alert variant="danger">{statusError}</Alert>}
                        {archiving && (
                            <Form.Group className="mb-3" controlId="exit-date">
                                <Form.Label>Last working day</Form.Label>
                                <Form.Control type="date" required max={todayString()} value={statusForm.exit_date}
                                    onChange={(e) => setStatusForm({ ...statusForm, exit_date: e.target.value })} />
                            </Form.Group>
                        )}
                        <Form.Group controlId="status-reason">
                            <Form.Label>Reason</Form.Label>
                            <Form.Control as="textarea" rows={2} required maxLength={500} value={statusForm.reason}
                                onChange={(e) => setStatusForm({ ...statusForm, reason: e.target.value })} />
                        </Form.Group>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setStatusTarget(null)} disabled={statusSaving}>Cancel</Button>
                        <Button type="submit" variant={archiving ? 'danger' : 'primary'} disabled={statusSaving}>
                            {statusSaving ? 'Saving...' : archiving ? 'Archive' : 'Restore'}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>
        </div>
    );
}
