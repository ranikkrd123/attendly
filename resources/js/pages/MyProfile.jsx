import { useCallback, useEffect, useRef, useState } from 'react';
import {
    Alert,
    Button,
    Card,
    Col,
    Form,
    Modal,
    ProgressBar,
    Row,
    Spinner,
} from 'react-bootstrap';
import {
    TelephoneFill,
    Whatsapp,
    EnvelopeFill,
    CheckCircleFill,
    CloudUploadFill,
    FileEarmarkImageFill,
    FileEarmarkPdfFill,
    EyeFill,
} from 'react-bootstrap-icons';
import api from '../api/client';
import PageHeader from '../components/ui/PageHeader';
import StatusPill from '../components/ui/StatusPill';
import EmployeeAvatar from '../components/EmployeeAvatar';
import { useNotifications } from '../context/NotificationContext';
import { useAuth } from '../context/AuthContext';
import { invalidateEmployeePhoto } from '../utils/employeePhoto';
import { saveFile } from '../utils/files';
import { clock, formatDate } from '../utils/format';

function detailRows({ employee, details }) {
    const type = details.employment_type;
    const { shift } = details;

    return [
        ['Employee code', employee.employee_code],
        ['Full name', employee.name],
        ['Date of birth', details.date_of_birth && formatDate(details.date_of_birth)],
        ['Department', employee.department],
        ['Designation', employee.designation],
        ['Employment type', type && type[0].toUpperCase() + type.slice(1)],
        ['Joining date', details.joining_date && formatDate(details.joining_date)],
        ['Shift', shift && `${shift.name}, ${clock(shift.start_time)} to ${clock(shift.end_time)}`],
        ['Reporting manager', details.manager],
    ];
}

function formatBytes(bytes) {
    if (!bytes) return '0 B';
    if (bytes >= 1048576) return `${(bytes / 1048576).toFixed(1)} MB`;
    if (bytes >= 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${bytes} B`;
}

function DocSlot({ item, employeeId, employeeName, uploading, onFileSelect, onViewExisting, photoVersion }) {
    const inputRef = useRef(null);
    const isPhoto = item.key === 'profile_photo';

    return (
        <Col md={6} lg={4}>
            <Card className={`data-card h-100 ${item.complete ? 'border-success-subtle' : ''}`}>
                <Card.Body className="d-flex flex-column">
                    <div className="d-flex justify-content-between align-items-start mb-2">
                        <div className="fw-semibold small">{item.label}</div>
                        {item.complete
                            ? <StatusPill variant="green" label="Uploaded" />
                            : <StatusPill variant="amber" label="Required" />}
                    </div>

                    {isPhoto && (
                        <div className="text-center mb-2">
                            <EmployeeAvatar
                                employeeId={employeeId}
                                name={employeeName}
                                hasProfilePhoto={item.complete}
                                className="directory-avatar lg mx-auto"
                                photoVersion={photoVersion}
                            />
                        </div>
                    )}

                    {item.document && !isPhoto && (
                        <div className="small text-muted mb-2">
                            {item.document.original_name} · {item.document.human_size}
                        </div>
                    )}

                    <input
                        ref={inputRef}
                        type="file"
                        data-doc-slot={item.key}
                        className="d-none"
                        accept={isPhoto ? 'image/png,image/jpeg,image/jpg' : 'image/png,image/jpeg,image/jpg,application/pdf'}
                        onChange={(e) => {
                            const file = e.target.files?.[0];
                            if (file) onFileSelect(item.key, item.label, file);
                            e.target.value = '';
                        }}
                    />

                    <div className="d-flex gap-2 mt-auto flex-wrap">
                        {item.complete && (
                            <Button
                                variant="outline-secondary"
                                size="sm"
                                onClick={() => onViewExisting(item)}
                            >
                                <EyeFill className="me-1" size={14} /> View
                            </Button>
                        )}
                        <Button
                            variant={item.complete ? 'outline-primary' : 'primary'}
                            size="sm"
                            disabled={uploading === item.key}
                            onClick={() => inputRef.current?.click()}
                        >
                            {uploading === item.key ? (
                                <Spinner animation="border" size="sm" />
                            ) : (
                                <>
                                    {isPhoto ? <FileEarmarkImageFill className="me-1" /> : <CloudUploadFill className="me-1" />}
                                    {item.complete ? 'Replace' : 'Choose file'}
                                </>
                            )}
                        </Button>
                    </div>
                </Card.Body>
            </Card>
        </Col>
    );
}

function DocumentPreviewModal({
    show,
    pending,
    uploading,
    onConfirm,
    onCancel,
    onChooseDifferent,
}) {
    if (!pending) return null;

    const isPhoto = pending.category === 'profile_photo';

    return (
        <Modal show={show} onHide={onCancel} centered size="lg">
            <Modal.Header closeButton>
                <Modal.Title>Preview before upload</Modal.Title>
            </Modal.Header>
            <Modal.Body>
                <div className="mb-2 fw-semibold">{pending.label}</div>
                <div className="small text-muted mb-3">
                    {pending.file.name} · {formatBytes(pending.file.size)}
                </div>

                {pending.isImage ? (
                    <div className="text-center bg-light rounded p-3 mb-2">
                        <img
                            src={pending.previewUrl}
                            alt="Preview"
                            className={`border ${isPhoto ? 'rounded-circle' : 'rounded'}`}
                            style={{
                                maxWidth: '100%',
                                maxHeight: isPhoto ? 220 : 360,
                                objectFit: 'contain',
                            }}
                        />
                    </div>
                ) : (
                    <div className="text-center bg-light rounded p-4 mb-2">
                        <FileEarmarkPdfFill size={48} className="text-danger mb-2" />
                        <div className="fw-medium">{pending.file.name}</div>
                        <div className="small text-muted">PDF document — preview shown after upload</div>
                    </div>
                )}

                <Alert variant="info" className="small mb-0 py-2">
                    Please verify the document is clear and readable before confirming upload.
                </Alert>
            </Modal.Body>
            <Modal.Footer>
                <Button variant="outline-secondary" onClick={onCancel} disabled={uploading}>
                    Cancel
                </Button>
                <Button variant="outline-primary" onClick={onChooseDifferent} disabled={uploading}>
                    Choose different file
                </Button>
                <Button variant="primary" onClick={onConfirm} disabled={uploading}>
                    {uploading ? <Spinner animation="border" size="sm" /> : 'Confirm & upload'}
                </Button>
            </Modal.Footer>
        </Modal>
    );
}

export default function MyProfile() {
    const { pollNow } = useNotifications();
    const { user, refreshUser } = useAuth();
    const [profile, setProfile] = useState(null);
    const [loading, setLoading] = useState(true);
    const [alert, setAlert] = useState({ type: '', message: '' });
    const [contact, setContact] = useState({ phone: '', whatsapp_phone: '' });
    const [savingContact, setSavingContact] = useState(false);
    const [uploading, setUploading] = useState('');
    const [pendingUpload, setPendingUpload] = useState(null);
    const [viewingDoc, setViewingDoc] = useState(null);
    const [photoVersion, setPhotoVersion] = useState(0);

    const loadProfile = useCallback(async () => {
        setLoading(true);
        try {
            const { data } = await api.get('/profile/me');
            setProfile(data.data);
            setContact({
                phone: data.data.contact.phone || '',
                whatsapp_phone: data.data.contact.whatsapp_phone || '',
            });
        } catch (err) {
            setAlert({
                type: 'danger',
                message: err.response?.data?.message || 'Failed to load profile.',
            });
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { loadProfile(); }, [loadProfile]);

    const clearPendingUpload = useCallback(() => {
        setPendingUpload((prev) => {
            if (prev?.previewUrl) URL.revokeObjectURL(prev.previewUrl);
            return null;
        });
    }, []);

    useEffect(() => () => clearPendingUpload(), [clearPendingUpload]);

    const handleFileSelect = (category, label, file) => {
        clearPendingUpload();

        const isImage = file.type.startsWith('image/');
        const isPdf = file.type === 'application/pdf';
        const isPhoto = category === 'profile_photo';

        if (isPhoto && !isImage) {
            setAlert({ type: 'danger', message: 'Profile photo must be JPG or PNG.' });
            return;
        }

        if (!isImage && !isPdf) {
            setAlert({ type: 'danger', message: 'Please upload a PDF or image file (JPG/PNG).' });
            return;
        }

        const maxBytes = isPhoto ? 2 * 1024 * 1024 : 10 * 1024 * 1024;
        if (file.size > maxBytes) {
            setAlert({
                type: 'danger',
                message: isPhoto ? 'Profile photo must be under 2 MB.' : 'File must be under 10 MB.',
            });
            return;
        }

        setAlert({ type: '', message: '' });
        setPendingUpload({
            category,
            label,
            file,
            isImage,
            isPdf,
            previewUrl: isImage ? URL.createObjectURL(file) : null,
        });
    };

    const viewExistingDoc = async (item) => {
        setAlert({ type: '', message: '' });
        const path = `/profile/documents/${item.key}/download`;
        try {
            if (item.document?.is_image || item.key === 'profile_photo') {
                const { data } = await api.get(path, { responseType: 'blob' });
                setViewingDoc({
                    label: item.label,
                    previewUrl: URL.createObjectURL(data),
                    isImage: true,
                    isPhoto: item.key === 'profile_photo',
                    fileName: item.document?.original_name,
                });
            } else {
                await saveFile(path, item.document?.original_name || `${item.key}.pdf`);
            }
        } catch {
            setAlert({ type: 'danger', message: 'Failed to open document.' });
        }
    };

    const closeViewingDoc = () => {
        setViewingDoc((prev) => {
            if (prev?.previewUrl) URL.revokeObjectURL(prev.previewUrl);
            return null;
        });
    };

    const confirmUpload = async () => {
        if (!pendingUpload) return;
        const { category, file } = pendingUpload;
        setUploading(category);
        setAlert({ type: '', message: '' });
        try {
            const fd = new FormData();
            fd.append('file', file);
            const { data } = await api.post(`/profile/documents/${category}`, fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            setProfile(data.data);
            setAlert({ type: 'success', message: 'Document uploaded successfully.' });
            if (category === 'profile_photo') {
                const employeeId = data.data?.employee?.id || user?.employee?.id;
                if (employeeId) {
                    invalidateEmployeePhoto(employeeId);
                    setPhotoVersion((v) => v + 1);
                }
                refreshUser().catch(() => {});
            }
            clearPendingUpload();
            pollNow();
        } catch (err) {
            setAlert({
                type: 'danger',
                message: err.response?.data?.message
                    || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                    || 'Upload failed.',
            });
        } finally {
            setUploading('');
        }
    };

    const chooseDifferentFile = () => {
        const category = pendingUpload?.category;
        clearPendingUpload();
        window.setTimeout(() => {
            const slot = document.querySelector(`input[data-doc-slot="${category}"]`);
            slot?.click();
        }, 100);
    };

    const saveContact = async (e) => {
        e.preventDefault();
        setSavingContact(true);
        setAlert({ type: '', message: '' });
        try {
            const { data } = await api.put('/profile/contact', contact);
            setProfile(data.data);
            setAlert({ type: 'success', message: 'Contact details saved.' });
            pollNow();
        } catch (err) {
            setAlert({
                type: 'danger',
                message: err.response?.data?.message
                    || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                    || 'Save failed.',
            });
        } finally {
            setSavingContact(false);
        }
    };

    if (loading) {
        return <div className="text-center py-5"><Spinner animation="border" /></div>;
    }

    if (!profile) {
        return <Alert variant="danger">{alert.message || 'Profile not available.'}</Alert>;
    }

    const docItems = profile.items.filter((i) => i.group === 'document');
    const missingItems = profile.items.filter((i) => !i.complete);
    const hasProfilePhoto = profile.items.some((i) => i.key === 'profile_photo' && i.complete);

    return (
        <div className="employee-page">
            <PageHeader
                title="Profile"
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            <Card className="data-card mb-4">
                <Card.Body>
                    <Row className="align-items-center g-3">
                        <Col md={8}>
                            <div className="d-flex align-items-center gap-3 mb-3">
                                <EmployeeAvatar
                                    employeeId={profile.employee.id}
                                    name={profile.employee.name}
                                    hasProfilePhoto={hasProfilePhoto}
                                    className="directory-avatar lg"
                                    photoVersion={photoVersion}
                                />
                                <div>
                                    <h5 className="fw-semibold mb-0">{profile.employee.name}</h5>
                                    <div className="text-muted small">
                                        {profile.employee.employee_code}
                                        {profile.employee.department && ` · ${profile.employee.department}`}
                                    </div>
                                </div>
                            </div>
                            <div className="d-flex justify-content-between align-items-center mb-2">
                                <span className="fw-medium">Profile completion</span>
                                <span className={`fw-bold ${profile.is_complete ? 'text-success' : 'text-primary'}`}>
                                    {profile.percent}%
                                </span>
                            </div>
                            <ProgressBar
                                now={profile.percent}
                                variant={profile.is_complete ? 'success' : 'primary'}
                                style={{ height: 10 }}
                                className="rounded-pill"
                            />
                            <div className="small text-muted mt-2">
                                {profile.is_complete
                                    ? 'Your profile is 100% complete. All legal documents and contact details are on file.'
                                    : `${profile.missing_count} item(s) pending — complete your profile to activate full account access.`}
                            </div>
                        </Col>
                        <Col md={4} className="text-md-end">
                            {profile.is_complete
                                ? <StatusPill variant="green" label="100% Complete" />
                                : <StatusPill variant="amber" label={`${profile.missing_count} pending`} />}
                        </Col>
                    </Row>
                </Card.Body>
            </Card>

            {!profile.is_complete && missingItems.length > 0 && (
                <Alert variant="warning" className="mb-4">
                    <strong>Action required:</strong> Please complete the following —
                    {' '}{missingItems.map((i) => i.label).join(', ')}.
                </Alert>
            )}

            <Card className="data-card mb-4">
                <Card.Body>
                    <h2 className="h6 text-secondary mb-3">Personal and employment details</h2>
                    <dl className="detail-grid mb-0">
                        {detailRows(profile).map(([label, value]) => (
                            <div key={label}>
                                <dt>{label}</dt>
                                <dd>{value || 'Not added yet'}</dd>
                            </div>
                        ))}
                    </dl>
                    <div className="small text-muted mt-3">HR keeps these details. Contact HR if something is wrong.</div>
                </Card.Body>
            </Card>

            <Card className="data-card mb-4">
                <Card.Body>
                    <h6 className="text-secondary mb-3">Contact Details</h6>
                    <Form onSubmit={saveContact}>
                        <Row className="g-3">
                            <Col md={4}>
                                <Form.Label><EnvelopeFill className="me-1" size={14} /> Work email</Form.Label>
                                <Form.Control value={profile.contact.email} disabled readOnly />
                                <Form.Text className="text-muted">Provided by HR — cannot be changed here.</Form.Text>
                            </Col>
                            <Col md={4}>
                                <Form.Label><TelephoneFill className="me-1" size={14} /> Phone number</Form.Label>
                                <Form.Control
                                    value={contact.phone}
                                    onChange={(e) => setContact({ ...contact, phone: e.target.value })}
                                    placeholder="10-digit mobile"
                                    required
                                />
                            </Col>
                            <Col md={4}>
                                <Form.Label><Whatsapp className="me-1" size={14} /> WhatsApp number</Form.Label>
                                <Form.Control
                                    value={contact.whatsapp_phone}
                                    onChange={(e) => setContact({ ...contact, whatsapp_phone: e.target.value })}
                                    placeholder="WhatsApp number"
                                    required
                                />
                            </Col>
                            <Col xs={12}>
                                <Button type="submit" variant="primary" disabled={savingContact}>
                                    {savingContact ? 'Saving...' : 'Save contact details'}
                                </Button>
                            </Col>
                        </Row>
                    </Form>
                </Card.Body>
            </Card>

            <h6 className="text-secondary mb-3">Legal Documents &amp; Profile Photo</h6>
            <p className="small text-muted mb-3">
                Choose a file to preview it before uploading. Accepted: PDF, JPG, PNG (profile photo: JPG/PNG only, max 2 MB).
            </p>
            <Row className="g-3 mb-4">
                {docItems.map((item) => (
                    <DocSlot
                        key={item.key}
                        item={item}
                        employeeId={profile.employee.id}
                        employeeName={profile.employee.name}
                        uploading={uploading}
                        onFileSelect={handleFileSelect}
                        onViewExisting={viewExistingDoc}
                        photoVersion={photoVersion}
                    />
                ))}
            </Row>

            <DocumentPreviewModal
                show={!!pendingUpload}
                pending={pendingUpload}
                uploading={!!uploading}
                onConfirm={confirmUpload}
                onCancel={clearPendingUpload}
                onChooseDifferent={chooseDifferentFile}
            />

            <Modal show={!!viewingDoc} onHide={closeViewingDoc} centered size="lg">
                <Modal.Header closeButton>
                    <Modal.Title>{viewingDoc?.label}</Modal.Title>
                </Modal.Header>
                <Modal.Body className="text-center">
                    {viewingDoc?.previewUrl && (
                        <img
                            src={viewingDoc.previewUrl}
                            alt={viewingDoc.label}
                            className={`border ${viewingDoc.isPhoto ? 'rounded-circle' : 'rounded'}`}
                            style={{
                                maxWidth: '100%',
                                maxHeight: 420,
                                objectFit: 'contain',
                            }}
                        />
                    )}
                    {viewingDoc?.fileName && (
                        <div className="small text-muted mt-2">{viewingDoc.fileName}</div>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={closeViewingDoc}>Close</Button>
                </Modal.Footer>
            </Modal>

            <Card className="data-card">
                <Card.Body>
                    <h6 className="text-secondary mb-3">Checklist</h6>
                    <Row className="g-2">
                        {profile.items.map((item) => (
                            <Col md={6} key={item.key}>
                                <div className="d-flex align-items-center gap-2 small py-1">
                                    <CheckCircleFill
                                        size={16}
                                        className={item.complete ? 'text-success' : 'text-muted'}
                                    />
                                    <span className={item.complete ? '' : 'text-muted'}>{item.label}</span>
                                </div>
                            </Col>
                        ))}
                    </Row>
                </Card.Body>
            </Card>
        </div>
    );
}
