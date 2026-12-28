import { useEffect, useState } from 'react';
import { Accordion, Card } from 'react-bootstrap';
import { EnvelopeFill, TelephoneFill } from 'react-bootstrap-icons';
import api from '../api/client';
import InstallCard from '../components/pwa/InstallCard';
import PageHeader from '../components/ui/PageHeader';

const QUESTIONS = [
    ['My attendance is missing or wrong', 'Attendance is updated when HR imports the biometric machine records, so today may not show yet. If an older day is wrong, tell HR the date and your punch times.'],
    ['Why does a day say "Missing punch"?', 'Only one punch was recorded that day, so working hours cannot be worked out. Contact HR to correct it.'],
    ['I cannot apply for leave', 'Your profile must be complete first. Open Profile to see what is missing.'],
    ['Can I cancel leave?', 'You can cancel a request while it is pending. For approved leave, ask HR or your manager.'],
    ['Where is my payslip?', 'Payslips appear under Salary once HR has finalised payroll for the month.'],
    ['How do I change my password?', 'Open Account Settings from the menu. If you have forgotten it, use "Forgot password" on the sign-in page.'],
    ['Does Attendly work offline?', 'No. Attendly needs an internet connection, and your information is not stored on your device for offline use.'],
];

export default function Help() {
    const [contact, setContact] = useState(null);

    useEffect(() => {
        api.get('/settings/branding').then(({ data }) => setContact(data.data)).catch(() => setContact({}));
    }, []);

    return (
        <div className="employee-page">
            <PageHeader title="Help & Support" />

            <InstallCard always />

            <Accordion className="mb-3">
                {QUESTIONS.map(([question, answer]) => (
                    <Accordion.Item eventKey={question} key={question}>
                        <Accordion.Header>{question}</Accordion.Header>
                        <Accordion.Body className="text-muted">{answer}</Accordion.Body>
                    </Accordion.Item>
                ))}
            </Accordion>

            {contact && (
                <Card>
                    <Card.Body>
                        <h2 className="hrms-card-title mb-3">Contact HR</h2>
                        {contact.support_email && <a className="contact-link" href={`mailto:${contact.support_email}`}><EnvelopeFill />{contact.support_email}</a>}
                        {contact.support_phone && <a className="contact-link" href={`tel:${contact.support_phone}`}><TelephoneFill />{contact.support_phone}</a>}
                        {!contact.support_email && !contact.support_phone && (
                            <p className="text-muted mb-0">Speak to your HR team. No contact details have been added to Attendly yet.</p>
                        )}
                    </Card.Body>
                </Card>
            )}
        </div>
    );
}
