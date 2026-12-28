<?php

return [
    'dashboard' => [
        'label' => 'Dashboard',
        'actions' => ['view'],
    ],
    'employees' => [
        'label' => 'Employees',
        'actions' => ['view', 'create', 'edit', 'delete', 'export'],
    ],
    'departments' => [
        'label' => 'Departments',
        'actions' => ['view', 'create', 'edit', 'delete'],
    ],
    'designations' => [
        'label' => 'Designations',
        'actions' => ['view', 'create', 'edit', 'delete'],
    ],
    'attendance' => [
        'label' => 'Attendance',
        // locations: see where people punched. review: accept or refuse those punches.
        'actions' => ['view', 'create', 'edit', 'delete', 'export', 'import', 'locations', 'review'],
    ],
    'leave' => [
        'label' => 'Leave Management',
        // approve: decide and cancel requests. override: allow leave beyond the balance.
        // create/edit/delete: leave types.
        'actions' => ['view', 'create', 'edit', 'delete', 'export', 'approve', 'override'],
    ],
    'holidays' => [
        'label' => 'Holidays',
        'actions' => ['view', 'create', 'edit', 'delete', 'import'],
    ],
    'payroll' => [
        'label' => 'Payroll',
        'actions' => ['view', 'create', 'edit', 'delete', 'export', 'lock'],
    ],
    'salary_structures' => [
        'label' => 'Salary Structures',
        'actions' => ['view', 'create', 'edit', 'delete'],
    ],
    'assets' => [
        'label' => 'Assets',
        'actions' => ['view', 'create', 'edit', 'delete'],
    ],
    'documents' => [
        'label' => 'Documents',
        'actions' => ['view', 'create', 'edit', 'delete'],
    ],
    'announcements' => [
        'label' => 'Announcements',
        'actions' => ['view', 'create', 'edit', 'delete'],
    ],
    'notice_board' => [
        'label' => 'Notice Board',
        'actions' => ['view', 'create', 'edit', 'delete'],
    ],
    'directory' => [
        'label' => 'Directory',
        'actions' => ['view'],
    ],
    'reports' => [
        'label' => 'Reports',
        'actions' => ['view', 'export'],
    ],
    'settings' => [
        'label' => 'System Settings',
        'actions' => ['view', 'edit'],
    ],
    'roles' => [
        'label' => 'Roles & Permissions',
        'actions' => ['view', 'create', 'edit', 'delete'],
    ],
    'audit_logs' => [
        'label' => 'Audit Log',
        'actions' => ['view'],
    ],
];
