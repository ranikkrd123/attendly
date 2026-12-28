import { lazy, Suspense } from 'react';
import { Spinner } from 'react-bootstrap';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import Layout from './components/Layout';
import ProtectedRoute from './components/ProtectedRoute';
import { AuthProvider } from './context/AuthContext';
import Account from './pages/Account';
import Announcements from './pages/Announcements';
import Assets from './pages/Assets';
import Attendance from './pages/Attendance';
import AuditLogs from './pages/AuditLogs';
import ComingSoon from './pages/ComingSoon';
import Dashboard from './pages/Dashboard';
import Departments from './pages/Departments';
import Designations from './pages/Designations';
import Directory from './pages/Directory';
import Documents from './pages/Documents';
import Employees from './pages/Employees';
import ForgotPassword from './pages/ForgotPassword';
import Holidays from './pages/Holidays';
import LeaveManagement from './pages/LeaveManagement';
import Login from './pages/Login';
import MyAssets from './pages/MyAssets';
import MyAttendance from './pages/MyAttendance';
import MyDocuments from './pages/MyDocuments';
import MyLeave from './pages/MyLeave';
import MyPayslips from './pages/MyPayslips';
import MyProfile from './pages/MyProfile';
import NoticeBoard from './pages/NoticeBoard';
import Payroll from './pages/Payroll';
import ResetPassword from './pages/ResetPassword';
import Roles from './pages/Roles';
import SalaryStructures from './pages/SalaryStructures';
import Settings from './pages/Settings';

const Reports = lazy(() => import('./pages/Reports'));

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
                            <Route path="/dashboard" element={<Dashboard />} />
                            <Route path="/my-attendance" element={<MyAttendance />} />
                            <Route path="/my-leave" element={<MyLeave />} />
                            <Route path="/my-payslips" element={<MyPayslips />} />
                            <Route path="/announcements" element={<Announcements />} />
                            <Route path="/notice-board" element={<NoticeBoard />} />
                            <Route path="/directory" element={<Directory />} />
                            <Route path="/my-assets" element={<MyAssets />} />
                            <Route path="/my-documents" element={<MyDocuments />} />
                            <Route path="/my-profile" element={<MyProfile />} />
                            <Route path="/account" element={<Account />} />

                            <Route element={<ProtectedRoute adminOnly permission="employees.view" />}>
                                <Route path="/employees" element={<Employees />} />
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
                            <Route element={<ProtectedRoute adminOnly permission="assets.view" />}>
                                <Route path="/assets" element={<Assets />} />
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
                                <Route
                                    path="/reports"
                                    element={
                                        <Suspense fallback={<div className="text-center py-5"><Spinner animation="border" /></div>}>
                                            <Reports />
                                        </Suspense>
                                    }
                                />
                            </Route>

                            <Route element={<ProtectedRoute adminOnly />}>
                                {['/projects', '/performance', '/reimbursement'].map((path) => (
                                    <Route key={path} path={path} element={<ComingSoon />} />
                                ))}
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
