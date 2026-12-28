import { useCallback, useEffect, useState } from 'react';
import { Alert, Card, Col, Row, Spinner } from 'react-bootstrap';
import { LaptopFill, BoxSeamFill } from 'react-bootstrap-icons';
import api from '../api/client';
import PageHeader from '../components/ui/PageHeader';
import StatusPill from '../components/ui/StatusPill';

const STATUS_VARIANT = { available: 'green', assigned: 'blue', maintenance: 'amber', retired: 'gray' };

const CATEGORY_LABELS = {
    laptop: 'Laptop', desktop: 'Desktop', monitor: 'Monitor', mobile: 'Mobile',
    tablet: 'Tablet', accessory: 'Accessory', furniture: 'Furniture', vehicle: 'Vehicle', other: 'Other',
};

function fmtDate(d) {
    if (!d) return '—';
    return new Date(d).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

export default function MyAssets() {
    const [items, setItems] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    const loadItems = useCallback(async () => {
        setLoading(true);
        setError('');
        try {
            const { data } = await api.get('/assets/my');
            setItems(data.data);
        } catch {
            setError('Failed to load your assigned assets.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { loadItems(); }, [loadItems]);

    return (
        <div>
            <PageHeader
                title="My Assets"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'My Assets' }]}
            />

            {error && <Alert variant="danger">{error}</Alert>}

            {loading ? (
                <div className="text-center py-5"><Spinner animation="border" /></div>
            ) : items.length === 0 ? (
                <Card className="data-card">
                    <Card.Body className="text-center py-5">
                        <BoxSeamFill size={40} className="text-muted mb-3" />
                        <h6 className="fw-semibold">No assets assigned</h6>
                        <p className="text-muted small mb-0">Company-issued equipment assigned to you will appear here.</p>
                    </Card.Body>
                </Card>
            ) : (
                <Row className="g-3">
                    {items.map((item) => (
                        <Col md={6} lg={4} key={item.assignment_id}>
                            <Card className="data-card h-100">
                                <Card.Body>
                                    <div className="d-flex justify-content-between align-items-start mb-2">
                                        <span className="directory-avatar"><LaptopFill size={18} /></span>
                                        <StatusPill variant={STATUS_VARIANT[item.status] || 'blue'} label="Assigned" />
                                    </div>
                                    <h6 className="fw-semibold mb-0">{item.name}</h6>
                                    <div className="small text-muted mb-2">{item.asset_tag}</div>
                                    <div className="small">{CATEGORY_LABELS[item.category] || item.category}</div>
                                    <div className="small text-muted">{[item.brand, item.model].filter(Boolean).join(' ') || '—'}</div>
                                    {item.serial_number && (
                                        <div className="small text-muted mt-1">S/N: {item.serial_number}</div>
                                    )}
                                    <div className="small text-muted mt-2 pt-2 border-top">
                                        Assigned {fmtDate(item.assigned_at)}
                                    </div>
                                    {item.assign_notes && (
                                        <div className="small text-muted mt-1">{item.assign_notes}</div>
                                    )}
                                </Card.Body>
                            </Card>
                        </Col>
                    ))}
                </Row>
            )}
        </div>
    );
}
