import { useCallback, useEffect, useRef, useState } from 'react';
import {
    Alert,
    Button,
    Card,
    Col,
    Form,
    Modal,
    Row,
    Spinner,
} from 'react-bootstrap';
import {
    FileEarmarkTextFill,
    PlusLg,
    Search,
    Funnel,
    FileEarmarkArrowDown,
    Paperclip,
    PeopleFill,
    ExclamationTriangleFill,
    CalendarEventFill,
} from 'react-bootstrap-icons';
import api from '../api/client';
import ConfirmModal from '../components/ConfirmModal';
import PageHeader from '../components/ui/PageHeader';
import StatCard from '../components/ui/StatCard';
import StatusPill from '../components/ui/StatusPill';
import RowActions from '../components/ui/RowActions';
import Paginator from '../components/ui/Paginator';

const emptyForm = {
    employee_id: '',
    title: '',
    category: 'offer_letter',
    description: '',
    expiry_date: '',
    visible_to_employee: true,
};

const emptyFilters = { search: '', employee_id: '', category: '', expiring_soon: false, expired: false };

const CATEGORY_VARIANT = {
    offer_letter: 'blue',
    appointment_letter: 'blue',
    id_proof: 'amber',
    address_proof: 'amber',
    resume: 'gray',
    certificate: 'green',
    experience_letter: 'blue',
    relieving_letter: 'blue',
    contract: 'purple',
    other: 'gray',
};

function fmtDate(d) {
    if (!d) return '—';
    return new Date(d).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

function categoryLabel(categories, value) {
    return categories.find((c) => c.value === value)?.label || value;
}

export default function Documents() {
    const [stats, setStats] = useState(null);
    const [options, setOptions] = useState({ categories: [] });
    const [employees, setEmployees] = useState([]);
    const [items, setItems] = useState([]);
    const [meta, setMeta] = useState(null);
    const [loading, setLoading] = useState(true);
    const [filters, setFilters] = useState(emptyFilters);
    const [applied, setApplied] = useState(emptyFilters);
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(10);
    const [alert, setAlert] = useState({ type: '', message: '' });

    const [showForm, setShowForm] = useState(false);
    const [editing, setEditing] = useState(null);
    const [form, setForm] = useState(emptyForm);
    const [file, setFile] = useState(null);
    const [saving, setSaving] = useState(false);
    const fileRef = useRef(null);

    const [viewing, setViewing] = useState(null);
    const [viewLoading, setViewLoading] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);

    useEffect(() => {
        api.get('/documents/options').then(({ data }) => setOptions(data)).catch(() => {});
        api.get('/employees', { params: { per_page: 500, status: 'active' } })
            .then(({ data }) => setEmployees(data.data || []))
            .catch(() => {});
    }, []);

    const loadStats = useCallback(async () => {
        try {
            const { data } = await api.get('/documents/stats');
            setStats(data);
        } catch { /* ignore */ }
    }, []);

    const loadItems = useCallback(async () => {
        setLoading(true);
        try {
            const params = {
                ...Object.fromEntries(
                    Object.entries(applied).filter(([k, v]) => v !== '' && v !== false),
                ),
                page,
                per_page: perPage,
            };
            if (applied.expiring_soon) params.expiring_soon = 1;
            if (applied.expired) params.expired = 1;
            const { data } = await api.get('/documents', { params });
            setItems(data.data);
            setMeta({
                current_page: data.current_page,
                last_page: data.last_page,
                from: data.from,
                to: data.to,
                total: data.total,
            });
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load documents.' });
        } finally {
            setLoading(false);
        }
    }, [applied, page, perPage]);

    useEffect(() => { loadStats(); }, [loadStats]);
    useEffect(() => { loadItems(); }, [loadItems]);

    const applyFilters = () => { setPage(1); setApplied({ ...filters }); };
    const resetFilters = () => { setFilters(emptyFilters); setApplied(emptyFilters); setPage(1); };

    const openCreate = () => {
        setEditing(null);
        setForm(emptyForm);
        setFile(null);
        setShowForm(true);
    };

    const openEdit = async (item) => {
        setViewLoading(true);
        try {
            const { data } = await api.get(`/documents/${item.id}`);
            const detail = data.data;
            setEditing(detail);
            setForm({
                employee_id: String(detail.employee_id),
                title: detail.title,
                category: detail.category,
                description: detail.description || '',
                expiry_date: detail.expiry_date || '',
                visible_to_employee: detail.visible_to_employee,
            });
            setFile(null);
            setShowForm(true);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load document.' });
        } finally {
            setViewLoading(false);
        }
    };

    const openView = async (item) => {
        setViewLoading(true);
        setViewing(item);
        try {
            const { data } = await api.get(`/documents/${item.id}`);
            setViewing(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load document.' });
            setViewing(null);
        } finally {
            setViewLoading(false);
        }
    };

    const buildFormData = () => {
        const fd = new FormData();
        fd.append('employee_id', form.employee_id);
        fd.append('title', form.title);
        fd.append('category', form.category);
        if (form.description) fd.append('description', form.description);
        if (form.expiry_date) fd.append('expiry_date', form.expiry_date);
        fd.append('visible_to_employee', form.visible_to_employee ? '1' : '0');
        if (file) fd.append('file', file);
        return fd;
    };

    const handleSave = async (e) => {
        e.preventDefault();
        if (!editing && !file) {
            setAlert({ type: 'danger', message: 'Please select a file to upload.' });
            return;
        }
        setSaving(true);
        setAlert({ type: '', message: '' });
        try {
            const fd = buildFormData();
            if (editing) {
                fd.append('_method', 'PUT');
                await api.post(`/documents/${editing.id}`, fd, {
                    headers: { 'Content-Type': 'multipart/form-data' },
                });
                setAlert({ type: 'success', message: 'Document updated successfully.' });
            } else {
                await api.post('/documents', fd, {
                    headers: { 'Content-Type': 'multipart/form-data' },
                });
                setAlert({ type: 'success', message: 'Document uploaded successfully.' });
            }
            setShowForm(false);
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

    const handleDelete = async () => {
        if (!deleteTarget) return;
        setDeleting(true);
        try {
            await api.delete(`/documents/${deleteTarget.id}`);
            setAlert({ type: 'success', message: 'Document deleted successfully.' });
            setDeleteTarget(null);
            loadItems();
            loadStats();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Delete failed.' });
            setDeleteTarget(null);
        } finally {
            setDeleting(false);
        }
    };

    const downloadDocument = async (doc) => {
        try {
            const { data } = await api.get(`/documents/${doc.id}/download`, { responseType: 'blob' });
            const url = URL.createObjectURL(data);
            const link = document.createElement('a');
            link.href = url;
            link.download = doc.original_name;
            link.click();
            URL.revokeObjectURL(url);
        } catch {
            setAlert({ type: 'danger', message: 'Download failed.' });
        }
    };

    return (
        <div>
            <PageHeader
                title="Documents"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Documents' }]}
                actions={(
                    <Button variant="primary" onClick={openCreate}>
                        <PlusLg className="me-2" size={15} /> Upload Document
                    </Button>
                )}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            {stats && (
                <Row className="g-3 mb-4">
                    <Col sm={6} lg={3}>
                        <StatCard
                            icon={<FileEarmarkTextFill />}
                            label="Total Documents"
                            value={stats.total}
                            colorClass="soft-blue"
                        />
                    </Col>
                    <Col sm={6} lg={3}>
                        <StatCard
                            icon={<PeopleFill />}
                            label="Employees with Docs"
                            value={stats.employees_with_docs}
                            colorClass="soft-purple"
                        />
                    </Col>
                    <Col sm={6} lg={3}>
                        <div
                            role="button"
                            tabIndex={0}
                            className="h-100"
                            style={{ cursor: 'pointer' }}
                            onClick={() => {
                                const f = { ...emptyFilters, expiring_soon: true };
                                setFilters(f);
                                setApplied(f);
                                setPage(1);
                            }}
                            onKeyDown={(e) => e.key === 'Enter' && setApplied({ ...emptyFilters, expiring_soon: true })}
                        >
                            <StatCard
                                icon={<CalendarEventFill />}
                                label="Expiring Soon"
                                value={stats.expiring_soon}
                                colorClass="soft-amber"
                            />
                        </div>
                    </Col>
                    <Col sm={6} lg={3}>
                        <div
                            role="button"
                            tabIndex={0}
                            className="h-100"
                            style={{ cursor: 'pointer' }}
                            onClick={() => {
                                const f = { ...emptyFilters, expired: true };
                                setFilters(f);
                                setApplied(f);
                                setPage(1);
                            }}
                            onKeyDown={(e) => e.key === 'Enter' && setApplied({ ...emptyFilters, expired: true })}
                        >
                            <StatCard
                                icon={<ExclamationTriangleFill />}
                                label="Expired"
                                value={stats.expired}
                                colorClass="soft-red"
                            />
                        </div>
                    </Col>
                </Row>
            )}

            <Card className="data-card mb-4">
                <Card.Body>
                    <Row className="g-2 align-items-end">
                        <Col md={3}>
                            <Form.Label className="small text-muted mb-1">Search</Form.Label>
                            <div className="input-group">
                                <span className="input-group-text"><Search size={14} /></span>
                                <Form.Control
                                    placeholder="Title, file, employee..."
                                    value={filters.search}
                                    onChange={(e) => setFilters({ ...filters, search: e.target.value })}
                                    onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                                />
                            </div>
                        </Col>
                        <Col md={2}>
                            <Form.Label className="small text-muted mb-1">Employee</Form.Label>
                            <Form.Select
                                value={filters.employee_id}
                                onChange={(e) => setFilters({ ...filters, employee_id: e.target.value })}
                            >
                                <option value="">All employees</option>
                                {employees.map((emp) => (
                                    <option key={emp.id} value={emp.id}>
                                        {emp.employee_code} — {[emp.first_name, emp.last_name].filter(Boolean).join(' ')}
                                    </option>
                                ))}
                            </Form.Select>
                        </Col>
                        <Col md={2}>
                            <Form.Label className="small text-muted mb-1">Category</Form.Label>
                            <Form.Select
                                value={filters.category}
                                onChange={(e) => setFilters({ ...filters, category: e.target.value })}
                            >
                                <option value="">All categories</option>
                                {options.categories.map((c) => (
                                    <option key={c.value} value={c.value}>{c.label}</option>
                                ))}
                            </Form.Select>
                        </Col>
                        <Col md={3} className="d-flex gap-3 align-items-center pb-1">
                            <Form.Check
                                type="checkbox"
                                id="filter-expiring"
                                label="Expiring soon"
                                checked={filters.expiring_soon}
                                onChange={(e) => setFilters({ ...filters, expiring_soon: e.target.checked, expired: false })}
                            />
                            <Form.Check
                                type="checkbox"
                                id="filter-expired"
                                label="Expired"
                                checked={filters.expired}
                                onChange={(e) => setFilters({ ...filters, expired: e.target.checked, expiring_soon: false })}
                            />
                        </Col>
                        <Col md={2} className="d-flex gap-2">
                            <Button variant="primary" onClick={applyFilters}><Funnel size={14} className="me-1" /> Filter</Button>
                            <Button variant="outline-secondary" onClick={resetFilters}>Reset</Button>
                        </Col>
                    </Row>
                </Card.Body>
            </Card>

            <Card className="data-card">
                <div className="table-responsive">
                    <table className="table data-table mb-0">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Title</th>
                                <th>Category</th>
                                <th>File</th>
                                <th>Expiry</th>
                                <th>Visible</th>
                                <th>Uploaded</th>
                                <th className="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {loading ? (
                                <tr><td colSpan={8} className="text-center py-5"><Spinner animation="border" size="sm" /></td></tr>
                            ) : items.length === 0 ? (
                                <tr><td colSpan={8} className="text-center py-5 text-muted">No documents found.</td></tr>
                            ) : items.map((item) => (
                                <tr key={item.id}>
                                    <td>
                                        <div className="fw-medium">{item.employee_name}</div>
                                        <div className="small text-muted">{item.employee_code}</div>
                                    </td>
                                    <td>{item.title}</td>
                                    <td>
                                        <StatusPill
                                            variant={CATEGORY_VARIANT[item.category] || 'gray'}
                                            label={categoryLabel(options.categories, item.category)}
                                        />
                                    </td>
                                    <td>
                                        <div className="small">{item.original_name}</div>
                                        <div className="small text-muted">{item.human_size}</div>
                                    </td>
                                    <td>
                                        {item.expiry_date ? (
                                            <>
                                                {fmtDate(item.expiry_date)}
                                                {item.is_expired && <span className="ms-1"><StatusPill variant="red" label="Expired" /></span>}
                                                {!item.is_expired && item.is_expiring_soon && (
                                                    <span className="ms-1"><StatusPill variant="amber" label="Soon" /></span>
                                                )}
                                            </>
                                        ) : '—'}
                                    </td>
                                    <td>
                                        <StatusPill
                                            variant={item.visible_to_employee ? 'green' : 'gray'}
                                            label={item.visible_to_employee ? 'Yes' : 'No'}
                                        />
                                    </td>
                                    <td className="small text-muted">{fmtDate(item.created_at)}</td>
                                    <td className="text-end">
                                        <div className="d-inline-flex align-items-center gap-1">
                                            <Button
                                                variant="link"
                                                size="sm"
                                                className="p-0 text-muted icon-action"
                                                title="Download"
                                                onClick={() => downloadDocument(item)}
                                            >
                                                <FileEarmarkArrowDown size={16} />
                                            </Button>
                                            <RowActions
                                                onView={() => openView(item)}
                                                onEdit={() => openEdit(item)}
                                                onDelete={() => setDeleteTarget(item)}
                                            />
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {meta && (
                    <Paginator
                        meta={meta}
                        perPage={perPage}
                        onPageChange={setPage}
                        onPerPageChange={(v) => { setPerPage(v); setPage(1); }}
                    />
                )}
            </Card>

            <Modal show={showForm} onHide={() => setShowForm(false)} size="lg" scrollable>
                <Form onSubmit={handleSave}>
                    <Modal.Header closeButton>
                        <Modal.Title>{editing ? 'Edit Document' : 'Upload Document'}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <Row className="g-3">
                            <Col md={6}>
                                <Form.Group>
                                    <Form.Label>Employee <span className="text-danger">*</span></Form.Label>
                                    <Form.Select
                                        value={form.employee_id}
                                        onChange={(e) => setForm({ ...form, employee_id: e.target.value })}
                                        required
                                        disabled={!!editing}
                                    >
                                        <option value="">Select employee</option>
                                        {employees.map((emp) => (
                                            <option key={emp.id} value={emp.id}>
                                                {emp.employee_code} — {[emp.first_name, emp.last_name].filter(Boolean).join(' ')}
                                            </option>
                                        ))}
                                    </Form.Select>
                                </Form.Group>
                            </Col>
                            <Col md={6}>
                                <Form.Group>
                                    <Form.Label>Category <span className="text-danger">*</span></Form.Label>
                                    <Form.Select
                                        value={form.category}
                                        onChange={(e) => setForm({ ...form, category: e.target.value })}
                                        required
                                    >
                                        {options.categories.map((c) => (
                                            <option key={c.value} value={c.value}>{c.label}</option>
                                        ))}
                                    </Form.Select>
                                </Form.Group>
                            </Col>
                            <Col md={12}>
                                <Form.Group>
                                    <Form.Label>Title <span className="text-danger">*</span></Form.Label>
                                    <Form.Control
                                        value={form.title}
                                        onChange={(e) => setForm({ ...form, title: e.target.value })}
                                        placeholder="e.g. Aadhaar Card, Offer Letter July 2026"
                                        required
                                    />
                                </Form.Group>
                            </Col>
                            <Col md={12}>
                                <Form.Group>
                                    <Form.Label>Description</Form.Label>
                                    <Form.Control
                                        as="textarea"
                                        rows={2}
                                        value={form.description}
                                        onChange={(e) => setForm({ ...form, description: e.target.value })}
                                        placeholder="Optional notes"
                                    />
                                </Form.Group>
                            </Col>
                            <Col md={6}>
                                <Form.Group>
                                    <Form.Label>Expiry Date</Form.Label>
                                    <Form.Control
                                        type="date"
                                        value={form.expiry_date}
                                        onChange={(e) => setForm({ ...form, expiry_date: e.target.value })}
                                    />
                                    <Form.Text className="text-muted">Useful for ID proofs, contracts, etc.</Form.Text>
                                </Form.Group>
                            </Col>
                            <Col md={6} className="d-flex align-items-center">
                                <Form.Check
                                    type="switch"
                                    id="visible-to-employee"
                                    label="Visible to employee"
                                    checked={form.visible_to_employee}
                                    onChange={(e) => setForm({ ...form, visible_to_employee: e.target.checked })}
                                />
                            </Col>
                            <Col md={12}>
                                <Form.Group>
                                    <Form.Label>
                                        File {!editing && <span className="text-danger">*</span>}
                                    </Form.Label>
                                    <div className="d-flex gap-2 align-items-center">
                                        <Button
                                            variant="outline-secondary"
                                            size="sm"
                                            onClick={() => fileRef.current?.click()}
                                            type="button"
                                        >
                                            <Paperclip className="me-1" size={14} />
                                            {file ? 'Change file' : (editing ? 'Replace file' : 'Choose file')}
                                        </Button>
                                        <span className="small text-muted">
                                            {file?.name || (editing ? editing.original_name : 'PDF, DOC, images — max 10 MB')}
                                        </span>
                                    </div>
                                    <Form.Control
                                        ref={fileRef}
                                        type="file"
                                        className="d-none"
                                        accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.gif,.txt,.csv"
                                        onChange={(e) => setFile(e.target.files?.[0] || null)}
                                    />
                                </Form.Group>
                            </Col>
                        </Row>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="outline-secondary" onClick={() => setShowForm(false)}>Cancel</Button>
                        <Button variant="primary" type="submit" disabled={saving}>
                            {saving ? <Spinner animation="border" size="sm" /> : (editing ? 'Save Changes' : 'Upload')}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <Modal show={!!viewing} onHide={() => setViewing(null)} size="lg">
                <Modal.Header closeButton>
                    <Modal.Title>Document Details</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {viewLoading ? (
                        <div className="text-center py-4"><Spinner animation="border" /></div>
                    ) : viewing && (
                        <Row className="g-3">
                            <Col md={6}>
                                <div className="small text-muted">Employee</div>
                                <div className="fw-medium">{viewing.employee_name}</div>
                                <div className="small text-muted">{viewing.employee_code}</div>
                            </Col>
                            <Col md={6}>
                                <div className="small text-muted">Category</div>
                                <StatusPill
                                    variant={CATEGORY_VARIANT[viewing.category] || 'gray'}
                                    label={categoryLabel(options.categories, viewing.category)}
                                />
                            </Col>
                            <Col md={12}>
                                <div className="small text-muted">Title</div>
                                <div className="fw-medium">{viewing.title}</div>
                            </Col>
                            {viewing.description && (
                                <Col md={12}>
                                    <div className="small text-muted">Description</div>
                                    <div>{viewing.description}</div>
                                </Col>
                            )}
                            <Col md={6}>
                                <div className="small text-muted">File</div>
                                <div>{viewing.original_name}</div>
                                <div className="small text-muted">{viewing.human_size}</div>
                            </Col>
                            <Col md={6}>
                                <div className="small text-muted">Expiry</div>
                                <div>{viewing.expiry_date ? fmtDate(viewing.expiry_date) : '—'}</div>
                            </Col>
                            <Col md={6}>
                                <div className="small text-muted">Visible to employee</div>
                                <div>{viewing.visible_to_employee ? 'Yes' : 'No'}</div>
                            </Col>
                            <Col md={6}>
                                <div className="small text-muted">Uploaded</div>
                                <div>{viewing.uploaded_by_name || '—'}</div>
                                <div className="small text-muted">{fmtDate(viewing.created_at)}</div>
                            </Col>
                        </Row>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    {viewing && (
                        <Button variant="primary" onClick={() => downloadDocument(viewing)}>
                            <FileEarmarkArrowDown className="me-2" size={15} /> Download
                        </Button>
                    )}
                    <Button variant="outline-secondary" onClick={() => setViewing(null)}>Close</Button>
                </Modal.Footer>
            </Modal>

            <ConfirmModal
                show={!!deleteTarget}
                title="Delete Document"
                message={deleteTarget ? `Delete "${deleteTarget.title}" for ${deleteTarget.employee_name}? This cannot be undone.` : ''}
                confirmLabel="Delete"
                confirmVariant="danger"
                loading={deleting}
                onConfirm={handleDelete}
                onCancel={() => setDeleteTarget(null)}
            />
        </div>
    );
}
