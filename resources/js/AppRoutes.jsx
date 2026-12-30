import { lazy } from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import Layout from './components/Layout';
import ProtectedRoute from './components/ProtectedRoute';
import { AuthProvider, useAuth } from './context/AuthContext';
import ComingSoon from './pages/ComingSoon';
import ForgotPassword from './pages/ForgotPassword';
import Login from './pages/Login';
import ResetPassword from './pages/ResetPassword';

// Loaded when opened, so a phone does not download the HR screens or their charts.
const Account = lazy(() => import('./pages/Account'));
const Attendance = lazy(() => import('./pages/Attendance'));
const AuditLogs = lazy(() => import('./pages/AuditLogs'));
const Dashboard = lazy(() => import('./pages/Dashboard'));
const Departments = lazy(() => import('./pages/Departments'));
const Designations = lazy(() => import('./pages/Designations'));
const Documents = lazy(() => import('./pages/Documents'));
const EmployeeHome = lazy(() => import('./pages/EmployeeHome'));
const Employees = lazy(() => import('./pages/Employees'));
const GpsAttendance = lazy(() => import('./pages/GpsAttendance'));
const Help = lazy(() => import('./pages/Help'));
const Holidays = lazy(() => import('./pages/Holidays'));
const LeaveManagement = lazy(() => import('./pages/LeaveManagement'));
const MyAttendance = lazy(() => import('./pages/MyAttendance'));
const MyDocuments = lazy(() => import('./pages/MyDocuments'));
const MyLeave = lazy(() => import('./pages/MyLeave'));
const MyPayslips = lazy(() => import('./pages/MyPayslips'));
const MyProfile = lazy(() => import('./pages/MyProfile'));
const Notifications = lazy(() => import('./pages/Notifications'));
const Payroll = lazy(() => import('./pages/Payroll'));
const Reports = lazy(() => import('./pages/Reports'));
const Roles = lazy(() => import('./pages/Roles'));
const SalaryStructures = lazy(() => import('./pages/SalaryStructures'));
const Settings = lazy(() => import('./pages/Settings'));

function Home() {
    const { isAdmin } = useAuth();

    return isAdmin ? <Dashboard /> : <EmployeeHome />;
}

export default function AppRoutes() {
    return (
        <AuthProvider>
            <BrowserRouter>
                <Routes>
                    <Route path="/login" element={<Login />} />
                    <Route path="/forgot-password" element={<ForgotPassword />} />
                    <Route path="/reset-password" element={<ResetPassword />} />

                    <Route element={<ProtectedRoute />}>
                        <Route element={<Layout />}>
                            <Route path="/dashboard" element={<Home />} />
                            <Route path="/my-attendance" element={<MyAttendance />} />
                            <Route path="/my-leave" element={<MyLeave />} />
                            <Route path="/my-payslips" element={<MyPayslips />} />
                            <Route path="/my-documents" element={<MyDocuments />} />
                            <Route path="/my-profile" element={<MyProfile />} />
                            <Route path="/account" element={<Account />} />
                            <Route path="/notifications" element={<Notifications />} />
                            <Route path="/help" element={<Help />} />
                            <Route path="/reimbursement" element={<ComingSoon />} />

                            <Route element={<ProtectedRoute adminOnly permission="employees.view" />}>
                                <Route path="/employees" element={<Employees />} />
                            </Route>
                            <Route element={<ProtectedRoute adminOnly permission="attendance.locations" />}>
                                <Route path="/gps-attendance" element={<GpsAttendance />} />
                            </Route>
                            <Route element={<ProtectedRoute adminOnly permission="departments.view" />}>
                                <Route path="/departments" element={<Departments />} />
                            </Route>
                            <Route element={<ProtectedRoute adminOnly permission="designations.view" />}>
                                <Route path="/designations" element={<Designations />} />
                            </Route>
                            <Route element={<ProtectedRoute adminOnly permission="holidays.view" />}>
                                <Route path="/holidays" element={<Holidays />} />
                            </Route>
                            <Route element={<ProtectedRoute adminOnly permission="salary_structures.view" />}>
                                <Route path="/salary-structures" element={<SalaryStructures />} />
                            </Route>
                            <Route element={<ProtectedRoute adminOnly permission="payroll.view" />}>
                                <Route path="/payroll" element={<Payroll />} />
                            </Route>
                            <Route element={<ProtectedRoute adminOnly permission="settings.view" />}>
                                <Route path="/settings" element={<Settings />} />
                            </Route>
                            <Route element={<ProtectedRoute adminOnly permission="documents.view" />}>
                                <Route path="/documents" element={<Documents />} />
                            </Route>
                            <Route element={<ProtectedRoute adminOnly permission="roles.view" />}>
                                <Route path="/roles" element={<Roles />} />
                            </Route>
                            <Route element={<ProtectedRoute adminOnly permission="audit_logs.view" />}>
                                <Route path="/audit-logs" element={<AuditLogs />} />
                            </Route>

                            {/* Managers use these too. The server limits them to their own team. */}
                            <Route element={<ProtectedRoute permission="attendance.view" />}>
                                <Route path="/attendance" element={<Attendance />} />
                            </Route>
                            <Route element={<ProtectedRoute permission="leave.view" />}>
                                <Route path="/leave" element={<LeaveManagement />} />
                            </Route>
                            <Route element={<ProtectedRoute permission="reports.view" />}>
                                <Route path="/reports" element={<Reports />} />
                            </Route>
                        </Route>
                    </Route>

                    <Route path="/" element={<Navigate to="/dashboard" replace />} />
                    <Route path="*" element={<Navigate to="/dashboard" replace />} />
                </Routes>
            </BrowserRouter>
        </AuthProvider>
    );
}
