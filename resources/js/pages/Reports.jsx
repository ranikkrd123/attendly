import { useEffect, useState } from 'react';
import { Nav } from 'react-bootstrap';
import api from '../api/client';
import AttendanceReport from '../components/reports/AttendanceReport';
import LeaveReport from '../components/reports/LeaveReport';
import PayrollReport from '../components/reports/PayrollReport';
import { useAuth } from '../context/AuthContext';
import PageHeader from '../components/ui/PageHeader';

export default function Reports() {
    const { can, isAdmin } = useAuth();
    const showPayroll = isAdmin && can('payroll.view');
    const [tab, setTab] = useState('attendance');
    const [departments, setDepartments] = useState([]);

    useEffect(() => {
        (async () => {
            try {
                const { data } = await api.get('/employees/form-data');
                setDepartments(data.departments || []);
            } catch {
                // ignore — filters just show "All"
            }
        })();
    }, []);

    return (
        <div>
            <PageHeader
                title="Reports"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Reports' }]}
            />

            <Nav variant="tabs" activeKey={tab} onSelect={setTab} className="mb-3">
                <Nav.Item><Nav.Link eventKey="attendance">Attendance</Nav.Link></Nav.Item>
                <Nav.Item><Nav.Link eventKey="leave">Leave</Nav.Link></Nav.Item>
                {showPayroll && <Nav.Item><Nav.Link eventKey="payroll">Payroll</Nav.Link></Nav.Item>}
            </Nav>

            {tab === 'attendance' && <AttendanceReport departments={departments} />}
            {tab === 'leave' && <LeaveReport departments={departments} />}
            {showPayroll && tab === 'payroll' && <PayrollReport />}
        </div>
    );
}
