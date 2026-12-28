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
import { PlusLg, Upload } from 'react-bootstrap-icons';
import api from '../api/client';
import ConfirmModal from '../components/ConfirmModal';
import PageHeader from '../components/ui/PageHeader';
import StatusPill from '../components/ui/StatusPill';
import { useAuth } from '../context/AuthContext';
import RowActions from '../components/ui/RowActions';

const emptyForm = { name: '', date: '', is_optional: false, description: '' };

const YEARS = Array.from({ length: 5 }, (_, i) => new Date().getFullYear() - 2 + i);

export default function Holidays() {
    const { can } = useAuth();
    const [items, setItems] = useState([]);
    const [loading, setLoading] = useState(true);
    const [year, setYear] = useState(new Date().getFullYear());
    const [alert, setAlert] = useState({ type: '', message: '' });
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [form, setForm] = useState(emptyForm);
    const [saving, setSaving] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);
    const [importing, setImporting] = useState(false);
    const fileRef = useRef(null);

    const loadItems = useCallback(async () => {
        setLoading(true);
        try {
            const { data } = await api.get('/holidays', { params: { year } });
            setItems(data.data);
        } catch (err) {
            setAlert({ type: 'danger', message: 'Failed to load holidays.' });
        } finally {
            setLoading(false);
        }
    }, [year]);

    useEffect(() => {
        loadItems();
    }, [loadItems]);

    const openCreate = () => {
        setEditing(null);
        setForm(emptyForm);
        setShowModal(true);
    };

    const openEdit = (item) => {
        setEditing(item);
        setForm({
            name: item.name,
            date: item.date?.slice(0, 10) || '',
            is_optional: item.is_optional,
            description: item.description || '',
        });
        setShowModal(true);
    };

    const handleSave = async (e) => {
        e.preventDefault();
        setSaving(true);
        setAlert({ type: '', message: '' });
        try {
            if (editing) {
                await api.put(`/holidays/${editing.id}`, form);
                setAlert({ type: 'success', message: 'Holiday updated successfully.' });
            } else {
                await api.post('/holidays', form);
                setAlert({ type: 'success', message: 'Holiday added successfully.' });
            }
            setShowModal(false);
            loadItems();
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
            await api.delete(`/holidays/${deleteTarget.id}`);
            setAlert({ type: 'success', message: 'Holiday deleted successfully.' });
            setDeleteTarget(null);
            loadItems();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Delete failed.' });
            setDeleteTarget(null);
        } finally {
            setDeleting(false);
        }
    };

    const handleImport = async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        setImporting(true);
        setAlert({ type: '', message: '' });
        const formData = new FormData();
        formData.append('file', file);
        try {
            const { data } = await api.post('/holidays/import', formData, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            setAlert({ type: 'success', message: data.message });
            loadItems();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Import failed.' });
        } finally {
            setImporting(false);
            if (fileRef.current) fileRef.current.value = '';
        }
    };

    const formatDate = (d) => new Date(d).toLocaleDateString('en-IN', {
        weekday: 'short', day: '2-digit', month: 'short', year: 'numeric',
    });

    return (
        <div>
            <PageHeader
                title="Holiday Calendar"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Holidays' }]}
                actions={(
                    <>
                        {can('holidays.import') && (
                            <Button variant="light" className="border" onClick={() => fileRef.current?.click()} disabled={importing}>
                                <Upload className="me-2" size={15} /> {importing ? 'Importing...' : 'Import Excel'}
                            </Button>
                        )}
                        <input ref={fileRef} type="file" accept=".xlsx,.xls,.csv" className="d-none" onChange={handleImport} />
                        {can('holidays.create') && (
                            <Button variant="primary" onClick={openCreate}><PlusLg className="me-2" size={15} /> Add Holiday</Button>
                        )}
                    </>
                )}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            <Card className="data-card">
                <div className="data-toolbar">
                    <h6 className="hrms-card-title">Holidays — {year}</h6>
                    <div className="d-flex align-items-center gap-2">
                        <Form.Label className="mb-0 small text-muted">Year</Form.Label>
                        <Form.Select value={year} onChange={(e) => setYear(Number(e.target.value))} size="sm" style={{ width: 110 }}>
                            {YEARS.map((y) => <option key={y} value={y}>{y}</option>)}
                        </Form.Select>
                    </div>
                </div>

                {loading ? (
                    <div className="text-center py-5"><Spinner animation="border" /></div>
                ) : items.length === 0 ? (
                    <p className="text-muted text-center py-5 mb-0">No holidays for {year}.</p>
                ) : (
                    <div className="table-responsive">
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Name</th>
                                    <th>Type</th>
                                    <th>Description</th>
                                    <th className="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((item) => (
                                    <tr key={item.id}>
                                        <td className="cell-primary">{formatDate(item.date)}</td>
                                        <td>{item.name}</td>
                                        <td>
                                            <StatusPill variant={item.is_optional ? 'blue' : 'green'}
                                                label={item.is_optional ? 'Optional' : 'Public'} />
                                        </td>
                                        <td className="cell-sub">{item.description || '—'}</td>
                                        <td className="text-end">
                                            <RowActions onEdit={can('holidays.edit') ? () => openEdit(item) : undefined} onDelete={can('holidays.delete') ? () => setDeleteTarget(item) : undefined} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>

            <Modal show={showModal} onHide={() => setShowModal(false)} centered>
                <Form onSubmit={handleSave}>
                    <Modal.Header closeButton>
                        <Modal.Title>{editing ? 'Edit Holiday' : 'Add Holiday'}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <Row className="g-3">
                            <Col md={7}>
                                <Form.Group>
                                    <Form.Label>Name</Form.Label>
                                    <Form.Control
                                        value={form.name}
                                        onChange={(e) => setForm({ ...form, name: e.target.value })}
                                        required
                                    />
                                </Form.Group>
                            </Col>
                            <Col md={5}>
                                <Form.Group>
                                    <Form.Label>Date</Form.Label>
                                    <Form.Control
                                        type="date"
                                        value={form.date}
                                        onChange={(e) => setForm({ ...form, date: e.target.value })}
                                        required
                                    />
                                </Form.Group>
                            </Col>
                            <Col xs={12}>
                                <Form.Group>
                                    <Form.Label>Description</Form.Label>
                                    <Form.Control
                                        as="textarea"
                                        rows={2}
                                        value={form.description}
                                        onChange={(e) => setForm({ ...form, description: e.target.value })}
                                    />
                                </Form.Group>
                            </Col>
                            <Col xs={12}>
                                <Form.Check
                                    type="switch"
                                    label="Optional / restricted holiday"
                                    checked={form.is_optional}
                                    onChange={(e) => setForm({ ...form, is_optional: e.target.checked })}
                                />
                            </Col>
                        </Row>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowModal(false)} disabled={saving}>
                            Cancel
                        </Button>
                        <Button type="submit" variant="primary" disabled={saving}>
                            {saving ? 'Saving...' : 'Save'}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <ConfirmModal
                show={!!deleteTarget}
                title="Delete Holiday"
                message={`Are you sure you want to delete "${deleteTarget?.name}"?`}
                confirmLabel="Delete"
                loading={deleting}
                onConfirm={handleDelete}
                onCancel={() => setDeleteTarget(null)}
            />
        </div>
    );
}
