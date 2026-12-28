import {
    Grid1x2Fill,
    PeopleFill,
    ClockHistory,
    CalendarCheckFill,
    CashStack,
    KanbanFill,
    GraphUpArrow,
    ReceiptCutoff,
    LaptopFill,
    FileEarmarkTextFill,
    MegaphoneFill,
    BarChartFill,
    Diagram3Fill,
    AwardFill,
    CalendarEventFill,
    ShieldLockFill,
    GearFill,
    Wallet2,
    PersonBadgeFill,
    JournalBookmarkFill,
    PersonFill,
    KeyFill,
} from 'react-bootstrap-icons';

export const adminNav = [
    {
        section: 'Main',
        items: [
            { to: '/dashboard', label: 'Dashboard', icon: <Grid1x2Fill /> },
            { to: '/employees', label: 'Employees', icon: <PeopleFill /> },
            { to: '/attendance', label: 'Attendance', icon: <ClockHistory /> },
            { to: '/leave', label: 'Leave Management', icon: <CalendarCheckFill /> },
            { to: '/payroll', label: 'Payroll', icon: <CashStack /> },
            { to: '/salary-structures', label: 'Salary Structures', icon: <Wallet2 /> },
            { to: '/projects', label: 'Projects', icon: <KanbanFill />, soon: true },
            { to: '/performance', label: 'Performance', icon: <GraphUpArrow />, soon: true },
            { to: '/reimbursement', label: 'Reimbursement', icon: <ReceiptCutoff />, soon: true },
            { to: '/assets', label: 'Assets', icon: <LaptopFill /> },
            { to: '/documents', label: 'Documents', icon: <FileEarmarkTextFill /> },
            { to: '/announcements', label: 'Announcements', icon: <MegaphoneFill /> },
            { to: '/notice-board', label: 'Notice Board', icon: <JournalBookmarkFill /> },
            { to: '/directory', label: 'Directory', icon: <Diagram3Fill /> },
            { to: '/reports', label: 'Reports', icon: <BarChartFill /> },
        ],
    },
    {
        section: 'Settings',
        items: [
            { to: '/departments', label: 'Department', icon: <Diagram3Fill /> },
            { to: '/designations', label: 'Designation', icon: <AwardFill /> },
            { to: '/holidays', label: 'Holiday Calendar', icon: <CalendarEventFill /> },
            { to: '/roles', label: 'Roles & Permissions', icon: <ShieldLockFill /> },
            { to: '/settings', label: 'System Settings', icon: <GearFill /> },
            { to: '/account', label: 'Account Settings', icon: <KeyFill /> },
        ],
    },
];

export const employeeNav = [
    {
        section: 'Main',
        items: [
            { to: '/dashboard', label: 'Dashboard', icon: <Grid1x2Fill /> },
            { to: '/my-attendance', label: 'My Attendance', icon: <ClockHistory /> },
            { to: '/my-leave', label: 'My Leave', icon: <CalendarCheckFill /> },
            { to: '/my-payslips', label: 'My Payslips', icon: <PersonBadgeFill /> },
            { to: '/my-profile', label: 'My Profile', icon: <PersonFill /> },
            { to: '/announcements', label: 'Announcements', icon: <MegaphoneFill /> },
            { to: '/notice-board', label: 'Notice Board', icon: <JournalBookmarkFill /> },
            { to: '/directory', label: 'Directory', icon: <Diagram3Fill /> },
            { to: '/my-assets', label: 'My Assets', icon: <LaptopFill /> },
            { to: '/my-documents', label: 'My Documents', icon: <FileEarmarkTextFill /> },
        ],
    },
    {
        section: 'Account',
        items: [
            { to: '/account', label: 'Account Settings', icon: <KeyFill /> },
        ],
    },
];
