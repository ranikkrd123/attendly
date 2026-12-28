import { useState } from 'react';
import { Tab, Tabs } from 'react-bootstrap';
import AttendanceSheet from '../components/attendance/AttendanceSheet';
import AttendanceImport from '../components/attendance/AttendanceImport';
import PageHeader from '../components/ui/PageHeader';

export default function Attendance() {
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
                <Tab eventKey="import" title="Import .dat">
                    <AttendanceImport />
                </Tab>
            </Tabs>
        </div>
    );
}
