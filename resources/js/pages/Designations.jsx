import { useCallback, useEffect, useState } from 'react';
import { Alert, Button, Card, Form, Modal, Spinner } from 'react-bootstrap';
import { PlusLg, Search } from 'react-bootstrap-icons';
import api from '../api/client';
import ConfirmModal from '../components/ConfirmModal';
import PageHeader from '../components/ui/PageHeader';
import StatusPill from '../components/ui/StatusPill';
import { useAuth } from '../context/AuthContext';
import RowActions from '../components/ui/RowActions';

const emptyForm = { name: '', description: '', is_active: true };

export default function Designations() {
    const { can } = useAuth();
    const [items, setItems] = useState([]);
    const [loading, setLoading] = useState(true);
    const [search, setSearch] = useState('');
    const [alert, setAlert] = useState({ type: '', message: '' });
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [form, setForm] = useState(emptyForm);
    const [saving, setSaving] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const loadItems = useCallback(async () => {
        setLoading(true);
        try {
            const { data } = await api.get('/designations', { params: search ? { search } : {} });
            setItems(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load designations.' });
        } finally {
            setLoading(false);
        }
    }, [search]);

    useEffect(() => { loadItems(); }, [loadItems]);

    const openCreate = () => { setEditing(null); setForm(emptyForm); setShowModal(true); };
    const openEdit = (item) => {
        setEditing(item);
        setForm({ name: item.name, description: item.description || '', is_active: item.is_active });
        setShowModal(true);
    };

    const handleSave = async (e) => {
        e.preventDefault();
        setSaving(true);
        setAlert({ type: '', message: '' });
        try {
            if (editing) {
                await api.put(`/designations/${editing.id}`, form);
                setAlert({ type: 'success', message: 'Designation updated successfully.' });
            } else {
                await api.post('/designations', form);
                setAlert({ type: 'success', message: 'Designation created successfully.' });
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
            await api.delete(`/designations/${deleteTarget.id}`);
            setAlert({ type: 'success', message: 'Designation deleted successfully.' });
            setDeleteTarget(null);
            loadItems();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Delete failed.' });
            setDeleteTarget(null);
        } finally {
            setDeleting(false);
        }
    };

    return (
        <div>
            <PageHeader
                title="Designations"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Designations' }]}
                actions={can('designations.create') && <Button variant="primary" onClick={openCreate}><PlusLg className="me-2" size={15} /> Add Designation</Button>}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>{alert.message}</Alert>
            )}

            <Card className="data-card">
                <div className="data-toolbar">
                    <h6 className="hrms-card-title">Designation List</h6>
                    <div className="input-group" style={{ maxWidth: 280 }}>
                        <span className="input-group-text bg-white"><Search size={14} /></span>
                        <Form.Control placeholder="Search designations..." value={search} onChange={(e) => setSearch(e.target.value)} />
                    </div>
                </div>

                {loading ? (
                    <div className="text-center py-5"><Spinner animation="border" /></div>
                ) : items.length === 0 ? (
                    <p className="text-muted text-center py-5 mb-0">No designations found.</p>
                ) : (
                    <div className="table-responsive">
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Description</th>
                                    <th>Employees</th>
                                    <th>Status</th>
                                    <th className="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((item) => (
                                    <tr key={item.id}>
                                        <td className="cell-primary">{item.name}</td>
                                        <td className="cell-sub">{item.description || '—'}</td>
                                        <td>{item.employees_count ?? 0}</td>
                                        <td><StatusPill status={item.is_active ? 'active' : 'inactive'} /></td>
                                        <td className="text-end">
                                            <RowActions
                                                onEdit={can('designations.edit') ? () => openEdit(item) : undefined}
                                                onDelete={can('designations.delete') ? () => setDeleteTarget(item) : undefined}
                                                deleteDisabled={(item.employees_count ?? 0) > 0}
                                                deleteTitle={(item.employees_count ?? 0) > 0 ? 'Has employees assigned' : 'Delete'}
                                            />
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
                        <Modal.Title>{editing ? 'Edit Designation' : 'Add Designation'}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <Form.Group className="mb-3">
                            <Form.Label>Name</Form.Label>
                            <Form.Control value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
                        </Form.Group>
                        <Form.Group className="mb-3">
                            <Form.Label>Description</Form.Label>
                            <Form.Control as="textarea" rows={2} value={form.description}
                                onChange={(e) => setForm({ ...form, description: e.target.value })} />
                        </Form.Group>
                        <Form.Check type="switch" label="Active" checked={form.is_active}
                            onChange={(e) => setForm({ ...form, is_active: e.target.checked })} />
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowModal(false)} disabled={saving}>Cancel</Button>
                        <Button type="submit" variant="primary" disabled={saving}>{saving ? 'Saving...' : 'Save'}</Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <ConfirmModal
                show={!!deleteTarget}
                title="Delete Designation"
                message={`Are you sure you want to delete "${deleteTarget?.name}"?`}
                confirmLabel="Delete"
                confirmVariant="danger"
                loading={deleting}
                onConfirm={handleDelete}
                onCancel={() => setDeleteTarget(null)}
            />
        </div>
    );
}
