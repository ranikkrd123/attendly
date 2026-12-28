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
    Tab,
    Table,
} from 'react-bootstrap';
import {
    ShieldLockFill,
    PlusLg,
    Search,
    Funnel,
    PeopleFill,
    KeyFill,
    PersonBadgeFill,
} from 'react-bootstrap-icons';
import api from '../api/client';
import ConfirmModal from '../components/ConfirmModal';
import PageHeader from '../components/ui/PageHeader';
import StatCard from '../components/ui/StatCard';
import StatusPill from '../components/ui/StatusPill';
import RowActions from '../components/ui/RowActions';
import Paginator from '../components/ui/Paginator';

const emptyRoleForm = {
    name: '',
    description: '',
    access_level: 'employee',
    is_active: true,
    permission_ids: [],
};

const emptyRoleFilters = { search: '', access_level: '' };
const emptyUserFilters = { search: '', role_id: '' };

export default function Roles() {
    const [activeTab, setActiveTab] = useState('roles');
    const [stats, setStats] = useState(null);
    const [catalog, setCatalog] = useState({ modules: [], action_labels: {} });
    const [allRoles, setAllRoles] = useState([]);

    const [roles, setRoles] = useState([]);
    const [rolesMeta, setRolesMeta] = useState(null);
    const [rolesLoading, setRolesLoading] = useState(true);
    const [roleFilters, setRoleFilters] = useState(emptyRoleFilters);
    const [appliedRoleFilters, setAppliedRoleFilters] = useState(emptyRoleFilters);
    const [rolesPage, setRolesPage] = useState(1);

    const [users, setUsers] = useState([]);
    const [usersMeta, setUsersMeta] = useState(null);
    const [usersLoading, setUsersLoading] = useState(true);
    const [userFilters, setUserFilters] = useState(emptyUserFilters);
    const [appliedUserFilters, setAppliedUserFilters] = useState(emptyUserFilters);
    const [usersPage, setUsersPage] = useState(1);

    const [alert, setAlert] = useState({ type: '', message: '' });
    const [showRoleForm, setShowRoleForm] = useState(false);
    const [editingRole, setEditingRole] = useState(null);
    const [roleForm, setRoleForm] = useState(emptyRoleForm);
    const [savingRole, setSavingRole] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);
    const [viewingRole, setViewingRole] = useState(null);
    const [viewLoading, setViewLoading] = useState(false);
    const [assigningUserId, setAssigningUserId] = useState(null);

    useEffect(() => {
        api.get('/roles/permissions').then(({ data }) => setCatalog(data)).catch(() => {});
        api.get('/roles', { params: { per_page: 100 } })
            .then(({ data }) => setAllRoles(data.data || []))
            .catch(() => {});
    }, []);

    const loadStats = useCallback(async () => {
        try {
            const { data } = await api.get('/roles/stats');
            setStats(data);
        } catch { /* ignore */ }
    }, []);

    const loadRoles = useCallback(async () => {
        setRolesLoading(true);
        try {
            const params = {
                ...Object.fromEntries(Object.entries(appliedRoleFilters).filter(([, v]) => v !== '')),
                page: rolesPage,
                per_page: 10,
            };
            const { data } = await api.get('/roles', { params });
            setRoles(data.data);
            setRolesMeta({
                current_page: data.current_page,
                last_page: data.last_page,
                from: data.from,
                to: data.to,
                total: data.total,
            });
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load roles.' });
        } finally {
            setRolesLoading(false);
        }
    }, [appliedRoleFilters, rolesPage]);

    const loadUsers = useCallback(async () => {
        setUsersLoading(true);
        try {
            const params = {
                ...Object.fromEntries(Object.entries(appliedUserFilters).filter(([, v]) => v !== '')),
                page: usersPage,
                per_page: 10,
            };
            const { data } = await api.get('/roles/users', { params });
            setUsers(data.data);
            setUsersMeta({
                current_page: data.current_page,
                last_page: data.last_page,
                from: data.from,
                to: data.to,
                total: data.total,
            });
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load users.' });
        } finally {
            setUsersLoading(false);
        }
    }, [appliedUserFilters, usersPage]);

    useEffect(() => { loadStats(); }, [loadStats]);
    useEffect(() => { if (activeTab === 'roles') loadRoles(); }, [activeTab, loadRoles]);
    useEffect(() => { if (activeTab === 'users') loadUsers(); }, [activeTab, loadUsers]);

    const refreshRoleLists = () => {
        loadStats();
        loadRoles();
        api.get('/roles', { params: { per_page: 100 } })
            .then(({ data }) => setAllRoles(data.data || []))
            .catch(() => {});
    };

    const openCreateRole = () => {
        setEditingRole(null);
        setRoleForm(emptyRoleForm);
        setShowRoleForm(true);
    };

    const openEditRole = async (item) => {
        setViewLoading(true);
        try {
            const { data } = await api.get(`/roles/${item.id}`);
            const detail = data.data;
            setEditingRole(detail);
            setRoleForm({
                name: detail.name,
                description: detail.description || '',
                access_level: detail.access_level,
                is_active: detail.is_active,
                permission_ids: detail.permission_ids || [],
            });
            setShowRoleForm(true);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load role.' });
        } finally {
            setViewLoading(false);
        }
    };

    const openViewRole = async (item) => {
        setViewLoading(true);
        setViewingRole(item);
        try {
            const { data } = await api.get(`/roles/${item.id}`);
            setViewingRole(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load role.' });
            setViewingRole(null);
        } finally {
            setViewLoading(false);
        }
    };

    const togglePermission = (permissionId) => {
        setRoleForm((prev) => {
            const ids = prev.permission_ids.includes(permissionId)
                ? prev.permission_ids.filter((id) => id !== permissionId)
                : [...prev.permission_ids, permissionId];
            return { ...prev, permission_ids: ids };
        });
    };

    const toggleModulePermissions = (moduleActions, selectAll) => {
        const ids = moduleActions.map((a) => a.id);
        setRoleForm((prev) => {
            const current = new Set(prev.permission_ids);
            if (selectAll) {
                ids.forEach((id) => current.add(id));
            } else {
                ids.forEach((id) => current.delete(id));
            }
            return { ...prev, permission_ids: [...current] };
        });
    };

    const handleSaveRole = async (e) => {
        e.preventDefault();
        setSavingRole(true);
        setAlert({ type: '', message: '' });
        try {
            if (editingRole) {
                await api.put(`/roles/${editingRole.id}`, roleForm);
                setAlert({ type: 'success', message: 'Role updated successfully.' });
            } else {
                await api.post('/roles', roleForm);
                setAlert({ type: 'success', message: 'Role created successfully.' });
            }
            setShowRoleForm(false);
            refreshRoleLists();
        } catch (err) {
            const msg = err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Save failed.';
            setAlert({ type: 'danger', message: msg });
        } finally {
            setSavingRole(false);
        }
    };

    const handleDeleteRole = async () => {
        if (!deleteTarget) return;
        setDeleting(true);
        try {
            await api.delete(`/roles/${deleteTarget.id}`);
            setAlert({ type: 'success', message: 'Role deleted successfully.' });
            setDeleteTarget(null);
            refreshRoleLists();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Delete failed.' });
            setDeleteTarget(null);
        } finally {
            setDeleting(false);
        }
    };

    const assignUserRole = async (userId, roleId) => {
        setAssigningUserId(userId);
        try {
            await api.put(`/roles/users/${userId}`, { role_id: roleId || null });
            setAlert({ type: 'success', message: 'User role updated successfully.' });
            loadUsers();
            loadStats();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Assignment failed.' });
        } finally {
            setAssigningUserId(null);
        }
    };

    const isModuleFullySelected = (moduleActions) => (
        moduleActions.length > 0 && moduleActions.every((a) => roleForm.permission_ids.includes(a.id))
    );

    return (
        <div>
            <PageHeader
                title="Roles & Permissions"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Roles & Permissions' }]}
                actions={activeTab === 'roles' && (
                    <Button variant="primary" onClick={openCreateRole}>
                        <PlusLg className="me-2" size={15} /> New Role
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
                        <StatCard icon={<ShieldLockFill />} colorClass="soft-purple" label="Total Roles" value={stats.total_roles} />
                    </Col>
                    <Col sm={6} lg={3}>
                        <StatCard icon={<KeyFill />} colorClass="soft-blue" label="Permissions" value={stats.total_permissions} />
                    </Col>
                    <Col sm={6} lg={3}>
                        <StatCard icon={<PeopleFill />} colorClass="soft-green" label="Users with Role" value={stats.users_with_role} />
                    </Col>
                    <Col sm={6} lg={3}>
                        <StatCard icon={<PersonBadgeFill />} colorClass="soft-amber" label="Custom Roles" value={stats.custom_roles} />
                    </Col>
                </Row>
            )}

            <Tab.Container activeKey={activeTab} onSelect={(k) => setActiveTab(k || 'roles')}>
                <Card className="data-card mb-4">
                    <Card.Body className="pb-0">
                        <Nav variant="tabs" className="border-0">
                            <Nav.Item>
                                <Nav.Link eventKey="roles">Roles</Nav.Link>
                            </Nav.Item>
                            <Nav.Item>
                                <Nav.Link eventKey="users">User Assignments</Nav.Link>
                            </Nav.Item>
                        </Nav>
                    </Card.Body>
                </Card>

                <Tab.Content>
                    <Tab.Pane eventKey="roles">
                        <Card className="data-card mb-4">
                            <Card.Body>
                                <Row className="g-2 align-items-end">
                                    <Col md={4}>
                                        <Form.Label className="small text-muted mb-1">Search</Form.Label>
                                        <div className="input-group">
                                            <span className="input-group-text"><Search size={14} /></span>
                                            <Form.Control
                                                placeholder="Role name..."
                                                value={roleFilters.search}
                                                onChange={(e) => setRoleFilters({ ...roleFilters, search: e.target.value })}
                                                onKeyDown={(e) => e.key === 'Enter' && (setRolesPage(1), setAppliedRoleFilters({ ...roleFilters }))}
                                            />
                                        </div>
                                    </Col>
                                    <Col md={3}>
                                        <Form.Label className="small text-muted mb-1">Access Level</Form.Label>
                                        <Form.Select
                                            value={roleFilters.access_level}
                                            onChange={(e) => setRoleFilters({ ...roleFilters, access_level: e.target.value })}
                                        >
                                            <option value="">All levels</option>
                                            <option value="admin">Admin panel access</option>
                                            <option value="employee">Employee self-service</option>
                                        </Form.Select>
                                    </Col>
                                    <Col md={3} className="d-flex gap-2">
                                        <Button variant="primary" onClick={() => { setRolesPage(1); setAppliedRoleFilters({ ...roleFilters }); }}>
                                            <Funnel size={14} className="me-1" /> Filter
                                        </Button>
                                        <Button variant="outline-secondary" onClick={() => {
                                            setRoleFilters(emptyRoleFilters);
                                            setAppliedRoleFilters(emptyRoleFilters);
                                            setRolesPage(1);
                                        }}>Reset</Button>
                                    </Col>
                                </Row>
                            </Card.Body>
                        </Card>

                        <Card className="data-card">
                            <div className="table-responsive">
                                <table className="table data-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>Role</th>
                                            <th>Access Level</th>
                                            <th>Permissions</th>
                                            <th>Users</th>
                                            <th>Status</th>
                                            <th className="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rolesLoading ? (
                                            <tr><td colSpan={6} className="text-center py-5"><Spinner animation="border" size="sm" /></td></tr>
                                        ) : roles.length === 0 ? (
                                            <tr><td colSpan={6} className="text-center py-5 text-muted">No roles found.</td></tr>
                                        ) : roles.map((item) => (
                                            <tr key={item.id}>
                                                <td>
                                                    <div className="fw-medium">{item.name}</div>
                                                    <div className="small text-muted">{item.description || item.slug}</div>
                                                    {item.is_system && <StatusPill variant="blue" label="System" />}
                                                </td>
                                                <td>
                                                    <StatusPill
                                                        variant={item.access_level === 'admin' ? 'blue' : 'gray'}
                                                        label={item.access_level === 'admin' ? 'Admin' : 'Employee'}
                                                    />
                                                </td>
                                                <td>{item.permissions_count}</td>
                                                <td>{item.users_count}</td>
                                                <td>
                                                    <StatusPill
                                                        variant={item.is_active ? 'green' : 'gray'}
                                                        label={item.is_active ? 'Active' : 'Inactive'}
                                                    />
                                                </td>
                                                <td className="text-end">
                                                    <RowActions
                                                        onView={() => openViewRole(item)}
                                                        onEdit={() => openEditRole(item)}
                                                        onDelete={!item.is_system ? () => setDeleteTarget(item) : undefined}
                                                        deleteDisabled={item.users_count > 0}
                                                        deleteTitle={item.users_count > 0 ? 'Role has assigned users' : 'Delete'}
                                                    />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {rolesMeta && (
                                <Paginator meta={rolesMeta} perPage={10} onPageChange={setRolesPage} onPerPageChange={() => {}} />
                            )}
                        </Card>
                    </Tab.Pane>

                    <Tab.Pane eventKey="users">
                        <Card className="data-card mb-4">
                            <Card.Body>
                                <Row className="g-2 align-items-end">
                                    <Col md={4}>
                                        <Form.Label className="small text-muted mb-1">Search</Form.Label>
                                        <div className="input-group">
                                            <span className="input-group-text"><Search size={14} /></span>
                                            <Form.Control
                                                placeholder="Name, email, employee code..."
                                                value={userFilters.search}
                                                onChange={(e) => setUserFilters({ ...userFilters, search: e.target.value })}
                                                onKeyDown={(e) => e.key === 'Enter' && (setUsersPage(1), setAppliedUserFilters({ ...userFilters }))}
                                            />
                                        </div>
                                    </Col>
                                    <Col md={3}>
                                        <Form.Label className="small text-muted mb-1">Assigned Role</Form.Label>
                                        <Form.Select
                                            value={userFilters.role_id}
                                            onChange={(e) => setUserFilters({ ...userFilters, role_id: e.target.value })}
                                        >
                                            <option value="">All roles</option>
                                            {allRoles.map((r) => (
                                                <option key={r.id} value={r.id}>{r.name}</option>
                                            ))}
                                        </Form.Select>
                                    </Col>
                                    <Col md={3} className="d-flex gap-2">
                                        <Button variant="primary" onClick={() => { setUsersPage(1); setAppliedUserFilters({ ...userFilters }); }}>
                                            <Funnel size={14} className="me-1" /> Filter
                                        </Button>
                                        <Button variant="outline-secondary" onClick={() => {
                                            setUserFilters(emptyUserFilters);
                                            setAppliedUserFilters(emptyUserFilters);
                                            setUsersPage(1);
                                        }}>Reset</Button>
                                    </Col>
                                </Row>
                            </Card.Body>
                        </Card>

                        <Card className="data-card">
                            <div className="table-responsive">
                                <table className="table data-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>User</th>
                                            <th>Employee</th>
                                            <th>Legacy Access</th>
                                            <th>Assigned Role</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {usersLoading ? (
                                            <tr><td colSpan={4} className="text-center py-5"><Spinner animation="border" size="sm" /></td></tr>
                                        ) : users.length === 0 ? (
                                            <tr><td colSpan={4} className="text-center py-5 text-muted">No users found.</td></tr>
                                        ) : users.map((user) => (
                                            <tr key={user.id}>
                                                <td>
                                                    <div className="fw-medium">{user.name}</div>
                                                    <div className="small text-muted">{user.email}</div>
                                                </td>
                                                <td>
                                                    {user.employee ? (
                                                        <>
                                                            <div>{user.employee.name}</div>
                                                            <div className="small text-muted">{user.employee.employee_code}</div>
                                                        </>
                                                    ) : '—'}
                                                </td>
                                                <td>
                                                    <StatusPill
                                                        variant={user.role === 'admin' ? 'blue' : 'gray'}
                                                        label={user.role === 'admin' ? 'Admin' : 'Employee'}
                                                    />
                                                </td>
                                                <td style={{ minWidth: 220 }}>
                                                    <Form.Select
                                                        size="sm"
                                                        value={user.role_id || ''}
                                                        disabled={assigningUserId === user.id}
                                                        onChange={(e) => assignUserRole(user.id, e.target.value || null)}
                                                    >
                                                        <option value="">— No role —</option>
                                                        {allRoles.filter((r) => r.is_active).map((r) => (
                                                            <option key={r.id} value={r.id}>{r.name}</option>
                                                        ))}
                                                    </Form.Select>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {usersMeta && (
                                <Paginator meta={usersMeta} perPage={10} onPageChange={setUsersPage} onPerPageChange={() => {}} />
                            )}
                        </Card>
                    </Tab.Pane>
                </Tab.Content>
            </Tab.Container>

            <Modal
                show={showRoleForm}
                onHide={() => setShowRoleForm(false)}
                size="lg"
                scrollable
                dialogClassName="employee-form-modal"
            >
                <Form onSubmit={handleSaveRole}>
                    <Modal.Header closeButton>
                        <Modal.Title>{editingRole ? 'Edit Role' : 'New Role'}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <Row className="g-3 mb-4">
                            <Col md={6}>
                                <Form.Label>Role Name <span className="text-danger">*</span></Form.Label>
                                <Form.Control
                                    value={roleForm.name}
                                    onChange={(e) => setRoleForm({ ...roleForm, name: e.target.value })}
                                    required
                                    disabled={editingRole?.is_system}
                                />
                            </Col>
                            <Col md={6}>
                                <Form.Label>Access Level <span className="text-danger">*</span></Form.Label>
                                <Form.Select
                                    value={roleForm.access_level}
                                    onChange={(e) => setRoleForm({ ...roleForm, access_level: e.target.value })}
                                    disabled={editingRole?.slug === 'super_admin'}
                                >
                                    <option value="admin">Admin — full admin panel</option>
                                    <option value="employee">Employee — self-service portal</option>
                                </Form.Select>
                            </Col>
                            <Col md={12}>
                                <Form.Label>Description</Form.Label>
                                <Form.Control
                                    as="textarea"
                                    rows={2}
                                    value={roleForm.description}
                                    onChange={(e) => setRoleForm({ ...roleForm, description: e.target.value })}
                                />
                            </Col>
                            <Col md={12}>
                                <Form.Check
                                    type="switch"
                                    label="Active"
                                    checked={roleForm.is_active}
                                    onChange={(e) => setRoleForm({ ...roleForm, is_active: e.target.checked })}
                                />
                            </Col>
                        </Row>

                        <h6 className="text-secondary mb-3">Permissions</h6>
                        <div className="table-responsive">
                            <Table bordered size="sm" className="mb-0 align-middle">
                                <thead className="table-light">
                                    <tr>
                                        <th>Module</th>
                                        {Object.entries(catalog.action_labels || {}).map(([action, label]) => (
                                            <th key={action} className="text-center small">{label}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {catalog.modules.map((mod) => {
                                        const actionMap = Object.fromEntries(mod.actions.map((a) => [a.action, a]));
                                        const allSelected = isModuleFullySelected(mod.actions);

                                        return (
                                            <tr key={mod.module}>
                                                <td>
                                                    <div className="d-flex align-items-center gap-2">
                                                        <Form.Check
                                                            type="checkbox"
                                                            checked={allSelected}
                                                            onChange={() => toggleModulePermissions(mod.actions, !allSelected)}
                                                            title="Toggle all for module"
                                                        />
                                                        <span className="fw-medium">{mod.label}</span>
                                                    </div>
                                                </td>
                                                {Object.keys(catalog.action_labels || {}).map((action) => {
                                                    const perm = actionMap[action];
                                                    if (!perm) {
                                                        return <td key={action} className="text-center text-muted">—</td>;
                                                    }
                                                    return (
                                                        <td key={action} className="text-center">
                                                            <Form.Check
                                                                type="checkbox"
                                                                checked={roleForm.permission_ids.includes(perm.id)}
                                                                onChange={() => togglePermission(perm.id)}
                                                            />
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </Table>
                        </div>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="outline-secondary" onClick={() => setShowRoleForm(false)}>Cancel</Button>
                        <Button type="submit" variant="primary" disabled={savingRole || viewLoading}>
                            {savingRole ? 'Saving...' : 'Save Role'}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <Modal show={!!viewingRole} onHide={() => setViewingRole(null)} size="lg" scrollable>
                <Modal.Header closeButton>
                    <Modal.Title>{viewingRole?.name}</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {viewLoading ? (
                        <div className="text-center py-4"><Spinner animation="border" /></div>
                    ) : viewingRole && (
                        <>
                            <p className="text-muted">{viewingRole.description || 'No description.'}</p>
                            <div className="d-flex gap-2 mb-3 flex-wrap">
                                <StatusPill variant={viewingRole.access_level === 'admin' ? 'blue' : 'gray'} label={viewingRole.access_level} />
                                {viewingRole.is_system && <StatusPill variant="blue" label="System role" />}
                                <StatusPill variant={viewingRole.is_active ? 'green' : 'gray'} label={viewingRole.is_active ? 'Active' : 'Inactive'} />
                            </div>
                            <h6 className="mb-2">Permissions ({viewingRole.permissions_count})</h6>
                            <div className="d-flex flex-wrap gap-1">
                                {(viewingRole.permission_keys || []).map((key) => (
                                    <span key={key} className="badge bg-light text-dark border">{key}</span>
                                ))}
                            </div>
                        </>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="outline-secondary" onClick={() => setViewingRole(null)}>Close</Button>
                    {viewingRole && (
                        <Button variant="primary" onClick={() => { openEditRole(viewingRole); setViewingRole(null); }}>Edit</Button>
                    )}
                </Modal.Footer>
            </Modal>

            <ConfirmModal
                show={!!deleteTarget}
                title="Delete Role"
                message={deleteTarget ? `Delete role "${deleteTarget.name}"? This cannot be undone.` : ''}
                confirmLabel="Delete"
                confirmVariant="danger"
                loading={deleting}
                onConfirm={handleDeleteRole}
                onCancel={() => setDeleteTarget(null)}
            />
        </div>
    );
}
