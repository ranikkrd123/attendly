import { useCallback, useEffect, useState } from 'react';
import { Alert, Button, Card, Col, Row, Spinner } from 'react-bootstrap';
import { FileEarmarkTextFill, FileEarmarkArrowDown, Folder2Open } from 'react-bootstrap-icons';
import api from '../api/client';
import PageHeader from '../components/ui/PageHeader';
import { openFile, saveFile } from '../utils/files';
import StatusPill from '../components/ui/StatusPill';

const CATEGORY_LABELS = {
    offer_letter: 'Offer Letter',
    appointment_letter: 'Appointment Letter',
    id_proof: 'ID Proof',
    address_proof: 'Address Proof',
    resume: 'Resume / CV',
    certificate: 'Certificate',
    experience_letter: 'Experience Letter',
    relieving_letter: 'Relieving Letter',
    contract: 'Contract / Agreement',
    other: 'Other',
};

// Safe to show in a browser tab. Everything else is downloaded.
const PREVIEWABLE = ['application/pdf', 'image/png', 'image/jpeg', 'image/gif'];

const CATEGORY_VARIANT = {
    offer_letter: 'blue',
    appointment_letter: 'blue',
    id_proof: 'amber',
    address_proof: 'amber',
    resume: 'gray',
    certificate: 'green',
    experience_letter: 'blue',
    relieving_letter: 'blue',
    contract: 'purple',
    other: 'gray',
};

function fmtDate(d) {
    if (!d) return '—';
    return new Date(d).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

export default function MyDocuments() {
    const [items, setItems] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [downloading, setDownloading] = useState(null);

    const loadItems = useCallback(async () => {
        setLoading(true);
        setError('');
        try {
            const { data } = await api.get('/documents/my');
            setItems(data.data);
        } catch {
            setError('Failed to load your documents.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { loadItems(); }, [loadItems]);

    const getDocument = async (doc, preview) => {
        setDownloading(doc.id);
        setError('');
        try {
            await (preview ? openFile : saveFile)(`/documents/${doc.id}/download`, doc.original_name);
        } catch {
            setError('The document could not be opened. Please try again.');
        } finally {
            setDownloading(null);
        }
    };

    return (
        <div className="employee-page">
            <PageHeader
                title="Documents"
            />

            {error && <Alert variant="danger">{error}</Alert>}

            {loading ? (
                <div className="text-center py-5"><Spinner animation="border" /></div>
            ) : items.length === 0 ? (
                <Card className="data-card">
                    <Card.Body className="text-center py-5">
                        <Folder2Open size={40} className="text-muted mb-3" />
                        <h6 className="fw-semibold">No documents yet</h6>
                        <p className="text-muted small mb-0">
                            HR-uploaded documents shared with you will appear here.
                        </p>
                    </Card.Body>
                </Card>
            ) : (
                <Row className="g-3">
                    {items.map((item) => (
                        <Col md={6} lg={4} key={item.id}>
                            <Card className="data-card h-100">
                                <Card.Body className="d-flex flex-column">
                                    <div className="d-flex justify-content-between align-items-start mb-2">
                                        <span className="directory-avatar"><FileEarmarkTextFill size={18} /></span>
                                        <StatusPill
                                            variant={CATEGORY_VARIANT[item.category] || 'gray'}
                                            label={CATEGORY_LABELS[item.category] || item.category}
                                        />
                                    </div>
                                    <h6 className="fw-semibold mb-1">{item.title}</h6>
                                    <div className="small text-muted mb-2">{item.original_name}</div>
                                    {item.description && (
                                        <div className="small text-muted mb-2">{item.description}</div>
                                    )}
                                    {item.expiry_date && (
                                        <div className="small mb-2">
                                            Expires {fmtDate(item.expiry_date)}
                                            {item.is_expired && (
                                                <span className="ms-1"><StatusPill variant="red" label="Expired" /></span>
                                            )}
                                            {!item.is_expired && item.is_expiring_soon && (
                                                <span className="ms-1"><StatusPill variant="amber" label="Expiring soon" /></span>
                                            )}
                                        </div>
                                    )}
                                    <div className="small text-muted mt-auto pt-2 border-top">
                                        Uploaded {fmtDate(item.created_at)} · {item.human_size}
                                    </div>
                                    <div className="action-row mt-3">
                                    {PREVIEWABLE.includes(item.mime_type) && (
                                        <Button size="sm" disabled={downloading === item.id} onClick={() => getDocument(item, true)}>View</Button>
                                    )}
                                    <Button
                                        variant="outline-primary"
                                        size="sm"
                                        disabled={downloading === item.id}
                                        onClick={() => getDocument(item, false)}
                                    >
                                        {downloading === item.id ? (
                                            <Spinner animation="border" size="sm" />
                                        ) : (
                                            <>
                                                <FileEarmarkArrowDown className="me-1" size={14} />
                                                Download
                                            </>
                                        )}
                                    </Button>
                                    </div>
                                </Card.Body>
                            </Card>
                        </Col>
                    ))}
                </Row>
            )}
        </div>
    );
}
