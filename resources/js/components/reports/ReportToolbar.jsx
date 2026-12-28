import { useCallback, useEffect, useState } from 'react';
import { Alert, Button, Card, Dropdown, Form, Modal } from 'react-bootstrap';
import { BookmarkFill, FileEarmarkExcel, FileEarmarkPdf, Trash } from 'react-bootstrap-icons';
import api from '../../api/client';
import { useAuth } from '../../context/AuthContext';

export default function ReportToolbar({
    reportType,
    filters,
    onApplyPreset,
    onExportExcel,
    onExportPdf,
    canExport = true,
    exportingExcel = false,
    exportingPdf = false,
    children,
}) {
    const { can } = useAuth();
    const [saved, setSaved] = useState([]);
    const [showSave, setShowSave] = useState(false);
    const [saveName, setSaveName] = useState('');
    const [saving, setSaving] = useState(false);
    const [alert, setAlert] = useState({ type: '', message: '' });

    const loadSaved = useCallback(async () => {
        try {
            const { data } = await api.get('/reports/saved', { params: { report_type: reportType } });
            setSaved(data.data);
        } catch {
            // ignore
        }
    }, [reportType]);

    useEffect(() => { loadSaved(); }, [loadSaved]);

    const handleSave = async (e) => {
        e.preventDefault();
        if (!saveName.trim()) return;
        setSaving(true);
        setAlert({ type: '', message: '' });
        try {
            await api.post('/reports/saved', {
                name: saveName.trim(),
                report_type: reportType,
                filters,
            });
            setShowSave(false);
            setSaveName('');
            setAlert({ type: 'success', message: 'Report preset saved.' });
            loadSaved();
        } catch (err) {
            const msg = err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Failed to save preset.';
            setAlert({ type: 'danger', message: msg });
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async (id) => {
        try {
            await api.delete(`/reports/saved/${id}`);
            loadSaved();
        } catch {
            setAlert({ type: 'danger', message: 'Failed to delete preset.' });
        }
    };

    return (
        <>
            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })} className="mb-3">
                    {alert.message}
                </Alert>
            )}

            <Card className="filter-card mb-3">
                <Card.Body className="d-flex flex-wrap align-items-end gap-3">
                    {children}

                    <div className="ms-auto d-flex flex-wrap gap-2 align-items-center">
                        <Dropdown align="end">
                            <Dropdown.Toggle variant="light" className="border" size="sm">
                                <BookmarkFill className="me-1" size={14} /> Saved Presets
                            </Dropdown.Toggle>
                            <Dropdown.Menu style={{ minWidth: 240 }}>
                                {saved.length === 0 ? (
                                    <Dropdown.Item disabled>No saved presets</Dropdown.Item>
                                ) : (
                                    saved.map((item) => (
                                        <div key={item.id} className="d-flex align-items-center px-2">
                                            <Dropdown.Item
                                                className="flex-grow-1"
                                                onClick={() => onApplyPreset(item.filters)}
                                            >
                                                {item.name}
                                            </Dropdown.Item>
                                            <Button
                                                variant="link"
                                                className="text-danger p-1"
                                                title="Delete preset"
                                                onClick={() => handleDelete(item.id)}
                                            >
                                                <Trash size={13} />
                                            </Button>
                                        </div>
                                    ))
                                )}
                                <Dropdown.Divider />
                                <Dropdown.Item onClick={() => setShowSave(true)}>Save current filters…</Dropdown.Item>
                            </Dropdown.Menu>
                        </Dropdown>

                        {can('reports.export') && (
                            <>
                                <Button
                                    variant="light"
                                    className="border btn-sm"
                                    onClick={onExportExcel}
                                    disabled={!canExport || exportingExcel}
                                >
                                    <FileEarmarkExcel className="me-1" size={14} />
                                    {exportingExcel ? 'Exporting…' : 'Excel'}
                                </Button>
                                <Button
                                    variant="primary"
                                    className="btn-sm"
                                    onClick={onExportPdf}
                                    disabled={!canExport || exportingPdf}
                                >
                                    <FileEarmarkPdf className="me-1" size={14} />
                                    {exportingPdf ? 'Exporting…' : 'PDF'}
                                </Button>
                            </>
                        )}
                    </div>
                </Card.Body>
            </Card>

            <Modal show={showSave} onHide={() => setShowSave(false)} centered>
                <Form onSubmit={handleSave}>
                    <Modal.Header closeButton>
                        <Modal.Title>Save Report Preset</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <Form.Group>
                            <Form.Label>Preset name</Form.Label>
                            <Form.Control
                                value={saveName}
                                onChange={(e) => setSaveName(e.target.value)}
                                placeholder="e.g. July 2026 — Web Dev"
                                required
                                autoFocus
                            />
                            <Form.Text className="text-muted">
                                Saves current filters for quick access later.
                            </Form.Text>
                        </Form.Group>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowSave(false)} disabled={saving}>Cancel</Button>
                        <Button type="submit" variant="primary" disabled={saving}>
                            {saving ? 'Saving…' : 'Save Preset'}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>
        </>
    );
}
