import { useCallback, useEffect, useRef, useState } from 'react';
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
    PlusLg,
    Search,
    Funnel,
    FileEarmarkArrowDown,
    Paperclip,
    X,
    PinAngleFill,
    CalendarEventFill,
    FileEarmarkTextFill,
    GeoAltFill,
} from 'react-bootstrap-icons';
import api from '../api/client';
import ConfirmModal from '../components/ConfirmModal';
import PageHeader from '../components/ui/PageHeader';
import StatCard from '../components/ui/StatCard';
import StatusPill from '../components/ui/StatusPill';
import RowActions from '../components/ui/RowActions';
import Paginator from '../components/ui/Paginator';
import { useAuth } from '../context/AuthContext';
import { useNotifications } from '../context/NotificationContext';

const STATUS_VARIANT = { draft: 'gray', published: 'green', archived: 'blue' };

const CATEGORY_LABELS = {
    general: 'General',
    hr: 'HR & People',
    leave: 'Leave & Attendance',
    conduct: 'Code of Conduct',
    it: 'IT & Security',
    safety: 'Health & Safety',
    finance: 'Finance & Expenses',
};

const emptyFilters = { search: '', status: '', category: '' };

function fmtDate(d) {
    if (!d) return '—';
    return new Date(d).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

function fmtDateTime(d) {
    if (!d) return '—';
    return new Date(d).toLocaleString('en-IN', {
        day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
    });
}

function eventRange(item) {
    if (!item.event_date) return '—';
    if (item.event_end_date && item.event_end_date !== item.event_date) {
        return `${fmtDate(item.event_date)} – ${fmtDate(item.event_end_date)}`;
    }
    return fmtDate(item.event_date);
}

export default function NoticeBoard() {
    const { can } = useAuth();
    const canManage = can('notice_board.create', 'notice_board.edit');
    const { pollNow } = useNotifications();
    const [tab, setTab] = useState('policy');
    const [categories, setCategories] = useState([]);
    const [items, setItems] = useState([]);
    const [meta, setMeta] = useState(null);

    const [stats, setStats] = useState(null);
    const [loading, setLoading] = useState(true);
    const [filters, setFilters] = useState(emptyFilters);
    const [applied, setApplied] = useState(emptyFilters);
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(10);
    const [alert, setAlert] = useState({ type: '', message: '' });

    const [showForm, setShowForm] = useState(false);
    const [editing, setEditing] = useState(null);
    const [form, setForm] = useState({});
    const [newFiles, setNewFiles] = useState([]);
    const [removeAttachmentIds, setRemoveAttachmentIds] = useState([]);
    const [existingAttachments, setExistingAttachments] = useState([]);
    const [saving, setSaving] = useState(false);
    const fileRef = useRef(null);

    const [viewing, setViewing] = useState(null);
    const [viewLoading, setViewLoading] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const emptyForm = (type) => ({
        type,
        title: '',
        body: '',
        category: type === 'policy' ? 'general' : '',
        status: 'draft',
        is_pinned: false,
        effective_date: '',
        event_date: '',
        event_end_date: '',
        location: '',
        published_at: '',
        expires_at: '',
    });

    useEffect(() => {
        api.get('/notices/options').then(({ data }) => setCategories(data.policy_categories)).catch(() => {});
    }, []);

    const loadStats = useCallback(async () => {
        if (!canManage) return;
        try {
            const { data } = await api.get('/notices/stats');
            setStats(data);
        } catch { /* ignore */ }
    }, [canManage]);

    const loadItems = useCallback(async () => {
        setLoading(true);
        try {
            const params = {
                type: tab,
                ...Object.fromEntries(Object.entries(applied).filter(([, v]) => v !== '')),
                page,
                per_page: perPage,
            };
            if (!canManage && tab === 'event') {
                params.upcoming_events = '1';
            }
            const { data } = await api.get('/notices', { params });
            setItems(data.data);
            setMeta({
                current_page: data.current_page,
                last_page: data.last_page,
                from: data.from,
                to: data.to,
                total: data.total,
            });
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load notices.' });
        } finally {
            setLoading(false);
        }
    }, [applied, page, perPage, tab, canManage]);

    useEffect(() => { loadStats(); }, [loadStats]);
    useEffect(() => { loadItems(); }, [loadItems]);

    const switchTab = (next) => {
        setTab(next);
        setPage(1);
        setFilters(emptyFilters);
        setApplied(emptyFilters);
    };

    const applyFilters = () => { setPage(1); setApplied({ ...filters }); };
    const resetFilters = () => { setFilters(emptyFilters); setApplied(emptyFilters); setPage(1); };

    const openCreate = () => {
        setEditing(null);
        setForm(emptyForm(tab));
        setNewFiles([]);
        setRemoveAttachmentIds([]);
        setExistingAttachments([]);
        setShowForm(true);
    };

    const openEdit = async (item) => {
        setViewLoading(true);
        try {
            const { data } = await api.get(`/notices/${item.id}`);
            const detail = data.data;
            setEditing(detail);
            setForm({
                type: detail.type,
                title: detail.title,
                body: detail.body,
                category: detail.category || 'general',
                status: detail.status,
                is_pinned: detail.is_pinned,
                effective_date: detail.effective_date || '',
                event_date: detail.event_date || '',
                event_end_date: detail.event_end_date || '',
                location: detail.location || '',
                published_at: detail.published_at ? detail.published_at.slice(0, 16) : '',
                expires_at: detail.expires_at || '',
            });
            setExistingAttachments(detail.attachments || []);
            setNewFiles([]);
            setRemoveAttachmentIds([]);
            setShowForm(true);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load notice.' });
        } finally {
            setViewLoading(false);
        }
    };

    const openView = async (item) => {
        setViewLoading(true);
        setViewing(item);
        try {
            const { data } = await api.get(`/notices/${item.id}`);
            setViewing(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load notice.' });
            setViewing(null);
        } finally {
            setViewLoading(false);
        }
    };

    const buildFormData = () => {
        const fd = new FormData();
        const type = form.type || tab;
        fd.append('type', type);
        fd.append('title', form.title);
        fd.append('body', form.body);
        fd.append('status', form.status);
        if (type === 'policy') {
            fd.append('category', form.category || 'general');
            fd.append('is_pinned', form.is_pinned ? '1' : '0');
            if (form.effective_date) fd.append('effective_date', form.effective_date);
        }
        if (type === 'event') {
            fd.append('event_date', form.event_date);
            if (form.event_end_date) fd.append('event_end_date', form.event_end_date);
            if (form.location) fd.append('location', form.location);
        }
        if (form.published_at) fd.append('published_at', form.published_at);
        if (form.expires_at) fd.append('expires_at', form.expires_at);
        newFiles.forEach((file) => fd.append('attachments[]', file));
        removeAttachmentIds.forEach((id) => fd.append('remove_attachment_ids[]', id));
        return fd;
    };

    const handleSave = async (e) => {
        e.preventDefault();
        setSaving(true);
        setAlert({ type: '', message: '' });
        try {
            const fd = buildFormData();
            if (editing) {
                fd.append('_method', 'PUT');
                await api.post(`/notices/${editing.id}`, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
                setAlert({ type: 'success', message: `${tab === 'policy' ? 'Policy' : 'Event'} updated successfully.` });
            } else {
                await api.post('/notices', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
                setAlert({ type: 'success', message: `${tab === 'policy' ? 'Policy' : 'Event'} created successfully.` });
            }
            setShowForm(false);
            loadItems();
            loadStats();
            if (form.status === 'published') {
                window.setTimeout(() => pollNow(), 500);
            }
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
            await api.delete(`/notices/${deleteTarget.id}`);
            setAlert({ type: 'success', message: 'Deleted successfully.' });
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

    const handleFilePick = (e) => {
        const picked = Array.from(e.target.files || []);
        setNewFiles((prev) => [...prev, ...picked].slice(0, 5));
        if (fileRef.current) fileRef.current.value = '';
    };

    const downloadAttachment = async (attachment) => {
        try {
            const { data } = await api.get(`/notices/attachments/${attachment.id}/download`, { responseType: 'blob' });
            const url = URL.createObjectURL(data);
            const link = document.createElement('a');
            link.href = url;
            link.download = attachment.original_name;
            link.click();
            URL.revokeObjectURL(url);
        } catch {
            setAlert({ type: 'danger', message: 'Download failed.' });
        }
    };

    const toggleRemoveAttachment = (id) => {
        setRemoveAttachmentIds((prev) => (
            prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]
        ));
    };

    const formType = form.type || tab;

    return (
        <div>
            <PageHeader
                title="Notice Board"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Notice Board' }]}
                actions={canManage && (
                    <Button variant="primary" onClick={openCreate}>
                        <PlusLg className="me-2" size={15} />
                        {tab === 'policy' ? 'Add Policy' : 'Add Event'}
                    </Button>
                )}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            {canManage && stats && (
                <Row className="g-3 mb-4">
                    {tab === 'policy' ? (
                        <>
                            <Col xl={4} md={6}>
                                <StatCard icon={<FileEarmarkTextFill />} colorClass="soft-blue" label="Total Policies" value={stats.policies.total} />
                            </Col>
                            <Col xl={4} md={6}>
                                <StatCard icon={<FileEarmarkTextFill />} colorClass="soft-green" label="Published" value={stats.policies.published} />
                            </Col>
                            <Col xl={4} md={6}>
                                <StatCard icon={<PinAngleFill />} colorClass="soft-amber" label="Pinned" value={stats.policies.pinned} />
                            </Col>
                        </>
                    ) : (
                        <>
                            <Col xl={4} md={6}>
                                <StatCard icon={<CalendarEventFill />} colorClass="soft-purple" label="Total Events" value={stats.events.total} />
                            </Col>
                            <Col xl={4} md={6}>
                                <StatCard icon={<CalendarEventFill />} colorClass="soft-green" label="Published" value={stats.events.published} />
                            </Col>
                            <Col xl={4} md={6}>
                                <StatCard icon={<CalendarEventFill />} colorClass="soft-teal" label="Upcoming" value={stats.events.upcoming} />
                            </Col>
                        </>
                    )}
                </Row>
            )}

            <Card className="data-card mb-3">
                <div className="data-toolbar flex-column align-items-stretch gap-3">
                    <Nav variant="tabs" className="border-0 notice-tabs">
                        <Nav.Item>
                            <Nav.Link active={tab === 'policy'} onClick={() => switchTab('policy')}>
                                <FileEarmarkTextFill className="me-2" size={15} /> Policies
                            </Nav.Link>
                        </Nav.Item>
                        <Nav.Item>
                            <Nav.Link active={tab === 'event'} onClick={() => switchTab('event')}>
                                <CalendarEventFill className="me-2" size={15} /> Events
                            </Nav.Link>
                        </Nav.Item>
                    </Nav>
                    <div className="d-flex flex-wrap align-items-center gap-2">
                        <div className="input-group input-group-sm" style={{ width: 220 }}>
                            <span className="input-group-text bg-white"><Search size={14} /></span>
                            <Form.Control
                                placeholder="Search..."
                                value={filters.search}
                                onChange={(e) => setFilters({ ...filters, search: e.target.value })}
                                onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                            />
                        </div>
                        {canManage && (
                            <Form.Select size="sm" value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })} style={{ width: 130 }}>
                                <option value="">All status</option>
                                <option value="draft">Draft</option>
                                <option value="published">Published</option>
                                <option value="archived">Archived</option>
                            </Form.Select>
                        )}
                        {tab === 'policy' && (
                            <Form.Select size="sm" value={filters.category} onChange={(e) => setFilters({ ...filters, category: e.target.value })} style={{ width: 160 }}>
                                <option value="">All categories</option>
                                {categories.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
                            </Form.Select>
                        )}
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
                <Card className="data-card">
                    <p className="text-muted text-center py-5 mb-0">
                        No {tab === 'policy' ? 'policies' : 'events'} found.
                    </p>
                </Card>
            ) : canManage ? (
                <Card className="data-card">
                    <div className="table-responsive">
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    {tab === 'policy' ? (
                                        <>
                                            <th>Category</th>
                                            <th>Effective</th>
                                            <th>Pinned</th>
                                        </>
                                    ) : (
                                        <>
                                            <th>Date</th>
                                            <th>Location</th>
                                        </>
                                    )}
                                    <th>Status</th>
                                    <th>Attachments</th>
                                    <th className="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((item) => (
                                    <tr key={item.id} style={{ cursor: 'pointer' }} onClick={() => openView(item)}>
                                        <td className="cell-primary">
                                            <div className="d-flex align-items-center gap-2">
                                                {item.is_pinned && <PinAngleFill className="text-warning" size={14} />}
                                                <span>{item.title}</span>
                                            </div>
                                            <div className="cell-sub text-truncate" style={{ maxWidth: 280 }}>{item.excerpt}</div>
                                        </td>
                                        {tab === 'policy' ? (
                                            <>
                                                <td>{CATEGORY_LABELS[item.category] || item.category || '—'}</td>
                                                <td className="cell-sub">{fmtDate(item.effective_date)}</td>
                                                <td>{item.is_pinned ? 'Yes' : '—'}</td>
                                            </>
                                        ) : (
                                            <>
                                                <td className="cell-sub">{eventRange(item)}</td>
                                                <td className="cell-sub">{item.location || '—'}</td>
                                            </>
                                        )}
                                        <td><StatusPill variant={STATUS_VARIANT[item.status]} label={item.status} /></td>
                                        <td>{item.attachments_count || 0}</td>
                                        <td className="text-end" onClick={(e) => e.stopPropagation()}>
                                            <RowActions onEdit={() => openEdit(item)} onDelete={() => setDeleteTarget(item)} />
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
            ) : (
                <>
                    <Row className="g-3">
                        {items.map((item) => (
                            <Col md={6} key={item.id}>
                                <Card className="data-card h-100 announcement-card" role="button" onClick={() => openView(item)}>
                                    <Card.Body>
                                        <div className="d-flex justify-content-between align-items-start gap-2 mb-2">
                                            <h6 className="fw-semibold mb-0 d-flex align-items-center gap-2">
                                                {item.is_pinned && <PinAngleFill className="text-warning" size={14} />}
                                                {item.title}
                                            </h6>
                                            {tab === 'policy' && item.category && (
                                                <StatusPill variant="blue" label={CATEGORY_LABELS[item.category] || item.category} />
                                            )}
                                        </div>
                                        <p className="text-muted small mb-2">{item.excerpt}</p>
                                        <div className="d-flex justify-content-between align-items-center small text-muted">
                                            {tab === 'policy' ? (
                                                <span>Effective {fmtDate(item.effective_date)}</span>
                                            ) : (
                                                <span><CalendarEventFill className="me-1" size={13} />{eventRange(item)}</span>
                                            )}
                                            {item.attachments_count > 0 && (
                                                <span><Paperclip size={13} className="me-1" />{item.attachments_count}</span>
                                            )}
                                        </div>
                                        {tab === 'event' && item.location && (
                                            <div className="small text-muted mt-1"><GeoAltFill className="me-1" size={12} />{item.location}</div>
                                        )}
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
            )}

            {/* View modal */}
            <Modal show={!!viewing} onHide={() => setViewing(null)} size="lg" centered>
                <Modal.Header closeButton>
                    <Modal.Title>{viewing?.title}</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {viewLoading ? (
                        <div className="text-center py-4"><Spinner animation="border" size="sm" /></div>
                    ) : viewing && (
                        <>
                            <div className="d-flex flex-wrap gap-2 mb-3">
                                {viewing.type === 'policy' && viewing.category && (
                                    <StatusPill variant="blue" label={CATEGORY_LABELS[viewing.category] || viewing.category} />
                                )}
                                {canManage && <StatusPill variant={STATUS_VARIANT[viewing.status]} label={viewing.status} />}
                                {viewing.is_pinned && <StatusPill variant="amber" label="Pinned" />}
                                <span className="small text-muted ms-auto">
                                    {viewing.author_name && `${viewing.author_name} · `}
                                    {viewing.type === 'event' ? eventRange(viewing) : fmtDate(viewing.effective_date)}
                                </span>
                            </div>
                            {viewing.type === 'event' && viewing.location && (
                                <p className="small text-muted mb-2"><GeoAltFill className="me-1" />{viewing.location}</p>
                            )}
                            <div className="announcement-body mb-3" style={{ whiteSpace: 'pre-wrap' }}>{viewing.body}</div>
                            {viewing.attachments?.length > 0 && (
                                <div>
                                    <h6 className="small fw-semibold text-muted mb-2">Attachments</h6>
                                    <div className="d-flex flex-column gap-2">
                                        {viewing.attachments.map((att) => (
                                            <button
                                                key={att.id}
                                                type="button"
                                                className="btn btn-light border btn-sm d-flex align-items-center gap-2 text-start"
                                                onClick={() => downloadAttachment(att)}
                                            >
                                                <FileEarmarkArrowDown size={16} />
                                                <span className="flex-grow-1">{att.original_name}</span>
                                                <span className="text-muted small">{att.human_size}</span>
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    {canManage && viewing?.id && (
                        <Button variant="outline-primary" onClick={() => { setViewing(null); openEdit(viewing); }}>Edit</Button>
                    )}
                    <Button variant="secondary" onClick={() => setViewing(null)}>Close</Button>
                </Modal.Footer>
            </Modal>

            {/* Create / Edit modal */}
            {canManage && (
                <Modal show={showForm} onHide={() => setShowForm(false)} size="lg" centered>
                    <Form onSubmit={handleSave}>
                        <Modal.Header closeButton>
                            <Modal.Title>
                                {editing ? `Edit ${formType === 'policy' ? 'Policy' : 'Event'}` : `New ${formType === 'policy' ? 'Policy' : 'Event'}`}
                            </Modal.Title>
                        </Modal.Header>
                        <Modal.Body>
                            <Row className="g-3">
                                <Col xs={12}>
                                    <Form.Group>
                                        <Form.Label>Title</Form.Label>
                                        <Form.Control value={form.title || ''} onChange={(e) => setForm({ ...form, title: e.target.value })} required />
                                    </Form.Group>
                                </Col>
                                <Col xs={12}>
                                    <Form.Group>
                                        <Form.Label>{formType === 'policy' ? 'Policy content' : 'Description'}</Form.Label>
                                        <Form.Control as="textarea" rows={6} value={form.body || ''} onChange={(e) => setForm({ ...form, body: e.target.value })} required />
                                    </Form.Group>
                                </Col>
                                {formType === 'policy' ? (
                                    <>
                                        <Col md={4}>
                                            <Form.Group>
                                                <Form.Label>Category</Form.Label>
                                                <Form.Select value={form.category || 'general'} onChange={(e) => setForm({ ...form, category: e.target.value })}>
                                                    {categories.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
                                                </Form.Select>
                                            </Form.Group>
                                        </Col>
                                        <Col md={4}>
                                            <Form.Group>
                                                <Form.Label>Effective date</Form.Label>
                                                <Form.Control type="date" value={form.effective_date || ''} onChange={(e) => setForm({ ...form, effective_date: e.target.value })} />
                                            </Form.Group>
                                        </Col>
                                        <Col md={4} className="d-flex align-items-end">
                                            <Form.Check type="switch" label="Pin to top" checked={!!form.is_pinned} onChange={(e) => setForm({ ...form, is_pinned: e.target.checked })} />
                                        </Col>
                                    </>
                                ) : (
                                    <>
                                        <Col md={4}>
                                            <Form.Group>
                                                <Form.Label>Event date</Form.Label>
                                                <Form.Control type="date" value={form.event_date || ''} onChange={(e) => setForm({ ...form, event_date: e.target.value })} required />
                                            </Form.Group>
                                        </Col>
                                        <Col md={4}>
                                            <Form.Group>
                                                <Form.Label>End date (optional)</Form.Label>
                                                <Form.Control type="date" value={form.event_end_date || ''} onChange={(e) => setForm({ ...form, event_end_date: e.target.value })} />
                                            </Form.Group>
                                        </Col>
                                        <Col md={4}>
                                            <Form.Group>
                                                <Form.Label>Location</Form.Label>
                                                <Form.Control value={form.location || ''} onChange={(e) => setForm({ ...form, location: e.target.value })} placeholder="e.g. Main conference room" />
                                            </Form.Group>
                                        </Col>
                                    </>
                                )}
                                <Col md={4}>
                                    <Form.Group>
                                        <Form.Label>Status</Form.Label>
                                        <Form.Select value={form.status || 'draft'} onChange={(e) => setForm({ ...form, status: e.target.value })}>
                                            <option value="draft">Draft</option>
                                            <option value="published">Published</option>
                                            <option value="archived">Archived</option>
                                        </Form.Select>
                                    </Form.Group>
                                </Col>
                                <Col md={4}>
                                    <Form.Group>
                                        <Form.Label>Expires (optional)</Form.Label>
                                        <Form.Control type="date" value={form.expires_at || ''} onChange={(e) => setForm({ ...form, expires_at: e.target.value })} />
                                    </Form.Group>
                                </Col>
                                <Col xs={12}>
                                    <Form.Label>Attachments</Form.Label>
                                    {existingAttachments.length > 0 && (
                                        <div className="mb-2 d-flex flex-column gap-1">
                                            {existingAttachments.map((att) => {
                                                const marked = removeAttachmentIds.includes(att.id);
                                                return (
                                                    <div key={att.id} className={`d-flex align-items-center gap-2 small p-2 rounded border ${marked ? 'bg-light text-muted text-decoration-line-through' : ''}`}>
                                                        <Paperclip size={14} />
                                                        <span className="flex-grow-1">{att.original_name}</span>
                                                        <Button variant="link" className="p-0 text-danger" type="button" onClick={() => toggleRemoveAttachment(att.id)}>
                                                            {marked ? 'Undo' : <X size={16} />}
                                                        </Button>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                    {newFiles.length > 0 && (
                                        <div className="mb-2 d-flex flex-column gap-1">
                                            {newFiles.map((file, i) => (
                                                <div key={`${file.name}-${i}`} className="d-flex align-items-center gap-2 small p-2 rounded border">
                                                    <Paperclip size={14} />
                                                    <span className="flex-grow-1">{file.name}</span>
                                                    <Button variant="link" className="p-0 text-danger" type="button" onClick={() => setNewFiles((prev) => prev.filter((_, idx) => idx !== i))}>
                                                        <X size={16} />
                                                    </Button>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                    <Button variant="light" className="border btn-sm" type="button" onClick={() => fileRef.current?.click()} disabled={existingAttachments.length - removeAttachmentIds.length + newFiles.length >= 5}>
                                        <Paperclip className="me-1" size={14} /> Add files (max 5)
                                    </Button>
                                    <input ref={fileRef} type="file" className="d-none" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.gif,.txt,.csv" onChange={handleFilePick} />
                                </Col>
                            </Row>
                        </Modal.Body>
                        <Modal.Footer>
                            <Button variant="secondary" onClick={() => setShowForm(false)} disabled={saving}>Cancel</Button>
                            <Button type="submit" variant="primary" disabled={saving}>{saving ? 'Saving...' : 'Save'}</Button>
                        </Modal.Footer>
                    </Form>
                </Modal>
            )}

            <ConfirmModal
                show={!!deleteTarget}
                title={`Delete ${tab === 'policy' ? 'Policy' : 'Event'}`}
                message={`Are you sure you want to delete "${deleteTarget?.title}"?`}
                confirmLabel="Delete"
                loading={deleting}
                onConfirm={handleDelete}
                onCancel={() => setDeleteTarget(null)}
            />
        </div>
    );
}
