import { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Badge, Button, Card, Col, Row, Spinner, Table } from 'react-bootstrap';
import api from '../../api/client';

export default function AttendanceImport() {
    const fileRef = useRef(null);
    const [file, setFile] = useState(null);
    const [preview, setPreview] = useState(null);
    const [importId, setImportId] = useState(null);
    const [uploading, setUploading] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const [alert, setAlert] = useState({ type: '', message: '' });
    const [imports, setImports] = useState([]);

    const loadImports = useCallback(async () => {
        try {
            const { data } = await api.get('/attendance/imports');
            setImports(data.data);
        } catch {
            // ignore
        }
    }, []);

    useEffect(() => {
        loadImports();
    }, [loadImports]);

    const resetSelection = () => {
        setFile(null);
        setPreview(null);
        setImportId(null);
        if (fileRef.current) fileRef.current.value = '';
    };

    const handleUpload = async () => {
        if (!file) return;
        setUploading(true);
        setAlert({ type: '', message: '' });
        setPreview(null);

        const formData = new FormData();
        formData.append('file', file);

        try {
            const { data } = await api.post('/attendance/imports/preview', formData, {
                headers: { 'Content-Type': undefined },
            });
            setPreview(data.preview);
            setImportId(data.import_id);
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Failed to read file.' });
        } finally {
            setUploading(false);
        }
    };

    const handleConfirm = async () => {
        if (!importId) return;
        setConfirming(true);
        setAlert({ type: '', message: '' });
        try {
            const { data } = await api.post(`/attendance/imports/${importId}/confirm`);
            const s = data.summary;
            setAlert({
                type: 'success',
                message: `Imported ${s.imported} punches. ${s.duplicates} duplicates skipped, ${s.skipped_unmatched} unmatched records ignored.`,
            });
            resetSelection();
            loadImports();
        } catch (err) {
            setAlert({ type: 'danger', message: err.response?.data?.message || 'Import failed.' });
        } finally {
            setConfirming(false);
        }
    };

    return (
        <div>
            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            <Card className="border-0 shadow-sm mb-4">
                <Card.Body>
                    <Row className="align-items-end g-3">
                        <Col md={8}>
                            <label className="form-label">Attendance file (.dat)</label>
                            <input
                                ref={fileRef}
                                type="file"
                                accept=".dat,.txt"
                                className="form-control"
                                onChange={(e) => {
                                    setFile(e.target.files[0] || null);
                                    setPreview(null);
                                    setImportId(null);
                                }}
                            />
                        </Col>
                        <Col md={4} className="d-flex gap-2">
                            <Button variant="primary" onClick={handleUpload} disabled={!file || uploading}>
                                {uploading ? (<><Spinner size="sm" className="me-2" />Reading...</>) : 'Preview'}
                            </Button>
                            {(file || preview) && (
                                <Button variant="outline-secondary" onClick={resetSelection}>Clear</Button>
                            )}
                        </Col>
                    </Row>
                </Card.Body>
            </Card>

            {preview && (
                <Card className="border-0 shadow-sm mb-4">
                    <Card.Header className="bg-white">
                        <strong>Import Preview</strong> — {preview.filename}
                    </Card.Header>
                    <Card.Body>
                        <Row className="g-3 mb-3">
                            <Col md={3}><StatBox label="Total records" value={preview.total_records} /></Col>
                            <Col md={3}><StatBox label="Matched employees" value={preview.matched_employees} variant="success" /></Col>
                            <Col md={3}><StatBox label="Already imported" value={preview.already_imported} variant="warning" /></Col>
                            <Col md={3}><StatBox label="Unmatched records" value={preview.unmatched_records} variant="danger" /></Col>
                        </Row>

                        <p className="mb-2">
                            <strong>Date range:</strong> {preview.date_from} → {preview.date_to}
                            {preview.device_serial && (
                                <span className="ms-3"><strong>Device:</strong> {preview.device_serial}</span>
                            )}
                        </p>

                        {preview.unmatched_machine_ids.length > 0 && (
                            <Alert variant="warning" className="py-2">
                                <strong>Unmatched machine IDs:</strong> {preview.unmatched_machine_ids.join(', ')}.
                                These records will be skipped.
                            </Alert>
                        )}

                        <Table responsive size="sm" hover className="mb-3">
                            <thead className="table-light">
                                <tr><th>Code</th><th>Employee</th><th className="text-end">Punches in file</th></tr>
                            </thead>
                            <tbody>
                                {preview.matched_summary.map((row) => (
                                    <tr key={row.employee_code}>
                                        <td>{row.employee_code}</td>
                                        <td>{row.name}</td>
                                        <td className="text-end">{row.punches}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>

                        <div className="d-flex gap-2">
                            <Button variant="success" onClick={handleConfirm} disabled={confirming}>
                                {confirming ? (<><Spinner size="sm" className="me-2" />Importing...</>) : 'Confirm Import'}
                            </Button>
                            <Button variant="outline-secondary" onClick={resetSelection} disabled={confirming}>Cancel</Button>
                        </div>
                    </Card.Body>
                </Card>
            )}

            <Card className="border-0 shadow-sm">
                <Card.Header className="bg-white"><strong>Recent Imports</strong></Card.Header>
                <Card.Body className="p-0">
                    {imports.length === 0 ? (
                        <p className="text-muted text-center py-4 mb-0">No imports yet.</p>
                    ) : (
                        <Table responsive hover className="mb-0 align-middle">
                            <thead className="table-light">
                                <tr>
                                    <th>File</th><th>Device</th><th>Total</th><th>Imported</th>
                                    <th>Duplicates</th><th>Status</th><th>By</th><th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                {imports.map((imp) => (
                                    <tr key={imp.id}>
                                        <td className="fw-medium">{imp.filename}</td>
                                        <td>{imp.device_serial || '—'}</td>
                                        <td>{imp.total_records}</td>
                                        <td>{imp.imported_records}</td>
                                        <td>{imp.duplicate_records}</td>
                                        <td>
                                            <Badge bg={imp.status === 'completed' ? 'success' : imp.status === 'preview' ? 'secondary' : 'danger'}>
                                                {imp.status}
                                            </Badge>
                                        </td>
                                        <td>{imp.imported_by?.name || '—'}</td>
                                        <td>{new Date(imp.created_at).toLocaleString()}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                    )}
                </Card.Body>
            </Card>
        </div>
    );
}

function StatBox({ label, value, variant = 'primary' }) {
    return (
        <div className={`border rounded p-3 text-center border-${variant}`}>
            <div className={`fs-4 fw-bold text-${variant}`}>{value}</div>
            <div className="text-muted small">{label}</div>
        </div>
    );
}
