import { useEffect, useState } from 'react';
import { Alert, Button, Col, Form, InputGroup, Modal, Row, Spinner } from 'react-bootstrap';
import api from '../../api/client';

const emptySettings = {
    pf_enabled: true, pf_rate: '12', pf_wage_ceiling: '15000',
    esi_enabled: true, esi_rate: '0.75', esi_gross_ceiling: '21000',
    pt_enabled: true, pt_amount: '200', pt_gross_threshold: '15000',
};

export default function StatutorySettingsModal({ show, onClose, onSaved }) {
    const [settings, setSettings] = useState(emptySettings);
    const [loading, setLoading] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (!show) return;
        setError('');
        setLoading(true);
        api.get('/payroll/settings')
            .then(({ data }) => {
                const d = data.data;
                setSettings({
                    pf_enabled: !!d.pf_enabled, pf_rate: String(Number(d.pf_rate)), pf_wage_ceiling: String(Number(d.pf_wage_ceiling)),
                    esi_enabled: !!d.esi_enabled, esi_rate: String(Number(d.esi_rate)), esi_gross_ceiling: String(Number(d.esi_gross_ceiling)),
                    pt_enabled: !!d.pt_enabled, pt_amount: String(Number(d.pt_amount)), pt_gross_threshold: String(Number(d.pt_gross_threshold)),
                });
            })
            .catch(() => setError('Failed to load settings.'))
            .finally(() => setLoading(false));
    }, [show]);

    const set = (field, value) => setSettings((s) => ({ ...s, [field]: value }));

    const save = async (e) => {
        e.preventDefault();
        setSaving(true);
        setError('');
        try {
            await api.put('/payroll/settings', {
                pf_enabled: settings.pf_enabled,
                pf_rate: Number(settings.pf_rate) || 0,
                pf_wage_ceiling: Number(settings.pf_wage_ceiling) || 0,
                esi_enabled: settings.esi_enabled,
                esi_rate: Number(settings.esi_rate) || 0,
                esi_gross_ceiling: Number(settings.esi_gross_ceiling) || 0,
                pt_enabled: settings.pt_enabled,
                pt_amount: Number(settings.pt_amount) || 0,
                pt_gross_threshold: Number(settings.pt_gross_threshold) || 0,
            });
            onSaved?.();
            onClose();
        } catch (err) {
            setError(err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Save failed.');
        } finally {
            setSaving(false);
        }
    };

    return (
        <Modal show={show} onHide={onClose} centered>
            <Form onSubmit={save}>
                <Modal.Header closeButton>
                    <Modal.Title>Statutory Settings</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {error && <Alert variant="danger">{error}</Alert>}
                    {loading ? (
                        <div className="text-center py-4"><Spinner animation="border" /></div>
                    ) : (
                        <>
                            <p className="small text-muted">
                                These rates apply to all employees at payroll time. Per-employee applicability is set on
                                each salary structure.
                            </p>

                            <div className="border rounded p-3 mb-3">
                                <Form.Check
                                    type="switch"
                                    id="pf-enabled"
                                    className="fw-medium mb-2"
                                    label="Provident Fund (PF)"
                                    checked={settings.pf_enabled}
                                    onChange={(e) => set('pf_enabled', e.target.checked)}
                                />
                                <Row className="g-2">
                                    <Col>
                                        <Form.Label className="small mb-1">Employee rate (% of Basic)</Form.Label>
                                        <InputGroup><Form.Control type="number" step="0.01" min="0" value={settings.pf_rate} onChange={(e) => set('pf_rate', e.target.value)} /><InputGroup.Text>%</InputGroup.Text></InputGroup>
                                    </Col>
                                    <Col>
                                        <Form.Label className="small mb-1">Wage ceiling</Form.Label>
                                        <InputGroup><InputGroup.Text>₹</InputGroup.Text><Form.Control type="number" min="0" value={settings.pf_wage_ceiling} onChange={(e) => set('pf_wage_ceiling', e.target.value)} /></InputGroup>
                                    </Col>
                                </Row>
                            </div>

                            <div className="border rounded p-3 mb-3">
                                <Form.Check
                                    type="switch"
                                    id="esi-enabled"
                                    className="fw-medium mb-2"
                                    label="ESI"
                                    checked={settings.esi_enabled}
                                    onChange={(e) => set('esi_enabled', e.target.checked)}
                                />
                                <Row className="g-2">
                                    <Col>
                                        <Form.Label className="small mb-1">Employee rate (% of Gross)</Form.Label>
                                        <InputGroup><Form.Control type="number" step="0.01" min="0" value={settings.esi_rate} onChange={(e) => set('esi_rate', e.target.value)} /><InputGroup.Text>%</InputGroup.Text></InputGroup>
                                    </Col>
                                    <Col>
                                        <Form.Label className="small mb-1">Applicable up to gross</Form.Label>
                                        <InputGroup><InputGroup.Text>₹</InputGroup.Text><Form.Control type="number" min="0" value={settings.esi_gross_ceiling} onChange={(e) => set('esi_gross_ceiling', e.target.value)} /></InputGroup>
                                    </Col>
                                </Row>
                            </div>

                            <div className="border rounded p-3">
                                <Form.Check
                                    type="switch"
                                    id="pt-enabled"
                                    className="fw-medium mb-2"
                                    label="Professional Tax"
                                    checked={settings.pt_enabled}
                                    onChange={(e) => set('pt_enabled', e.target.checked)}
                                />
                                <Row className="g-2">
                                    <Col>
                                        <Form.Label className="small mb-1">Monthly amount</Form.Label>
                                        <InputGroup><InputGroup.Text>₹</InputGroup.Text><Form.Control type="number" min="0" value={settings.pt_amount} onChange={(e) => set('pt_amount', e.target.value)} /></InputGroup>
                                    </Col>
                                    <Col>
                                        <Form.Label className="small mb-1">Applies when gross ≥</Form.Label>
                                        <InputGroup><InputGroup.Text>₹</InputGroup.Text><Form.Control type="number" min="0" value={settings.pt_gross_threshold} onChange={(e) => set('pt_gross_threshold', e.target.value)} /></InputGroup>
                                    </Col>
                                </Row>
                            </div>
                        </>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={onClose} disabled={saving}>Cancel</Button>
                    <Button type="submit" variant="primary" disabled={saving || loading}>
                        {saving ? 'Saving...' : 'Save Settings'}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
}
