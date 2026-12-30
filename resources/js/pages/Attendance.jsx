import AttendanceSheet from '../components/attendance/AttendanceSheet';
import PageHeader from '../components/ui/PageHeader';

export default function Attendance() {
    return (
        <div>
            <PageHeader
                title="Attendance"
                crumbs={[{ label: 'Dashboard', to: '/dashboard' }, { label: 'Attendance' }]}
            />
            <AttendanceSheet />
        </div>
    );
}
