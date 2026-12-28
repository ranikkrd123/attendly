import { useCallback, useEffect, useState } from 'react';
import {
    Alert,
    Button,
    Card,
    Col,
    Dropdown,
    Form,
    Modal,
    Row,
    Spinner,
} from 'react-bootstrap';
import {
    LaptopFill,
    PlusLg,
    Search,
    Funnel,
    BoxSeamFill,
    PersonCheckFill,
    Tools,
    ArchiveFill,
} from 'react-bootstrap-icons';
import api from '../api/client';
import ConfirmModal from '../components/ConfirmModal';
import PageHeader from '../components/ui/PageHeader';
import StatCard from '../components/ui/StatCard';
import StatusPill from '../components/ui/StatusPill';
import Paginator from '../components/ui/Paginator';
import { formatINR } from '../utils/format';

const emptyFilters = { search: '', status: '', category: '' };

const STATUS_VARIANT = { available: 'green', assigned: 'blue', maintenance: 'amber', retired: 'gray' };

const CATEGORY_LABELS = {
    laptop: 'Laptop', desktop: 'Desktop', monitor: 'Monitor', mobile: 'Mobile',
    tablet: 'Tablet', accessory: 'Accessory', furniture: 'Furniture', vehicle: 'Vehicle', other: 'Other',
};

const emptyForm = {
    asset_tag: '', name: '', category: 'laptop', brand: '', model: '', serial_number: '',
    purchase_date: '', purchase_cost: '', warranty_expires: '', status: 'available', notes: '',
};

function fmtDate(d) {
    if (!d) return '—';
    return new Date(d).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

function fmtDateTime(d) {
    if (!d) return '—';
    return new Date(d).toLocaleString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

export default function Assets() {
    const [stats, setStats] = useState(null);
    const [options, setOptions] = useState({ categories: [], statuses: [] });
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
    const [saving, setSaving] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const [viewing, setViewing] = useState(null);
    const [viewLoading, setViewLoading] = useState(false);

    const [assignTarget, setAssignTarget] = useState(null);
    const [assignForm, setAssignForm] = useState({ employee_id: '', assign_notes: '' });
    const [employees, setEmployees] = useState([]);
    const [assigning, setAssigning] = useState(false);

    const [returnTarget, setReturnTarget] = useState(null);
    const [returnNotes, setReturnNotes] = useState('');
    const [returning, setReturning] = useState(false);

    useEffect(() => {
        api.get('/assets/options').then(({ data }) => setOptions(data)).catch(() => {});
    }, []);

    const loadStats = useCallback(async () => {
        try {
            const { data } = await api.get('/assets/stats');
            setStats(data);
        } catch { /* ignore */ }
    }, []);

    const loadItems = useCallback(async () => {
        setLoading(true);
        try {
            const params = {
                ...Object.fromEntries(Object.entries(applied).filter(([, v]) => v !== '')),
                page, per_page: perPage,
            };
            const { data } = await api.get('/assets', { params });
            setItems(data.data);
            setMeta({
                current_page: data.current_page,
                last_page: data.last_page,
                from: data.from, to: data.to, total: data.total,
            });
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load assets.' });
        } finally {
            setLoading(false);
        }
    }, [applied, page, perPage]);

    useEffect(() => { loadStats(); }, [loadStats]);
    useEffect(() => { loadItems(); }, [loadItems]);

    const applyFilters = () => { setPage(1); setApplied({ ...filters }); };
    const resetFilters = () => { setFilters(emptyFilters); setApplied(emptyFilters); setPage(1); };

    const openCreate = () => { setEditing(null); setForm(emptyForm); setShowForm(true); };

    const openEdit = (item) => {
        setEditing(item);
        setForm({
            asset_tag: item.asset_tag,
            name: item.name,
            category: item.category,
            brand: item.brand || '',
            model: item.model || '',
            serial_number: item.serial_number || '',
            purchase_date: item.purchase_date || '',
            purchase_cost: item.purchase_cost ?? '',
            warranty_expires: item.warranty_expires || '',
            status: item.status,
            notes: item.notes || '',
        });
        setShowForm(true);
    };

    const openView = async (item) => {
        setViewLoading(true);
        setViewing(item);
        try {
            const { data } = await api.get(`/assets/${item.id}`);
            setViewing(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load asset.' });
            setViewing(null);
        } finally {
            setViewLoading(false);
        }
    };

    const openAssign = async (item) => {
        setAssignTarget(item);
        setAssignForm({ employee_id: '', assign_notes: '' });
        try {
            const { data } = await api.get('/employees', { params: { status: 'active', per_page: 200 } });
            setEmployees(data.data);
        } catch {
            setEmployees([]);
        }
    };

    const handleSave = async (e) => {
        e.preventDefault();
        setSaving(true);
        setAlert({ type: '', message: '' });
        const payload = {
            ...form,
            purchase_cost: form.purchase_cost === '' ? null : Number(form.purchase_cost),
        };
        try {
            if (editing) {
                await api.put(`/assets/${editing.id}`, payload);
                setAlert({ type: 'success', message: 'Asset updated successfully.' });
            } else {
                await api.post('/assets', payload);
                setAlert({ type: 'success', message: 'Asset created successfully.' });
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
            await api.delete(`/assets/${deleteTarget.id}`);
            setAlert({ type: 'success', message: 'Asset deleted successfully.' });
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

    const handleAssign = async (e) => {
        e.preventDefault();
        if (!assignTarget) return;
        setAssigning(true);
        try {
            await api.post(`/assets/${assignTarget.id}/assign`, assignForm);
            setAlert({ type: 'success', message: 'Asset assigned successfully.' });
            setAssignTarget(null);
            loadItems();
            loadStats();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Assign failed.' });
        } finally {
            setAssigning(false);
        }
    };

    const handleReturn = async () => {
        if (!returnTarget) return;
        setReturning(true);
        try {
            await api.post(`/assets/${returnTarget.id}/return`, { return_notes: returnNotes });
            setAlert({ type: 'success', message: 'Asset returned successfully.' });
            setReturnTarget(null);
            setReturnNotes('');
            loadItems();
            loadStats();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Return failed.' });
        } finally {
            setReturning(false);
        }
    };

    return (
        <div>
            <PageHeader
                title="Asset Inventory"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Assets' }]}
                actions={(
                    <Button variant="primary" onClick={openCreate}>
                        <PlusLg className="me-2" size={15} /> Add Asset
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
                    <Col xl={2} md={4} sm={6}>
                        <StatCard icon={<BoxSeamFill />} colorClass="soft-blue" label="Total Assets" value={stats.total} />
                    </Col>
                    <Col xl={2} md={4} sm={6}>
                        <StatCard icon={<LaptopFill />} colorClass="soft-green" label="Available" value={stats.available} />
                    </Col>
                    <Col xl={2} md={4} sm={6}>
                        <StatCard icon={<PersonCheckFill />} colorClass="soft-purple" label="Assigned" value={stats.assigned} />
                    </Col>
                    <Col xl={2} md={4} sm={6}>
                        <StatCard icon={<Tools />} colorClass="soft-amber" label="Maintenance" value={stats.maintenance} />
                    </Col>
                    <Col xl={2} md={4} sm={6}>
                        <StatCard icon={<ArchiveFill />} colorClass="soft-red" label="Retired" value={stats.retired} />
                    </Col>
                    <Col xl={2} md={4} sm={6}>
                        <StatCard icon={<BoxSeamFill />} colorClass="soft-teal" label="Active Value" value={formatINR(stats.total_value)} />
                    </Col>
                </Row>
            )}

            <Card className="data-card mb-3">
                <div className="data-toolbar">
                    <h6 className="hrms-card-title mb-0">All Assets</h6>
                    <div className="d-flex flex-wrap align-items-center gap-2">
                        <div className="input-group input-group-sm" style={{ width: 220 }}>
                            <span className="input-group-text bg-white"><Search size={14} /></span>
                            <Form.Control
                                placeholder="Tag, name, serial..."
                                value={filters.search}
                                onChange={(e) => setFilters({ ...filters, search: e.target.value })}
                                onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                            />
                        </div>
                        <Form.Select size="sm" value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })} style={{ width: 130 }}>
                            <option value="">All status</option>
                            {options.statuses?.map((s) => <option key={s} value={s}>{s}</option>)}
                        </Form.Select>
                        <Form.Select size="sm" value={filters.category} onChange={(e) => setFilters({ ...filters, category: e.target.value })} style={{ width: 130 }}>
                            <option value="">All types</option>
                            {options.categories?.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
                        </Form.Select>
                        <Button variant="light" className="border btn-sm" onClick={applyFilters}>
                            <Funnel className="me-1" size={13} /> Filter
                        </Button>
                        {(applied.search || applied.status || applied.category) && (
                            <Button variant="link" className="btn-sm text-muted" onClick={resetFilters}>Reset</Button>
                        )}
                    </div>
                </div>
            </Card>

            {loading ? (
                <div className="text-center py-5"><Spinner animation="border" /></div>
            ) : items.length === 0 ? (
                <Card className="data-card"><p className="text-muted text-center py-5 mb-0">No assets found.</p></Card>
            ) : (
                <Card className="data-card">
                    <div className="table-responsive">
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>Tag</th>
                                    <th>Asset</th>
                                    <th>Category</th>
                                    <th>Status</th>
                                    <th>Assignee</th>
                                    <th>Cost</th>
                                    <th className="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((item) => (
                                    <tr key={item.id} style={{ cursor: 'pointer' }} onClick={() => openView(item)}>
                                        <td className="cell-primary">{item.asset_tag}</td>
                                        <td>
                                            <div>{item.name}</div>
                                            <div className="cell-sub">{[item.brand, item.model].filter(Boolean).join(' ') || '—'}</div>
                                        </td>
                                        <td>{CATEGORY_LABELS[item.category] || item.category}</td>
                                        <td><StatusPill variant={STATUS_VARIANT[item.status]} label={item.status} /></td>
                                        <td className="cell-sub">
                                            {item.assignee ? (
                                                <span>{item.assignee.name} <span className="text-muted">({item.assignee.employee_code})</span></span>
                                            ) : '—'}
                                        </td>
                                        <td className="cell-sub">{item.purchase_cost != null ? formatINR(item.purchase_cost) : '—'}</td>
                                        <td className="text-end" onClick={(e) => e.stopPropagation()}>
                                            <Dropdown align="end">
                                                <Dropdown.Toggle variant="light" size="sm" className="border">
                                                    Actions
                                                </Dropdown.Toggle>
                                                <Dropdown.Menu>
                                                    <Dropdown.Item onClick={() => openView(item)}>View / History</Dropdown.Item>
                                                    <Dropdown.Item onClick={() => openEdit(item)}>Edit</Dropdown.Item>
                                                    {item.status === 'available' && (
                                                        <Dropdown.Item onClick={() => openAssign(item)}>Assign</Dropdown.Item>
                                                    )}
                                                    {item.status === 'assigned' && (
                                                        <Dropdown.Item onClick={() => { setReturnTarget(item); setReturnNotes(''); }}>Return</Dropdown.Item>
                                                    )}
                                                    <Dropdown.Divider />
                                                    <Dropdown.Item className="text-danger" onClick={() => setDeleteTarget(item)} disabled={item.status === 'assigned'}>
                                                        Delete
                                                    </Dropdown.Item>
                                                </Dropdown.Menu>
                                            </Dropdown>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {meta && (
                        <Paginator meta={meta} perPage={perPage} onPageChange={setPage} onPerPageChange={(n) => { setPerPage(n); setPage(1); }} />
                    )}
                </Card>
            )}

            {/* View / History modal */}
            <Modal show={!!viewing} onHide={() => setViewing(null)} size="lg" centered>
                <Modal.Header closeButton>
                    <Modal.Title>{viewing?.name || 'Asset'}</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {viewLoading ? (
                        <div className="text-center py-4"><Spinner animation="border" size="sm" /></div>
                    ) : viewing && (
                        <>
                            <div className="d-flex flex-wrap gap-2 mb-3">
                                <StatusPill variant={STATUS_VARIANT[viewing.status]} label={viewing.status} />
                                <StatusPill variant="blue" label={CATEGORY_LABELS[viewing.category] || viewing.category} />
                                <span className="small text-muted ms-auto">{viewing.asset_tag}</span>
                            </div>
                            <Row className="g-2 small mb-4">
                                <Col md={6}><span className="text-muted">Brand / Model:</span> {[viewing.brand, viewing.model].filter(Boolean).join(' ') || '—'}</Col>
                                <Col md={6}><span className="text-muted">Serial:</span> {viewing.serial_number || '—'}</Col>
                                <Col md={6}><span className="text-muted">Purchased:</span> {fmtDate(viewing.purchase_date)}</Col>
                                <Col md={6}><span className="text-muted">Cost:</span> {viewing.purchase_cost != null ? formatINR(viewing.purchase_cost) : '—'}</Col>
                                <Col md={6}><span className="text-muted">Warranty:</span> {fmtDate(viewing.warranty_expires)}</Col>
                                {viewing.assignee && (
                                    <Col md={12}><span className="text-muted">Current assignee:</span> {viewing.assignee.name} (since {fmtDateTime(viewing.assignee.assigned_at)})</Col>
                                )}
                                {viewing.notes && <Col xs={12}><span className="text-muted">Notes:</span> {viewing.notes}</Col>}
                            </Row>
                            <h6 className="small fw-semibold text-muted mb-2">Assignment History</h6>
                            {!viewing.history?.length ? (
                                <p className="text-muted small">No assignment history.</p>
                            ) : (
                                <div className="table-responsive">
                                    <table className="data-table table-sm">
                                        <thead>
                                            <tr>
                                                <th>Employee</th>
                                                <th>Assigned</th>
                                                <th>Returned</th>
                                                <th>Notes</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {viewing.history.map((h) => (
                                                <tr key={h.id}>
                                                    <td>{h.employee_name} <span className="text-muted">({h.employee_code})</span></td>
                                                    <td className="cell-sub">{fmtDateTime(h.assigned_at)}</td>
                                                    <td className="cell-sub">{h.returned_at ? fmtDateTime(h.returned_at) : <StatusPill variant="blue" label="Active" />}</td>
                                                    <td className="cell-sub small">{h.return_notes || h.assign_notes || '—'}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    {viewing?.status === 'available' && (
                        <Button variant="outline-primary" onClick={() => { setViewing(null); openAssign(viewing); }}>Assign</Button>
                    )}
                    {viewing?.status === 'assigned' && (
                        <Button variant="outline-warning" onClick={() => { setViewing(null); setReturnTarget(viewing); setReturnNotes(''); }}>Return</Button>
                    )}
                    <Button variant="secondary" onClick={() => setViewing(null)}>Close</Button>
                </Modal.Footer>
            </Modal>

            {/* Create / Edit modal */}
            <Modal show={showForm} onHide={() => setShowForm(false)} size="lg" centered>
                <Form onSubmit={handleSave}>
                    <Modal.Header closeButton>
                        <Modal.Title>{editing ? 'Edit Asset' : 'Add Asset'}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <Row className="g-3">
                            <Col md={4}>
                                <Form.Group>
                                    <Form.Label>Asset Tag</Form.Label>
                                    <Form.Control value={form.asset_tag} onChange={(e) => setForm({ ...form, asset_tag: e.target.value })} required placeholder="LAP-001" />
                                </Form.Group>
                            </Col>
                            <Col md={8}>
                                <Form.Group>
                                    <Form.Label>Name</Form.Label>
                                    <Form.Control value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
                                </Form.Group>
                            </Col>
                            <Col md={4}>
                                <Form.Group>
                                    <Form.Label>Category</Form.Label>
                                    <Form.Select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
                                        {options.categories?.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
                                    </Form.Select>
                                </Form.Group>
                            </Col>
                            <Col md={4}>
                                <Form.Group>
                                    <Form.Label>Status</Form.Label>
                                    <Form.Select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })} disabled={editing?.status === 'assigned'}>
                                        {options.statuses?.map((s) => <option key={s} value={s}>{s}</option>)}
                                    </Form.Select>
                                </Form.Group>
                            </Col>
                            <Col md={4}>
                                <Form.Group>
                                    <Form.Label>Serial Number</Form.Label>
                                    <Form.Control value={form.serial_number} onChange={(e) => setForm({ ...form, serial_number: e.target.value })} />
                                </Form.Group>
                            </Col>
                            <Col md={4}>
                                <Form.Group>
                                    <Form.Label>Brand</Form.Label>
                                    <Form.Control value={form.brand} onChange={(e) => setForm({ ...form, brand: e.target.value })} />
                                </Form.Group>
                            </Col>
                            <Col md={4}>
                                <Form.Group>
                                    <Form.Label>Model</Form.Label>
                                    <Form.Control value={form.model} onChange={(e) => setForm({ ...form, model: e.target.value })} />
                                </Form.Group>
                            </Col>
                            <Col md={4}>
                                <Form.Group>
                                    <Form.Label>Purchase Cost (₹)</Form.Label>
                                    <Form.Control type="number" min="0" step="0.01" value={form.purchase_cost} onChange={(e) => setForm({ ...form, purchase_cost: e.target.value })} />
                                </Form.Group>
                            </Col>
                            <Col md={4}>
                                <Form.Group>
                                    <Form.Label>Purchase Date</Form.Label>
                                    <Form.Control type="date" value={form.purchase_date} onChange={(e) => setForm({ ...form, purchase_date: e.target.value })} />
                                </Form.Group>
                            </Col>
                            <Col md={4}>
                                <Form.Group>
                                    <Form.Label>Warranty Expires</Form.Label>
                                    <Form.Control type="date" value={form.warranty_expires} onChange={(e) => setForm({ ...form, warranty_expires: e.target.value })} />
                                </Form.Group>
                            </Col>
                            <Col xs={12}>
                                <Form.Group>
                                    <Form.Label>Notes</Form.Label>
                                    <Form.Control as="textarea" rows={2} value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} />
                                </Form.Group>
                            </Col>
                        </Row>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowForm(false)} disabled={saving}>Cancel</Button>
                        <Button type="submit" variant="primary" disabled={saving}>{saving ? 'Saving...' : 'Save'}</Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            {/* Assign modal */}
            <Modal show={!!assignTarget} onHide={() => setAssignTarget(null)} centered>
                <Form onSubmit={handleAssign}>
                    <Modal.Header closeButton>
                        <Modal.Title>Assign {assignTarget?.asset_tag}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <p className="small text-muted mb-3">{assignTarget?.name}</p>
                        <Form.Group className="mb-3">
                            <Form.Label>Employee</Form.Label>
                            <Form.Select value={assignForm.employee_id} onChange={(e) => setAssignForm({ ...assignForm, employee_id: e.target.value })} required>
                                <option value="">Select employee...</option>
                                {employees.map((emp) => (
                                    <option key={emp.id} value={emp.id}>
                                        {emp.first_name} {emp.last_name || ''} ({emp.employee_code})
                                    </option>
                                ))}
                            </Form.Select>
                        </Form.Group>
                        <Form.Group>
                            <Form.Label>Notes (optional)</Form.Label>
                            <Form.Control as="textarea" rows={2} value={assignForm.assign_notes} onChange={(e) => setAssignForm({ ...assignForm, assign_notes: e.target.value })} />
                        </Form.Group>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setAssignTarget(null)} disabled={assigning}>Cancel</Button>
                        <Button type="submit" variant="primary" disabled={assigning}>{assigning ? 'Assigning...' : 'Assign'}</Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            {/* Return modal */}
            <Modal show={!!returnTarget} onHide={() => setReturnTarget(null)} centered>
                <Modal.Header closeButton>
                    <Modal.Title>Return {returnTarget?.asset_tag}</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <p className="small text-muted mb-3">
                        Return from {returnTarget?.assignee?.name || 'current assignee'}?
                    </p>
                    <Form.Group>
                        <Form.Label>Return notes (optional)</Form.Label>
                        <Form.Control as="textarea" rows={2} value={returnNotes} onChange={(e) => setReturnNotes(e.target.value)} placeholder="Condition, accessories returned, etc." />
                    </Form.Group>
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={() => setReturnTarget(null)} disabled={returning}>Cancel</Button>
                    <Button variant="warning" onClick={handleReturn} disabled={returning}>{returning ? 'Processing...' : 'Confirm Return'}</Button>
                </Modal.Footer>
            </Modal>

            <ConfirmModal
                show={!!deleteTarget}
                title="Delete Asset"
                message={`Delete "${deleteTarget?.asset_tag} — ${deleteTarget?.name}"? This cannot be undone.`}
                confirmLabel="Delete"
                loading={deleting}
                onConfirm={handleDelete}
                onCancel={() => setDeleteTarget(null)}
            />
        </div>
    );
}
