import {
    BellFill,
    Grid1x2Fill,
    HouseDoorFill,
    QuestionCircleFill,
    PeopleFill,
    ClockHistory,
    CalendarCheckFill,
    CashStack,
    KanbanFill,
    GraphUpArrow,
    ReceiptCutoff,
    LaptopFill,
    FileEarmarkTextFill,
    GeoAltFill,
    MegaphoneFill,
    BarChartFill,
    Diagram3Fill,
    AwardFill,
    CalendarEventFill,
    ShieldLockFill,
    GearFill,
    Wallet2,
    JournalBookmarkFill,
    PersonFill,
    KeyFill,
    ClipboardCheckFill,
} from 'react-bootstrap-icons';

const adminNav = [
    {
        section: 'Main',
        items: [
            { to: '/dashboard', label: 'Dashboard', icon: <Grid1x2Fill /> },
            { to: '/employees', permission: 'employees.view', label: 'Employees', icon: <PeopleFill /> },
            { to: '/attendance', permission: 'attendance.view', label: 'Attendance', icon: <ClockHistory /> },
            { to: '/gps-attendance', permission: 'attendance.locations', label: 'GPS Attendance', icon: <GeoAltFill /> },
            { to: '/leave', permission: 'leave.view', label: 'Leave Management', icon: <CalendarCheckFill /> },
            { to: '/payroll', permission: 'payroll.view', label: 'Payroll', icon: <CashStack /> },
            { to: '/salary-structures', permission: 'salary_structures.view', label: 'Salary Structures', icon: <Wallet2 /> },
            { to: '/projects', label: 'Projects', icon: <KanbanFill />, soon: true },
            { to: '/performance', label: 'Performance', icon: <GraphUpArrow />, soon: true },
            { to: '/reimbursement', label: 'Reimbursement', icon: <ReceiptCutoff />, soon: true },
            { to: '/assets', permission: 'assets.view', label: 'Assets', icon: <LaptopFill /> },
            { to: '/documents', permission: 'documents.view', label: 'Documents', icon: <FileEarmarkTextFill /> },
            { to: '/announcements', permission: 'announcements.view', label: 'Announcements', icon: <MegaphoneFill /> },
            { to: '/notice-board', permission: 'notice_board.view', label: 'Notice Board', icon: <JournalBookmarkFill /> },
            { to: '/directory', permission: 'directory.view', label: 'Directory', icon: <Diagram3Fill /> },
            { to: '/reports', permission: 'reports.view', label: 'Reports', icon: <BarChartFill /> },
        ],
    },
    {
        section: 'Settings',
        items: [
            { to: '/departments', permission: 'departments.view', label: 'Department', icon: <Diagram3Fill /> },
            { to: '/designations', permission: 'designations.view', label: 'Designation', icon: <AwardFill /> },
            { to: '/holidays', permission: 'holidays.view', label: 'Holiday Calendar', icon: <CalendarEventFill /> },
            { to: '/roles', permission: 'roles.view', label: 'Roles & Permissions', icon: <ShieldLockFill /> },
            { to: '/audit-logs', permission: 'audit_logs.view', label: 'Audit Log', icon: <ClipboardCheckFill /> },
            { to: '/settings', permission: 'settings.view', label: 'System Settings', icon: <GearFill /> },
            { to: '/account', label: 'Account Settings', icon: <KeyFill /> },
        ],
    },
];

/** Shown in the bottom bar on phones and first in the side menu. */
export const employeeMainNav = [
    { to: '/dashboard', label: 'Home', icon: <HouseDoorFill /> },
    { to: '/my-attendance', label: 'Attendance', icon: <ClockHistory /> },
    { to: '/my-leave', label: 'Leave', icon: <CalendarCheckFill /> },
    { to: '/my-payslips', label: 'Salary', icon: <CashStack /> },
    { to: '/my-profile', label: 'Profile', icon: <PersonFill /> },
];

const employeeNav = [
    { section: 'Main', items: employeeMainNav },
    {
        section: 'More',
        items: [
            { to: '/my-documents', label: 'Documents', icon: <FileEarmarkTextFill /> },
            { to: '/notifications', label: 'Notifications', icon: <BellFill /> },
            { to: '/reimbursement', label: 'Reimbursements', icon: <ReceiptCutoff />, soon: true },
            { to: '/announcements', permission: 'announcements.view', label: 'Announcements', icon: <MegaphoneFill /> },
            { to: '/notice-board', permission: 'notice_board.view', label: 'Notice Board', icon: <JournalBookmarkFill /> },
            { to: '/directory', permission: 'directory.view', label: 'Directory', icon: <Diagram3Fill /> },
            { to: '/my-assets', label: 'My Assets', icon: <LaptopFill /> },
            { to: '/help', label: 'Help & Support', icon: <QuestionCircleFill /> },
        ],
    },
    {
        section: 'My Team',
        items: [
            { to: '/attendance', permission: 'attendance.view', label: 'Team Attendance', icon: <ClockHistory /> },
            { to: '/leave', permission: 'leave.view', label: 'Team Leave', icon: <CalendarCheckFill /> },
            { to: '/reports', permission: 'reports.view', label: 'Team Reports', icon: <BarChartFill /> },
        ],
    },
    {
        section: 'Account',
        items: [
            { to: '/account', label: 'Account Settings', icon: <KeyFill /> },
        ],
    },
];

/** The groups and items this user may open. */
export function navFor(isAdmin, can) {
    return (isAdmin ? adminNav : employeeNav)
        .map((group) => ({ ...group, items: group.items.filter((item) => !item.permission || can(item.permission)) }))
        .filter((group) => group.items.length > 0);
}
