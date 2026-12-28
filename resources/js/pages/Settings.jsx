import { useCallback, useEffect, useState } from 'react';
import {
    Alert,
    Button,
    Card,
    Col,
    Form,
    Nav,
    Row,
    Spinner,
} from 'react-bootstrap';
import {
    BuildingFill,
    Globe2,
    CalendarWeekFill,
    EnvelopeFill,
    PaletteFill,
} from 'react-bootstrap-icons';
import api from '../api/client';
import PageHeader from '../components/ui/PageHeader';

const DAY_LABELS = {
    mon: 'Monday',
    tue: 'Tuesday',
    wed: 'Wednesday',
    thu: 'Thursday',
    fri: 'Friday',
    sat: 'Saturday',
    sun: 'Sunday',
};

const emptyForm = {
    company_name: '',
    legal_name: '',
    registration_number: '',
    address: '',
    city: '',
    state: '',
    pincode: '',
    phone: '',
    email: '',
    website: '',
    timezone: 'Asia/Kolkata',
    currency: 'INR',
    currency_symbol: '₹',
    date_format: 'd-m-Y',
    working_days: ['mon', 'tue', 'wed', 'thu', 'fri'],
    smtp_host: '',
    smtp_port: '',
    smtp_username: '',
    smtp_password: '',
    smtp_encryption: '',
    mail_from_address: '',
    mail_from_name: '',
    app_display_name: '',
    primary_color: '#2563eb',
    logo_url: '',
};

function settingsToForm(data) {
    return {
        company_name: data.company_name || '',
        legal_name: data.legal_name || '',
        registration_number: data.registration_number || '',
        address: data.address || '',
        city: data.city || '',
        state: data.state || '',
        pincode: data.pincode || '',
        phone: data.phone || '',
        email: data.email || '',
        website: data.website || '',
        timezone: data.timezone || 'Asia/Kolkata',
        currency: data.currency || 'INR',
        currency_symbol: data.currency_symbol || '₹',
        date_format: data.date_format || 'd-m-Y',
        working_days: data.working_days || ['mon', 'tue', 'wed', 'thu', 'fri'],
        smtp_host: data.smtp_host || '',
        smtp_port: data.smtp_port || '',
        smtp_username: data.smtp_username || '',
        smtp_password: '',
        smtp_encryption: data.smtp_encryption || '',
        mail_from_address: data.mail_from_address || '',
        mail_from_name: data.mail_from_name || '',
        app_display_name: data.app_display_name || '',
        primary_color: data.primary_color || '#2563eb',
        logo_url: data.logo_url || '',
    };
}

export default function Settings() {
    const [tab, setTab] = useState('company');
    const [form, setForm] = useState(emptyForm);
    const [hasSmtpPassword, setHasSmtpPassword] = useState(false);
    const [options, setOptions] = useState({ timezones: [], currencies: [], date_formats: [] });
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [alert, setAlert] = useState({ type: '', message: '' });

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const [settingsRes, optionsRes] = await Promise.all([
                api.get('/settings'),
                api.get('/settings/options'),
            ]);
            setForm(settingsToForm(settingsRes.data.data));
            setHasSmtpPassword(settingsRes.data.data.has_smtp_password);
            setOptions(optionsRes.data);
        } catch {
            setAlert({ type: 'danger', message: 'Failed to load settings.' });
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { load(); }, [load]);

    const set = (field, value) => setForm((f) => ({ ...f, [field]: value }));

    const toggleWorkingDay = (day) => {
        setForm((f) => {
            const days = f.working_days.includes(day)
                ? f.working_days.filter((d) => d !== day)
                : [...f.working_days, day];
            return { ...f, working_days: days.length ? days : f.working_days };
        });
    };

    const handleCurrencyChange = (code) => {
        const match = options.currencies.find((c) => c.code === code);
        setForm((f) => ({
            ...f,
            currency: code,
            currency_symbol: match?.symbol || f.currency_symbol,
        }));
    };

    const save = async (payload) => {
        setSaving(true);
        setAlert({ type: '', message: '' });
        try {
            const { data } = await api.put('/settings', payload);
            setForm(settingsToForm(data.data));
            setHasSmtpPassword(data.data.has_smtp_password);
            setAlert({ type: 'success', message: data.message || 'Settings saved.' });
        } catch (err) {
            const msg = err.response?.data?.message
                || Object.values(err.response?.data?.errors || {}).flat().join(' ')
                || 'Save failed.';
            setAlert({ type: 'danger', message: msg });
        } finally {
            setSaving(false);
        }
    };

    const saveCompany = (e) => {
        e.preventDefault();
        save({
            company_name: form.company_name,
            legal_name: form.legal_name,
            registration_number: form.registration_number,
            address: form.address,
            city: form.city,
            state: form.state,
            pincode: form.pincode,
            phone: form.phone,
            email: form.email,
            website: form.website,
        });
    };

    const saveRegional = (e) => {
        e.preventDefault();
        save({
            timezone: form.timezone,
            currency: form.currency,
            currency_symbol: form.currency_symbol,
            date_format: form.date_format,
            working_days: form.working_days,
        });
    };

    const saveEmail = (e) => {
        e.preventDefault();
        const payload = {
            smtp_host: form.smtp_host,
            smtp_port: form.smtp_port ? Number(form.smtp_port) : null,
            smtp_username: form.smtp_username,
            smtp_encryption: form.smtp_encryption,
            mail_from_address: form.mail_from_address,
            mail_from_name: form.mail_from_name,
        };
        if (form.smtp_password) payload.smtp_password = form.smtp_password;
        save(payload);
    };

    const saveBranding = (e) => {
        e.preventDefault();
        save({
            app_display_name: form.app_display_name,
            primary_color: form.primary_color,
            logo_url: form.logo_url,
        });
    };

    if (loading) {
        return <div className="text-center py-5"><Spinner animation="border" /></div>;
    }

    return (
        <div>
            <PageHeader
                title="System Settings"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Settings' }]}
            />

            {alert.message && (
                <Alert variant={alert.type} dismissible onClose={() => setAlert({ type: '', message: '' })}>
                    {alert.message}
                </Alert>
            )}

            <Row className="g-4">
                <Col lg={3}>
                    <Card className="h-100">
                        <Card.Body className="p-2">
                            <Nav variant="pills" className="flex-column settings-nav">
                                <Nav.Item>
                                    <Nav.Link active={tab === 'company'} onClick={() => setTab('company')}>
                                        <BuildingFill className="me-2" size={16} /> Company
                                    </Nav.Link>
                                </Nav.Item>
                                <Nav.Item>
                                    <Nav.Link active={tab === 'regional'} onClick={() => setTab('regional')}>
                                        <Globe2 className="me-2" size={16} /> Regional & Work Week
                                    </Nav.Link>
                                </Nav.Item>
                                <Nav.Item>
                                    <Nav.Link active={tab === 'email'} onClick={() => setTab('email')}>
                                        <EnvelopeFill className="me-2" size={16} /> Email (SMTP)
                                    </Nav.Link>
                                </Nav.Item>
                                <Nav.Item>
                                    <Nav.Link active={tab === 'branding'} onClick={() => setTab('branding')}>
                                        <PaletteFill className="me-2" size={16} /> Branding
                                    </Nav.Link>
                                </Nav.Item>
                            </Nav>
                        </Card.Body>
                    </Card>
                </Col>

                <Col lg={9}>
                    {tab === 'company' && (
                        <Card>
                            <Card.Body>
                                <h6 className="hrms-card-title mb-3">Company Profile</h6>
                                <Form onSubmit={saveCompany}>
                                    <Row className="g-3">
                                        <Col md={6}>
                                            <Form.Label>Company Name</Form.Label>
                                            <Form.Control value={form.company_name} onChange={(e) => set('company_name', e.target.value)} required />
                                        </Col>
                                        <Col md={6}>
                                            <Form.Label>Legal Name</Form.Label>
                                            <Form.Control value={form.legal_name} onChange={(e) => set('legal_name', e.target.value)} />
                                        </Col>
                                        <Col md={6}>
                                            <Form.Label>Registration / GST Number</Form.Label>
                                            <Form.Control value={form.registration_number} onChange={(e) => set('registration_number', e.target.value)} />
                                        </Col>
                                        <Col md={6}>
                                            <Form.Label>Phone</Form.Label>
                                            <Form.Control value={form.phone} onChange={(e) => set('phone', e.target.value)} />
                                        </Col>
                                        <Col md={12}>
                                            <Form.Label>Address</Form.Label>
                                            <Form.Control as="textarea" rows={2} value={form.address} onChange={(e) => set('address', e.target.value)} />
                                        </Col>
                                        <Col md={4}>
                                            <Form.Label>City</Form.Label>
                                            <Form.Control value={form.city} onChange={(e) => set('city', e.target.value)} />
                                        </Col>
                                        <Col md={4}>
                                            <Form.Label>State</Form.Label>
                                            <Form.Control value={form.state} onChange={(e) => set('state', e.target.value)} />
                                        </Col>
                                        <Col md={4}>
                                            <Form.Label>Pincode</Form.Label>
                                            <Form.Control value={form.pincode} onChange={(e) => set('pincode', e.target.value)} />
                                        </Col>
                                        <Col md={6}>
                                            <Form.Label>Company Email</Form.Label>
                                            <Form.Control type="email" value={form.email} onChange={(e) => set('email', e.target.value)} />
                                        </Col>
                                        <Col md={6}>
                                            <Form.Label>Website</Form.Label>
                                            <Form.Control value={form.website} onChange={(e) => set('website', e.target.value)} placeholder="https://" />
                                        </Col>
                                    </Row>
                                    <div className="mt-4">
                                        <Button type="submit" variant="primary" disabled={saving}>
                                            {saving ? 'Saving…' : 'Save Company Profile'}
                                        </Button>
                                    </div>
                                </Form>
                            </Card.Body>
                        </Card>
                    )}

                    {tab === 'regional' && (
                        <Card>
                            <Card.Body>
                                <h6 className="hrms-card-title mb-3">Regional Settings</h6>
                                <Form onSubmit={saveRegional}>
                                    <Row className="g-3">
                                        <Col md={4}>
                                            <Form.Label>Timezone</Form.Label>
                                            <Form.Select value={form.timezone} onChange={(e) => set('timezone', e.target.value)}>
                                                {options.timezones.map((tz) => <option key={tz} value={tz}>{tz}</option>)}
                                            </Form.Select>
                                        </Col>
                                        <Col md={4}>
                                            <Form.Label>Currency</Form.Label>
                                            <Form.Select value={form.currency} onChange={(e) => handleCurrencyChange(e.target.value)}>
                                                {options.currencies.map((c) => (
                                                    <option key={c.code} value={c.code}>{c.label}</option>
                                                ))}
                                            </Form.Select>
                                        </Col>
                                        <Col md={4}>
                                            <Form.Label>Currency Symbol</Form.Label>
                                            <Form.Control value={form.currency_symbol} onChange={(e) => set('currency_symbol', e.target.value)} />
                                        </Col>
                                        <Col md={6}>
                                            <Form.Label>Date Format</Form.Label>
                                            <Form.Select value={form.date_format} onChange={(e) => set('date_format', e.target.value)}>
                                                {options.date_formats.map((df) => (
                                                    <option key={df.value} value={df.value}>{df.label}</option>
                                                ))}
                                            </Form.Select>
                                        </Col>
                                    </Row>

                                    <hr className="my-4" />
                                    <h6 className="hrms-card-title mb-3">
                                        <CalendarWeekFill className="me-2" size={16} /> Working Days
                                    </h6>
                                    <p className="text-muted small">Select which days count as standard working days for your organization.</p>
                                    <div className="d-flex flex-wrap gap-2 mb-3">
                                        {Object.entries(DAY_LABELS).map(([key, label]) => (
                                            <Form.Check
                                                key={key}
                                                type="checkbox"
                                                id={`day-${key}`}
                                                label={label}
                                                checked={form.working_days.includes(key)}
                                                onChange={() => toggleWorkingDay(key)}
                                                className="working-day-check"
                                            />
                                        ))}
                                    </div>

                                    <Button type="submit" variant="primary" disabled={saving || form.working_days.length === 0}>
                                        {saving ? 'Saving…' : 'Save Regional Settings'}
                                    </Button>
                                </Form>
                            </Card.Body>
                        </Card>
                    )}

                    {tab === 'email' && (
                        <Card>
                            <Card.Body>
                                <h6 className="hrms-card-title mb-1">Email (SMTP)</h6>
                                <p className="text-muted small mb-3">
                                    For reference only. Password resets and notifications are sent with the MAIL_ settings in the server&apos;s .env file, not these.
                                    {hasSmtpPassword && ' Leave password blank to keep the existing one.'}
                                </p>
                                <Form onSubmit={saveEmail}>
                                    <Row className="g-3">
                                        <Col md={8}>
                                            <Form.Label>SMTP Host</Form.Label>
                                            <Form.Control value={form.smtp_host} onChange={(e) => set('smtp_host', e.target.value)} placeholder="smtp.gmail.com" />
                                        </Col>
                                        <Col md={4}>
                                            <Form.Label>Port</Form.Label>
                                            <Form.Control type="number" value={form.smtp_port} onChange={(e) => set('smtp_port', e.target.value)} placeholder="587" />
                                        </Col>
                                        <Col md={6}>
                                            <Form.Label>Username</Form.Label>
                                            <Form.Control value={form.smtp_username} onChange={(e) => set('smtp_username', e.target.value)} />
                                        </Col>
                                        <Col md={6}>
                                            <Form.Label>Password</Form.Label>
                                            <Form.Control
                                                type="password"
                                                value={form.smtp_password}
                                                onChange={(e) => set('smtp_password', e.target.value)}
                                                placeholder={hasSmtpPassword ? '••••••••' : 'Enter SMTP password'}
                                            />
                                        </Col>
                                        <Col md={4}>
                                            <Form.Label>Encryption</Form.Label>
                                            <Form.Select value={form.smtp_encryption} onChange={(e) => set('smtp_encryption', e.target.value)}>
                                                <option value="">None</option>
                                                <option value="tls">TLS</option>
                                                <option value="ssl">SSL</option>
                                            </Form.Select>
                                        </Col>
                                        <Col md={4}>
                                            <Form.Label>From Email</Form.Label>
                                            <Form.Control type="email" value={form.mail_from_address} onChange={(e) => set('mail_from_address', e.target.value)} />
                                        </Col>
                                        <Col md={4}>
                                            <Form.Label>From Name</Form.Label>
                                            <Form.Control value={form.mail_from_name} onChange={(e) => set('mail_from_name', e.target.value)} />
                                        </Col>
                                    </Row>
                                    <div className="mt-4">
                                        <Button type="submit" variant="primary" disabled={saving}>
                                            {saving ? 'Saving…' : 'Save Email Settings'}
                                        </Button>
                                    </div>
                                </Form>
                            </Card.Body>
                        </Card>
                    )}

                    {tab === 'branding' && (
                        <Card>
                            <Card.Body>
                                <h6 className="hrms-card-title mb-3">Branding</h6>
                                <Form onSubmit={saveBranding}>
                                    <Row className="g-3">
                                        <Col md={6}>
                                            <Form.Label>App Display Name</Form.Label>
                                            <Form.Control value={form.app_display_name} onChange={(e) => set('app_display_name', e.target.value)} required />
                                            <Form.Text className="text-muted">Shown in sidebar, login, payslips, and reports.</Form.Text>
                                        </Col>
                                        <Col md={6}>
                                            <Form.Label>Primary Color</Form.Label>
                                            <div className="d-flex gap-2 align-items-center">
                                                <Form.Control type="color" value={form.primary_color} onChange={(e) => set('primary_color', e.target.value)} style={{ width: 56, padding: 4 }} />
                                                <Form.Control value={form.primary_color} onChange={(e) => set('primary_color', e.target.value)} pattern="^#[0-9A-Fa-f]{6}$" />
                                            </div>
                                        </Col>
                                        <Col md={12}>
                                            <Form.Label>Logo URL</Form.Label>
                                            <Form.Control value={form.logo_url} onChange={(e) => set('logo_url', e.target.value)} placeholder="https://example.com/logo.png" />
                                            <Form.Text className="text-muted">Optional. Full URL to your company logo image.</Form.Text>
                                        </Col>
                                        <Col md={12}>
                                            <div className="settings-brand-preview p-3 rounded" style={{ borderLeft: `4px solid ${form.primary_color}` }}>
                                                <div className="d-flex align-items-center gap-2">
                                                    {form.logo_url && (
                                                        <img src={form.logo_url} alt="Logo preview" style={{ height: 36 }} onError={(e) => { e.target.style.display = 'none'; }} />
                                                    )}
                                                    <span className="fw-bold" style={{ color: form.primary_color }}>{form.app_display_name || 'App Name'}</span>
                                                </div>
                                                <div className="small text-muted mt-1">Preview of how branding appears on documents.</div>
                                            </div>
                                        </Col>
                                    </Row>
                                    <div className="mt-4">
                                        <Button type="submit" variant="primary" disabled={saving}>
                                            {saving ? 'Saving…' : 'Save Branding'}
                                        </Button>
                                    </div>
                                </Form>
                            </Card.Body>
                        </Card>
                    )}
                </Col>
            </Row>
        </div>
    );
}
