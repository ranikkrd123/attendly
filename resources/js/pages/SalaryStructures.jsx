import { useCallback, useEffect, useState } from 'react';
import {
    Alert,
    Badge,
    Button,
    Card,
    Col,
    Form,
    InputGroup,
    Modal,
    Row,
    Spinner,
    Table,
} from 'react-bootstrap';
import api from '../api/client';
import { formatINR } from '../utils/format';
import { useAuth } from '../context/AuthContext';
import { todayString } from '../utils/dates';
import PageHeader from '../components/ui/PageHeader';

const blankComponent = (category) => ({ category, name: '', amount: '' });

const defaultEarnings = [
    { category: 'earning', name: 'Basic', amount: '' },
    { category: 'earning', name: 'HRA', amount: '' },
];

export default function SalaryStructures() {
    const { can } = useAuth();
    const [rows, setRows] = useState([]);
    const [loading, setLoading] = useState(true);
    const [search, setSearch] = useState('');
    const [alert, setAlert] = useState({ type: '', message: '' });

    const [showModal, setShowModal] = useState(false);
    const [activeEmp, setActiveEmp] = useState(null);
    const [structureId, setStructureId] = useState(null);
    const [savedFrom, setSavedFrom] = useState('');
    const [effectiveFrom, setEffectiveFrom] = useState('');
    const [remarks, setRemarks] = useState('');
    const [statutory, setStatutory] = useState({ pf_applicable: true, esi_applicable: true, pt_applicable: true, tds_amount: '' });
    const [components, setComponents] = useState([]);
    const [saving, setSaving] = useState(false);
    const [modalLoading, setModalLoading] = useState(false);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const { data } = await api.get('/salary-structures', {
                params: search ? { search } : {},
            });
            setRows(data.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load salary structures.' });
        } finally {
            setLoading(false);
        }
    }, [search]);

    useEffect(() => { load(); }, [load]);

    const openModal = async (emp) => {
        setActiveEmp(emp);
        setShowModal(true);
        setModalLoading(true);
        try {
            const { data } = await api.get(`/salary-structures/employee/${emp.employee_id}`);
            if (data.structure) {
                setStructureId(data.structure.id);
                setEffectiveFrom(data.structure.effective_from?.slice(0, 10) || '');
                setSavedFrom(data.structure.effective_from?.slice(0, 10) || '');
                setRemarks(data.structure.remarks || '');
                setStatutory({
                    pf_applicable: !!data.structure.pf_applicable,
                    esi_applicable: !!data.structure.esi_applicable,
                    pt_applicable: !!data.structure.pt_applicable,
                    tds_amount: data.structure.tds_amount ? String(Number(data.structure.tds_amount)) : '',
                });
                setComponents(data.structure.components.map((c) => ({
                    category: c.category,
                    name: c.name,
                    amount: String(c.amount),
                })));
            } else {
                setStructureId(null);
                setEffectiveFrom(todayString());
                setRemarks('');
                setStatutory({ pf_applicable: true, esi_applicable: true, pt_applicable: true, tds_amount: '' });
                setComponents(defaultEarnings.map((c) => ({ ...c })));
            }
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load structure.' });
            setShowModal(false);
        } finally {
            setModalLoading(false);
        }
    };

    const updateComponent = (index, field, value) => {
        setComponents((prev) => prev.map((c, i) => (i === index ? { ...c, [field]: value } : c)));
    };

    const addComponent = (category) => setComponents((prev) => [...prev, blankComponent(category)]);
    const removeComponent = (index) => setComponents((prev) => prev.filter((_, i) => i !== index));

    const earnings = components.filter((c) => c.category === 'earning');
    const deductions = components.filter((c) => c.category === 'deduction');
    const grossTotal = earnings.reduce((s, c) => s + (Number(c.amount) || 0), 0);
    const dedTotal = deductions.reduce((s, c) => s + (Number(c.amount) || 0), 0);

    // A new date is a revision: the old salary stays on record for earlier months.
    const isRevision = !!structureId && effectiveFrom !== savedFrom;
    const canSave = can(structureId && !isRevision ? 'salary_structures.edit' : 'salary_structures.create');

    const handleSave = async (e) => {
        e.preventDefault();
        setSaving(true);
        setAlert({ type: '', message: '' });
        const payload = {
            effective_from: effectiveFrom,
            remarks,
            pf_applicable: statutory.pf_applicable,
            esi_applicable: statutory.esi_applicable,
            pt_applicable: statutory.pt_applicable,
            tds_amount: Number(statutory.tds_amount) || 0,
            components: components
                .filter((c) => c.name && c.amount !== '')
                .map((c) => ({ category: c.category, name: c.name, amount: Number(c.amount) })),
        };
        try {
            if (structureId && !isRevision) {
                await api.put(`/salary-structures/${structureId}`, payload);
            } else {
                await api.post(`/salary-structures/employee/${activeEmp.employee_id}`, payload);
            }
            setAlert({ type: 'success', message: `Salary structure saved for ${activeEmp.name}.` });
            setShowModal(false);
            load();
        } catch (err) {
            const msg = err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Save failed.';
            setAlert({ type: 'danger', message: msg });
        } finally {
            setSaving(false);
        }
    };

    const renderComponentRows = (list, category) => list.map((c) => {
        const index = components.indexOf(c);
        return (
            <Row className="g-2 mb-2 align-items-center" key={index}>
                <Col xs={7}>
                    <Form.Control
                        placeholder={category === 'earning' ? 'e.g. Basic' : 'e.g. Provident Fund'}
                        value={c.name}
                        onChange={(e) => updateComponent(index, 'name', e.target.value)}
                    />
                </Col>
                <Col xs={4}>
                    <InputGroup>
                        <InputGroup.Text>₹</InputGroup.Text>
                        <Form.Control
                            type="number"
                            min="0"
                            step="0.01"
                            value={c.amount}
                            onChange={(e) => updateComponent(index, 'amount', e.target.value)}
                        />
                    </InputGroup>
                </Col>
                <Col xs={1} className="text-end">
                    <Button variant="link" className="text-danger p-0" onClick={() => removeComponent(index)}>
                        &times;
                    </Button>
                </Col>
            </Row>
        );
    });

    return (
        <div>
            <PageHeader
                title="Salary Components"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Salary Structures' }]}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            <Card className="border-0 shadow-sm mb-3">
                <Card.Body>
                    <Form.Control
                        type="search"
                        placeholder="Search employees..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-auto"
                    />
                </Card.Body>
            </Card>

            <Card className="border-0 shadow-sm">
                <Card.Body className="p-0">
                    {loading ? (
                        <div className="text-center py-5"><Spinner animation="border" /></div>
                    ) : (
                        <Table responsive hover className="mb-0 align-middle">
                            <thead className="table-light">
                                <tr>
                                    <th>Code</th>
                                    <th>Name</th>
                                    <th>Department</th>
                                    <th className="text-end">Gross</th>
                                    <th className="text-end">Deductions</th>
                                    <th className="text-end">Net</th>
                                    <th className="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((r) => (
                                    <tr key={r.employee_id}>
                                        <td>{r.employee_code}</td>
                                        <td className="fw-medium">{r.name}</td>
                                        <td className="text-muted">{r.department || '—'}</td>
                                        <td className="text-end">{r.has_structure ? formatINR(r.gross) : '—'}</td>
                                        <td className="text-end">{r.has_structure ? formatINR(r.deductions) : '—'}</td>
                                        <td className="text-end fw-semibold">{r.has_structure ? formatINR(r.net) : '—'}</td>
                                        <td className="text-end">
                                            {r.has_structure
                                                ? <Button size="sm" variant="outline-primary" onClick={() => openModal(r)}>Edit</Button>
                                                : (
                                                    <Button size="sm" variant="primary" onClick={() => openModal(r)}>
                                                        Set Salary
                                                    </Button>
                                                )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                    )}
                </Card.Body>
            </Card>

            <Modal show={showModal} onHide={() => setShowModal(false)} size="lg" centered>
                <Form onSubmit={handleSave}>
                    <Modal.Header closeButton>
                        <Modal.Title>Salary Structure — {activeEmp?.name}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        {modalLoading ? (
                            <div className="text-center py-4"><Spinner animation="border" /></div>
                        ) : (
                            <>
                                <Row className="g-3 mb-3">
                                    <Col md={5}>
                                        <Form.Label>Effective From</Form.Label>
                                        <Form.Control
                                            type="date"
                                            value={effectiveFrom}
                                            onChange={(e) => setEffectiveFrom(e.target.value)}
                                            required
                                        />
                                        {structureId && (
                                            <Form.Text className="text-muted">
                                                {isRevision
                                                    ? 'Saves a new revision. Earlier months keep the old salary.'
                                                    : 'For a raise, change this date. Keeping it corrects the current salary.'}
                                            </Form.Text>
                                        )}
                                    </Col>
                                    <Col md={7}>
                                        <Form.Label>Remarks</Form.Label>
                                        <Form.Control value={remarks} onChange={(e) => setRemarks(e.target.value)} />
                                    </Col>
                                </Row>

                                <Row>
                                    <Col md={6}>
                                        <div className="d-flex justify-content-between align-items-center mb-2">
                                            <h6 className="mb-0 text-success">Earnings</h6>
                                            <Button size="sm" variant="outline-success" onClick={() => addComponent('earning')}>
                                                + Add
                                            </Button>
                                        </div>
                                        {renderComponentRows(earnings, 'earning')}
                                        <div className="text-end fw-semibold mt-2">
                                            Gross: {formatINR(grossTotal)}
                                        </div>
                                    </Col>
                                    <Col md={6}>
                                        <div className="d-flex justify-content-between align-items-center mb-2">
                                            <h6 className="mb-0 text-danger">Deductions</h6>
                                            <Button size="sm" variant="outline-danger" onClick={() => addComponent('deduction')}>
                                                + Add
                                            </Button>
                                        </div>
                                        {renderComponentRows(deductions, 'deduction')}
                                        <div className="text-end fw-semibold mt-2">
                                            Deductions: {formatINR(dedTotal)}
                                        </div>
                                    </Col>
                                </Row>

                                <hr className="my-3" />
                                <h6 className="text-secondary mb-2">Statutory Deductions</h6>
                                <p className="small text-muted mb-2">
                                    PF, ESI and Professional Tax are auto-calculated at payroll time using the global
                                    statutory settings. Toggle whether they apply to this employee.
                                </p>
                                <Row className="g-3 align-items-end">
                                    <Col xs={4}>
                                        <Form.Check
                                            type="switch"
                                            id="pf-applicable"
                                            label="PF"
                                            checked={statutory.pf_applicable}
                                            onChange={(e) => setStatutory((s) => ({ ...s, pf_applicable: e.target.checked }))}
                                        />
                                    </Col>
                                    <Col xs={4}>
                                        <Form.Check
                                            type="switch"
                                            id="esi-applicable"
                                            label="ESI"
                                            checked={statutory.esi_applicable}
                                            onChange={(e) => setStatutory((s) => ({ ...s, esi_applicable: e.target.checked }))}
                                        />
                                    </Col>
                                    <Col xs={4}>
                                        <Form.Check
                                            type="switch"
                                            id="pt-applicable"
                                            label="Professional Tax"
                                            checked={statutory.pt_applicable}
                                            onChange={(e) => setStatutory((s) => ({ ...s, pt_applicable: e.target.checked }))}
                                        />
                                    </Col>
                                    <Col xs={6} md={4}>
                                        <Form.Label className="small mb-1">Monthly TDS (manual)</Form.Label>
                                        <InputGroup>
                                            <InputGroup.Text>₹</InputGroup.Text>
                                            <Form.Control
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={statutory.tds_amount}
                                                onChange={(e) => setStatutory((s) => ({ ...s, tds_amount: e.target.value }))}
                                            />
                                        </InputGroup>
                                    </Col>
                                </Row>

                                <div className="mt-3 p-2 bg-light rounded text-end">
                                    Net (before statutory &amp; LOP): <span className="fw-bold">{formatINR(grossTotal - dedTotal)}</span>
                                    <div className="small text-muted">
                                        Statutory deductions and loss-of-pay for unpaid absences are applied at payroll time.
                                    </div>
                                </div>
                            </>
                        )}
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowModal(false)} disabled={saving}>Cancel</Button>
                        <Button type="submit" variant="primary" disabled={saving || modalLoading || !canSave}>
                            {saving ? 'Saving...' : isRevision ? 'Save Revision' : 'Save Structure'}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>
        </div>
    );
}
