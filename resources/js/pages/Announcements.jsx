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
    MegaphoneFill,
    PlusLg,
    Search,
    Funnel,
    FileEarmarkArrowDown,
    Paperclip,
    X,
} from 'react-bootstrap-icons';
import api from '../api/client';
import { useNotifications } from '../context/NotificationContext';
import ConfirmModal from '../components/ConfirmModal';
import PageHeader from '../components/ui/PageHeader';
import StatCard from '../components/ui/StatCard';
import StatusPill from '../components/ui/StatusPill';
import RowActions from '../components/ui/RowActions';
import Paginator from '../components/ui/Paginator';
import { useAuth } from '../context/AuthContext';

const emptyForm = {
    title: '',
    body: '',
    priority: 'normal',
    status: 'draft',
    published_at: '',
    expires_at: '',
};

const emptyFilters = { search: '', status: '', priority: '' };

const PRIORITY_VARIANT = { normal: 'gray', important: 'amber', urgent: 'red' };
const STATUS_VARIANT = { draft: 'gray', published: 'green', archived: 'blue' };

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

export default function Announcements() {
    const { can } = useAuth();
    const canManage = can('announcements.create', 'announcements.edit');
    const { pollNow } = useNotifications();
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
    const [form, setForm] = useState(emptyForm);
    const [newFiles, setNewFiles] = useState([]);
    const [removeAttachmentIds, setRemoveAttachmentIds] = useState([]);
    const [existingAttachments, setExistingAttachments] = useState([]);
    const [saving, setSaving] = useState(false);
    const fileRef = useRef(null);

    const [viewing, setViewing] = useState(null);
    const [viewLoading, setViewLoading] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const loadStats = useCallback(async () => {
        if (!canManage) return;
        try {
            const { data } = await api.get('/announcements/stats');
            setStats(data);
        } catch { /* ignore */ }
    }, [canManage]);

    const loadItems = useCallback(async () => {
        setLoading(true);
        try {
            const params = {
                ...Object.fromEntries(Object.entries(applied).filter(([, v]) => v !== '')),
                page,
                per_page: perPage,
            };
            const { data } = await api.get('/announcements', { params });
            setItems(data.data);
            setMeta({
                current_page: data.current_page,
                last_page: data.last_page,
                from: data.from,
                to: data.to,
                total: data.total,
            });
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load announcements.' });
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
        setNewFiles([]);
        setRemoveAttachmentIds([]);
        setExistingAttachments([]);
        setShowForm(true);
    };

    const openEdit = async (item) => {
        setViewLoading(true);
        try {
            const { data } = await api.get(`/announcements/${item.id}`);
            const detail = data.data;
            setEditing(detail);
            setForm({
                title: detail.title,
                body: detail.body,
                priority: detail.priority,
                status: detail.status,
                published_at: detail.published_at ? detail.published_at.slice(0, 16) : '',
                expires_at: detail.expires_at || '',
            });
            setExistingAttachments(detail.attachments || []);
            setNewFiles([]);
            setRemoveAttachmentIds([]);
            setShowForm(true);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load announcement.' });
        } finally {
            setViewLoading(false);
        }
    };

    const openView = async (item) => {
        setViewLoading(true);
        setViewing(item);
        try {
            const { data } = await api.get(`/announcements/${item.id}`);
            setViewing(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load announcement.' });
            setViewing(null);
        } finally {
            setViewLoading(false);
        }
    };

    const buildFormData = () => {
        const fd = new FormData();
        fd.append('title', form.title);
        fd.append('body', form.body);
        fd.append('priority', form.priority);
        fd.append('status', form.status);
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
                await api.post(`/announcements/${editing.id}`, fd, {
                    headers: { 'Content-Type': 'multipart/form-data' },
                });
                setAlert({ type: 'success', message: 'Announcement updated successfully.' });
            } else {
                await api.post('/announcements', fd, {
                    headers: { 'Content-Type': 'multipart/form-data' },
                });
                setAlert({ type: 'success', message: 'Announcement created successfully.' });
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
            await api.delete(`/announcements/${deleteTarget.id}`);
            setAlert({ type: 'success', message: 'Announcement deleted successfully.' });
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
            const { data } = await api.get(`/announcements/attachments/${attachment.id}/download`, {
                responseType: 'blob',
            });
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

    return (
        <div>
            <PageHeader
                title="Announcements"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Announcements' }]}
                actions={canManage && (
                    <Button variant="primary" onClick={openCreate}>
                        <PlusLg className="me-2" size={15} /> New Announcement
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
                    <Col xl={3} md={6}>
                        <StatCard icon={<MegaphoneFill />} colorClass="soft-blue" label="Total Posts" value={stats.total} />
                    </Col>
                    <Col xl={3} md={6}>
                        <StatCard icon={<MegaphoneFill />} colorClass="soft-green" label="Published" value={stats.published} />
                    </Col>
                    <Col xl={3} md={6}>
                        <StatCard icon={<MegaphoneFill />} colorClass="soft-amber" label="Drafts" value={stats.draft} />
                    </Col>
                    <Col xl={3} md={6}>
                        <StatCard icon={<MegaphoneFill />} colorClass="soft-purple" label="Expiring Soon" value={stats.expiring_soon} />
                    </Col>
                </Row>
            )}

            <Card className="data-card mb-3">
                <div className="data-toolbar">
                    <h6 className="hrms-card-title mb-0">{canManage ? 'All Announcements' : 'Company Updates'}</h6>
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
                            <Form.Select
                                size="sm"
                                value={filters.status}
                                onChange={(e) => setFilters({ ...filters, status: e.target.value })}
                                style={{ width: 130 }}
                            >
                                <option value="">All status</option>
                                <option value="draft">Draft</option>
                                <option value="published">Published</option>
                                <option value="archived">Archived</option>
                            </Form.Select>
                        )}
                        <Form.Select
                            size="sm"
                            value={filters.priority}
                            onChange={(e) => setFilters({ ...filters, priority: e.target.value })}
                            style={{ width: 130 }}
                        >
                            <option value="">All priority</option>
                            <option value="normal">Normal</option>
                            <option value="important">Important</option>
                            <option value="urgent">Urgent</option>
                        </Form.Select>
                        <Button variant="light" className="border btn-sm" onClick={applyFilters}>
                            <Funnel className="me-1" size={13} /> Filter
                        </Button>
                        {(applied.search || applied.status || applied.priority) && (
                            <Button variant="link" className="btn-sm text-muted" onClick={resetFilters}>Reset</Button>
                        )}
                    </div>
                </div>
            </Card>

            {loading ? (
                <div className="text-center py-5"><Spinner animation="border" /></div>
            ) : items.length === 0 ? (
                <Card className="data-card">
                    <p className="text-muted text-center py-5 mb-0">No announcements found.</p>
                </Card>
            ) : canManage ? (
                <Card className="data-card">
                    <div className="table-responsive">
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    <th>Priority</th>
                                    <th>Status</th>
                                    <th>Published</th>
                                    <th>Expires</th>
                                    <th>Attachments</th>
                                    <th className="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((item) => (
                                    <tr key={item.id} style={{ cursor: 'pointer' }} onClick={() => openView(item)}>
                                        <td className="cell-primary">
                                            <div>{item.title}</div>
                                            <div className="cell-sub text-truncate" style={{ maxWidth: 320 }}>{item.excerpt}</div>
                                        </td>
                                        <td>
                                            <StatusPill variant={PRIORITY_VARIANT[item.priority]} label={item.priority} />
                                        </td>
                                        <td>
                                            <StatusPill variant={STATUS_VARIANT[item.status]} label={item.status} />
                                        </td>
                                        <td className="cell-sub">{fmtDateTime(item.published_at)}</td>
                                        <td className="cell-sub">{fmtDate(item.expires_at)}</td>
                                        <td>{item.attachments_count || 0}</td>
                                        <td className="text-end" onClick={(e) => e.stopPropagation()}>
                                            <RowActions
                                                onEdit={() => openEdit(item)}
                                                onDelete={() => setDeleteTarget(item)}
                                            />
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
                            onPerPageChange={(n) => { setPerPage(n); setPage(1); }}
                        />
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
                                            <h6 className="fw-semibold mb-0">{item.title}</h6>
                                            <StatusPill variant={PRIORITY_VARIANT[item.priority]} label={item.priority} />
                                        </div>
                                        <p className="text-muted small mb-2">{item.excerpt}</p>
                                        <div className="d-flex justify-content-between align-items-center small text-muted">
                                            <span>{fmtDateTime(item.published_at)}</span>
                                            {item.attachments_count > 0 && (
                                                <span><Paperclip size={13} className="me-1" />{item.attachments_count}</span>
                                            )}
                                        </div>
                                    </Card.Body>
                                </Card>
                            </Col>
                        ))}
                    </Row>
                    {meta && (
                        <div className="mt-3">
                            <Paginator
                                meta={meta}
                                perPage={perPage}
                                onPageChange={setPage}
                                onPerPageChange={(n) => { setPerPage(n); setPage(1); }}
                            />
                        </div>
                    )}
                </>
            )}

            {/* View modal */}
            <Modal show={!!viewing} onHide={() => setViewing(null)} size="lg" centered>
                <Modal.Header closeButton>
                    <Modal.Title>{viewing?.title || 'Announcement'}</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {viewLoading ? (
                        <div className="text-center py-4"><Spinner animation="border" size="sm" /></div>
                    ) : viewing && (
                        <>
                            <div className="d-flex flex-wrap gap-2 mb-3">
                                <StatusPill variant={PRIORITY_VARIANT[viewing.priority]} label={viewing.priority} />
                                {canManage && (
                                    <StatusPill variant={STATUS_VARIANT[viewing.status]} label={viewing.status} />
                                )}
                                <span className="small text-muted ms-auto">
                                    {viewing.author_name && `${viewing.author_name} · `}
                                    {fmtDateTime(viewing.published_at)}
                                </span>
                            </div>
                            <div className="announcement-body mb-3" style={{ whiteSpace: 'pre-wrap' }}>{viewing.body}</div>
                            {viewing.expires_at && (
                                <p className="small text-muted">Expires on {fmtDate(viewing.expires_at)}</p>
                            )}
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
                        <Button variant="outline-primary" onClick={() => { setViewing(null); openEdit(viewing); }}>
                            Edit
                        </Button>
                    )}
                    <Button variant="secondary" onClick={() => setViewing(null)}>Close</Button>
                </Modal.Footer>
            </Modal>

            {/* Create / Edit modal (admin) */}
            {canManage && (
                <Modal show={showForm} onHide={() => setShowForm(false)} size="lg" centered>
                    <Form onSubmit={handleSave}>
                        <Modal.Header closeButton>
                            <Modal.Title>{editing ? 'Edit Announcement' : 'New Announcement'}</Modal.Title>
                        </Modal.Header>
                        <Modal.Body>
                            <Row className="g-3">
                                <Col xs={12}>
                                    <Form.Group>
                                        <Form.Label>Title</Form.Label>
                                        <Form.Control
                                            value={form.title}
                                            onChange={(e) => setForm({ ...form, title: e.target.value })}
                                            required
                                        />
                                    </Form.Group>
                                </Col>
                                <Col xs={12}>
                                    <Form.Group>
                                        <Form.Label>Content</Form.Label>
                                        <Form.Control
                                            as="textarea"
                                            rows={6}
                                            value={form.body}
                                            onChange={(e) => setForm({ ...form, body: e.target.value })}
                                            required
                                        />
                                    </Form.Group>
                                </Col>
                                <Col md={4}>
                                    <Form.Group>
                                        <Form.Label>Priority</Form.Label>
                                        <Form.Select
                                            value={form.priority}
                                            onChange={(e) => setForm({ ...form, priority: e.target.value })}
                                        >
                                            <option value="normal">Normal</option>
                                            <option value="important">Important</option>
                                            <option value="urgent">Urgent</option>
                                        </Form.Select>
                                    </Form.Group>
                                </Col>
                                <Col md={4}>
                                    <Form.Group>
                                        <Form.Label>Status</Form.Label>
                                        <Form.Select
                                            value={form.status}
                                            onChange={(e) => setForm({ ...form, status: e.target.value })}
                                        >
                                            <option value="draft">Draft</option>
                                            <option value="published">Published</option>
                                            <option value="archived">Archived</option>
                                        </Form.Select>
                                    </Form.Group>
                                </Col>
                                <Col md={4}>
                                    <Form.Group>
                                        <Form.Label>Expires (optional)</Form.Label>
                                        <Form.Control
                                            type="date"
                                            value={form.expires_at}
                                            onChange={(e) => setForm({ ...form, expires_at: e.target.value })}
                                        />
                                    </Form.Group>
                                </Col>
                                <Col md={6}>
                                    <Form.Group>
                                        <Form.Label>Publish at (optional)</Form.Label>
                                        <Form.Control
                                            type="datetime-local"
                                            value={form.published_at}
                                            onChange={(e) => setForm({ ...form, published_at: e.target.value })}
                                        />
                                        <Form.Text className="text-muted">Leave blank to publish immediately when status is Published.</Form.Text>
                                    </Form.Group>
                                </Col>
                                <Col xs={12}>
                                    <Form.Label>Attachments</Form.Label>
                                    {existingAttachments.length > 0 && (
                                        <div className="mb-2 d-flex flex-column gap-1">
                                            {existingAttachments.map((att) => {
                                                const marked = removeAttachmentIds.includes(att.id);
                                                return (
                                                    <div
                                                        key={att.id}
                                                        className={`d-flex align-items-center gap-2 small p-2 rounded border ${marked ? 'bg-light text-muted text-decoration-line-through' : ''}`}
                                                    >
                                                        <Paperclip size={14} />
                                                        <span className="flex-grow-1">{att.original_name}</span>
                                                        <span className="text-muted">{att.human_size}</span>
                                                        <Button
                                                            variant="link"
                                                            className="p-0 text-danger"
                                                            onClick={() => toggleRemoveAttachment(att.id)}
                                                            type="button"
                                                        >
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
                                                    <Button
                                                        variant="link"
                                                        className="p-0 text-danger"
                                                        type="button"
                                                        onClick={() => setNewFiles((prev) => prev.filter((_, idx) => idx !== i))}
                                                    >
                                                        <X size={16} />
                                                    </Button>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                    <Button
                                        variant="light"
                                        className="border btn-sm"
                                        type="button"
                                        onClick={() => fileRef.current?.click()}
                                        disabled={existingAttachments.length - removeAttachmentIds.length + newFiles.length >= 5}
                                    >
                                        <Paperclip className="me-1" size={14} /> Add files (max 5, 10 MB each)
                                    </Button>
                                    <input
                                        ref={fileRef}
                                        type="file"
                                        className="d-none"
                                        multiple
                                        accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.gif,.txt,.csv"
                                        onChange={handleFilePick}
                                    />
                                </Col>
                            </Row>
                        </Modal.Body>
                        <Modal.Footer>
                            <Button variant="secondary" onClick={() => setShowForm(false)} disabled={saving}>Cancel</Button>
                            <Button type="submit" variant="primary" disabled={saving}>
                                {saving ? 'Saving...' : 'Save'}
                            </Button>
                        </Modal.Footer>
                    </Form>
                </Modal>
            )}

            <ConfirmModal
                show={!!deleteTarget}
                title="Delete Announcement"
                message={`Are you sure you want to delete "${deleteTarget?.title}"?`}
                confirmLabel="Delete"
                loading={deleting}
                onConfirm={handleDelete}
                onCancel={() => setDeleteTarget(null)}
            />
        </div>
    );
}
