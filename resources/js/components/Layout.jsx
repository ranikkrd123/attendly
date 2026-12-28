import { useState, useEffect } from 'react';
import { Dropdown, Form, InputGroup } from 'react-bootstrap';
import { Link, NavLink, Outlet } from 'react-router-dom';
import {
    List,
    Search,
    EnvelopeFill,
    CalendarWeekFill,
    PersonFill,
    BoxArrowRight,
    KeyFill,
    HddStackFill,
    QuestionCircleFill,
    ChevronDown,
} from 'react-bootstrap-icons';
import { useAuth } from '../context/AuthContext';
import { NotificationProvider } from '../context/NotificationContext';
import NotificationBell from './NotificationBell';
import EmployeeAvatar from './EmployeeAvatar';
import { adminNav, employeeNav } from '../navConfig';
import api from '../api/client';

export default function Layout() {
    const { user, logout, isAdmin } = useAuth();
    const [collapsed, setCollapsed] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);
    const [brandName, setBrandName] = useState('HRMS');

    useEffect(() => {
        api.get('/settings/branding')
            .then(({ data }) => setBrandName(data.data.app_display_name || 'HRMS'))
            .catch(() => {});
    }, []);

    const nav = isAdmin ? adminNav : employeeNav;
    const roleLabel = user?.assigned_role?.name || (isAdmin ? 'Admin' : 'Employee');

    const toggleSidebar = () => {
        if (window.innerWidth < 992) {
            setMobileOpen((v) => !v);
        } else {
            setCollapsed((v) => !v);
        }
    };

    return (
        <NotificationProvider>
        <div className="app-shell">
            <aside className={`app-sidebar ${collapsed ? 'collapsed' : ''} ${mobileOpen ? 'mobile-open' : ''}`}>
                <Link to="/dashboard" className="sidebar-brand" onClick={() => setMobileOpen(false)}>
                    <span className="brand-icon"><HddStackFill size={18} /></span>
                    <span className="brand-text">{brandName}</span>
                </Link>

                <div className="sidebar-scroll">
                    {nav.map((group) => (
                        <div key={group.section}>
                            <div className="sidebar-section">{group.section}</div>
                            {group.items.map((item) => (
                                <NavLink
                                    key={item.to}
                                    to={item.to}
                                    onClick={() => setMobileOpen(false)}
                                    title={item.label}
                                    className={({ isActive }) => `sidebar-link${isActive ? ' active' : ''}`}
                                >
                                    <span className="link-icon">{item.icon}</span>
                                    <span className="link-label">{item.label}</span>
                                    {item.soon && !collapsed && (
                                        <span className="ms-auto badge sidebar-soon-badge">Soon</span>
                                    )}
                                </NavLink>
                            ))}
                        </div>
                    ))}
                </div>

                <div className="help-card">
                    <div className="help-icon"><QuestionCircleFill size={18} /></div>
                    <div className="fw-semibold">Need Help?</div>
                    <div className="small opacity-75">Contact support team for any query.</div>
                </div>
            </aside>

            <div
                className={`sidebar-backdrop ${mobileOpen ? 'show' : ''}`}
                onClick={() => setMobileOpen(false)}
                aria-hidden
            />

            <div className={`app-main ${collapsed ? 'collapsed' : ''}`}>
                <header className="app-header">
                    <button type="button" className="header-icon-btn" onClick={toggleSidebar} title="Toggle menu">
                        <List size={20} />
                    </button>

                    <div className="header-search d-none d-md-block">
                        <InputGroup>
                            <InputGroup.Text><Search size={15} /></InputGroup.Text>
                            <Form.Control placeholder="Search employees, modules..." />
                        </InputGroup>
                    </div>

                    <div className="ms-auto d-flex align-items-center gap-2">
                        <NotificationBell />

                        <button type="button" className="header-icon-btn d-none d-sm-flex" title="Messages">
                            <EnvelopeFill size={17} />
                        </button>

                        <Link to={isAdmin ? '/holidays' : '/my-leave'} className="header-icon-btn d-none d-sm-flex" title="Calendar">
                            <CalendarWeekFill size={17} />
                        </Link>

                        <Dropdown align="end">
                            <Dropdown.Toggle as="div" className="header-profile no-caret">
                                <EmployeeAvatar
                                    employeeId={user?.employee?.id}
                                    name={user?.name}
                                    firstName={user?.employee?.first_name}
                                    lastName={user?.employee?.last_name}
                                    hasProfilePhoto={user?.employee?.has_profile_photo}
                                    className="avatar-circle"
                                />
                                <span className="d-none d-lg-block lh-sm">
                                    <span className="d-block header-profile-name">{user?.name}</span>
                                    <span className="d-block header-profile-role">{roleLabel}</span>
                                </span>
                                <ChevronDown size={12} className="text-muted d-none d-lg-block" />
                            </Dropdown.Toggle>
                            <Dropdown.Menu className="shadow">
                                <Dropdown.Header>
                                    <div className="fw-semibold">{user?.name}</div>
                                    <div className="small text-muted">{user?.email}</div>
                                </Dropdown.Header>
                                <Dropdown.Divider />
                                <Dropdown.Item as={Link} to="/dashboard">
                                    <PersonFill className="me-2" /> My Dashboard
                                </Dropdown.Item>
                                <Dropdown.Item as={Link} to="/account">
                                    <KeyFill className="me-2" /> Account Settings
                                </Dropdown.Item>
                                <Dropdown.Item onClick={logout} className="text-danger">
                                    <BoxArrowRight className="me-2" /> Logout
                                </Dropdown.Item>
                            </Dropdown.Menu>
                        </Dropdown>
                    </div>
                </header>

                <main className="app-content">
                    <Outlet />
                </main>
            </div>
        </div>
        </NotificationProvider>
    );
}
