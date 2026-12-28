import { useState } from 'react';
import { Tab, Tabs } from 'react-bootstrap';
import AttendanceSheet from '../components/attendance/AttendanceSheet';
import AttendanceImport from '../components/attendance/AttendanceImport';
import { useAuth } from '../context/AuthContext';
import PageHeader from '../components/ui/PageHeader';

export default function Attendance() {
    const { can, isAdmin } = useAuth();
    const [tab, setTab] = useState('sheet');

    return (
        <div>
            <PageHeader
                title="Attendance"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Attendance' }]}
            />

            <Tabs activeKey={tab} onSelect={setTab} className="mb-3">
                <Tab eventKey="sheet" title="Monthly Sheet">
                    <AttendanceSheet />
                </Tab>
                {isAdmin && can('attendance.import') && (
                    <Tab eventKey="import" title="Import .dat">
                        <AttendanceImport />
                    </Tab>
                )}
            </Tabs>
        </div>
    );
}
