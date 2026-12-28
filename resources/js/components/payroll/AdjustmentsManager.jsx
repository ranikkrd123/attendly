import { useCallback, useEffect, useState } from 'react';
import { Badge, Button, Col, Form, InputGroup, Row, Spinner, Table } from 'react-bootstrap';
import api from '../../api/client';
import { MONTHS } from '../../utils/attendance';
import { formatINR } from '../../utils/format';

export default function AdjustmentsManager({ month, year, locked, onChanged }) {
    const [items, setItems] = useState([]);
    const [employees, setEmployees] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [form, setForm] = useState({ employee_id: '', category: 'earning', name: '', amount: '' });
    const [saving, setSaving] = useState(false);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const { data } = await api.get('/payroll/adjustments', { params: { month, year } });
            setItems(data.data);
        } catch {
            setError('Failed to load adjustments.');
        } finally {
            setLoading(false);
        }
    }, [month, year]);

    useEffect(() => { load(); }, [load]);

    useEffect(() => {
        api.get('/salary-structures')
            .then(({ data }) => setEmployees(data.data))
            .catch(() => { /* ignore */ });
    }, []);

    const add = async (e) => {
        e.preventDefault();
        setSaving(true);
        setError('');
        try {
            await api.post('/payroll/adjustments', {
                month, year,
                employee_id: Number(form.employee_id),
                category: form.category,
                name: form.name,
                amount: Number(form.amount),
            });
            setForm({ employee_id: '', category: 'earning', name: '', amount: '' });
            await load();
            onChanged?.();
        } catch (err) {
            setError(err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Failed to add adjustment.');
        } finally {
            setSaving(false);
        }
    };

    const remove = async (id) => {
        try {
            await api.delete(`/payroll/adjustments/${id}`);
            await load();
            onChanged?.();
        } catch (err) {
            setError(err.response?.data?.message || 'Failed to remove adjustment.');
        }
    };

    return (
        <div>
            <div className="d-flex justify-content-between align-items-center mb-2">
                <h6 className="mb-0">Bonus &amp; one-off adjustments — {MONTHS[month - 1]} {year}</h6>
                {locked && <Badge bg="success">Locked</Badge>}
            </div>
            <p className="small text-muted">
                Bonuses are added to earnings; one-off deductions are subtracted. They are applied the next time you
                generate this month's payroll.
            </p>

            {error && <div className="text-danger small mb-2">{error}</div>}

            {!locked && (
                <Form onSubmit={add} className="mb-3">
                    <Row className="g-2 align-items-end">
                        <Col md={4}>
                            <Form.Label className="small mb-1">Employee</Form.Label>
                            <Form.Select
                                value={form.employee_id}
                                onChange={(e) => setForm({ ...form, employee_id: e.target.value })}
                                required
                            >
                                <option value="">Select...</option>
                                {employees.map((emp) => (
                                    <option key={emp.employee_id} value={emp.employee_id}>
                                        {emp.employee_code} — {emp.name}
                                    </option>
                                ))}
                            </Form.Select>
                        </Col>
                        <Col md={2}>
                            <Form.Label className="small mb-1">Type</Form.Label>
                            <Form.Select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
                                <option value="earning">Bonus</option>
                                <option value="deduction">Deduction</option>
                            </Form.Select>
                        </Col>
                        <Col md={3}>
                            <Form.Label className="small mb-1">Description</Form.Label>
                            <Form.Control
                                placeholder="e.g. Diwali Bonus"
                                value={form.name}
                                onChange={(e) => setForm({ ...form, name: e.target.value })}
                                required
                            />
                        </Col>
                        <Col md={2}>
                            <Form.Label className="small mb-1">Amount</Form.Label>
                            <InputGroup>
                                <InputGroup.Text>₹</InputGroup.Text>
                                <Form.Control
                                    type="number" min="0.01" step="0.01"
                                    value={form.amount}
                                    onChange={(e) => setForm({ ...form, amount: e.target.value })}
                                    required
                                />
                            </InputGroup>
                        </Col>
                        <Col md={1}>
                            <Button type="submit" variant="primary" className="w-100" disabled={saving}>Add</Button>
                        </Col>
                    </Row>
                </Form>
            )}

            {loading ? (
                <div className="text-center py-3"><Spinner animation="border" size="sm" /></div>
            ) : items.length === 0 ? (
                <p className="text-muted small mb-0">No adjustments for this month.</p>
            ) : (
                <Table size="sm" responsive hover className="align-middle mb-0">
                    <thead className="table-light">
                        <tr>
                            <th>Employee</th>
                            <th>Type</th>
                            <th>Description</th>
                            <th className="text-end">Amount</th>
                            {!locked && <th className="text-end">Action</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {items.map((a) => (
                            <tr key={a.id}>
                                <td>{a.employee?.employee_code} — {a.employee?.first_name} {a.employee?.last_name}</td>
                                <td>
                                    <Badge bg={a.category === 'earning' ? 'success' : 'danger'}>
                                        {a.category === 'earning' ? 'Bonus' : 'Deduction'}
                                    </Badge>
                                </td>
                                <td>{a.name}</td>
                                <td className="text-end">{formatINR(a.amount)}</td>
                                {!locked && (
                                    <td className="text-end">
                                        <Button variant="link" className="text-danger p-0" onClick={() => remove(a.id)}>Remove</Button>
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </Table>
            )}
        </div>
    );
}
