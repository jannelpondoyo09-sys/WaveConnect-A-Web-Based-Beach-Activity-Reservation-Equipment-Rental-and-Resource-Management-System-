import { lazy, Suspense } from 'react'
import { Navigate, Route, Routes } from 'react-router-dom'
import { Skeleton } from './components/Skeleton'
import { AdminLayout, StaffLayout } from './layouts/DashboardLayouts'
import { NotificationsLayout } from './layouts/NotificationsLayout'
import { PublicLayout } from './layouts/PublicLayout'
import { ProtectedRoute } from './routes/ProtectedRoute'

const LandingPage = lazy(() => import('./pages/LandingPage').then((module) => ({ default: module.LandingPage })))
const ActivitiesPage = lazy(() => import('./pages/ActivitiesPage').then((module) => ({ default: module.ActivitiesPage })))
const ActivityDetailPage = lazy(() => import('./pages/ActivityDetailPage').then((module) => ({ default: module.ActivityDetailPage })))
const BookingPage = lazy(() => import('./pages/BookingPage').then((module) => ({ default: module.BookingPage })))
const EquipmentPage = lazy(() => import('./pages/EquipmentPage').then((module) => ({ default: module.EquipmentPage })))
const BookingsPage = lazy(() => import('./pages/BookingsPage').then((module) => ({ default: module.BookingsPage })))
const LoginPage = lazy(() => import('./pages/LoginPage').then((module) => ({ default: module.LoginPage })))
const RegisterPage = lazy(() => import('./pages/LoginPage').then((module) => ({ default: module.RegisterPage })))
const StaffDashboardPage = lazy(() => import('./pages/StaffDashboardPage').then((module) => ({ default: module.StaffDashboardPage })))
const WalkInPage = lazy(() => import('./pages/WalkInPage').then((module) => ({ default: module.WalkInPage })))
const StaffReservationsPage = lazy(() => import('./pages/StaffReservationsPage').then((module) => ({ default: module.StaffReservationsPage })))
const StaffEquipmentPage = lazy(() => import('./pages/StaffEquipmentPage').then((module) => ({ default: module.StaffEquipmentPage })))
const StaffSessionsPage = lazy(() => import('./pages/StaffSessionsPage').then((module) => ({ default: module.StaffSessionsPage })))
const AdminDashboardPage = lazy(() => import('./pages/AdminDashboardPage').then((module) => ({ default: module.AdminDashboardPage })))
const AdminActivitiesPage = lazy(() => import('./pages/AdminActivitiesPage').then((module) => ({ default: module.AdminActivitiesPage })))
const AdminInstructorsPage = lazy(() => import('./pages/AdminInstructorsPage').then((module) => ({ default: module.AdminInstructorsPage })))
const AdminEquipmentPage = lazy(() => import('./pages/AdminEquipmentPage').then((module) => ({ default: module.AdminEquipmentPage })))
const AdminSchedulesPage = lazy(() => import('./pages/AdminSchedulesPage').then((module) => ({ default: module.AdminSchedulesPage })))
const AdminRevenuePage = lazy(() => import('./pages/AdminRevenuePage').then((module) => ({ default: module.AdminRevenuePage })))
const PaymentsPage = lazy(() => import('./pages/PaymentsPage').then((module) => ({ default: module.PaymentsPage })))

function PageLoading() {
  return (
    <main aria-busy="true" aria-label="Loading page" className="route-loading">
      <Skeleton height="2.5rem" width="14rem" />
      <Skeleton height="1rem" width="22rem" />
    </main>
  )
}

export function App() {
  return (
    <Suspense fallback={<PageLoading />}>
      <Routes>
        <Route element={<PublicLayout />}>
          <Route element={<LandingPage />} path="/" />
          <Route element={<ActivitiesPage />} path="/activities" />
          <Route element={<ActivityDetailPage />} path="/activities/:activityId" />
          <Route element={<BookingPage />} path="/activities/:activityId/book" />
          <Route element={<EquipmentPage />} path="/equipment" />
          <Route element={<LoginPage />} path="/login" />
          <Route element={<RegisterPage />} path="/register" />
        </Route>
        <Route element={<ProtectedRoute allowedRoles={['customer']} />}>
          <Route element={<PublicLayout />}>
            <Route element={<Navigate replace to="/bookings" />} path="/customer" />
            <Route element={<BookingsPage />} path="/bookings" />
          </Route>
        </Route>
        <Route element={<ProtectedRoute allowedRoles={['customer', 'staff', 'admin']} />}>
          <Route element={<NotificationsLayout />} path="/notifications" />
        </Route>
        <Route element={<ProtectedRoute allowedRoles={['staff', 'admin']} />}>
          <Route element={<StaffLayout />}>
            <Route element={<StaffDashboardPage />} path="/staff" />
            <Route element={<WalkInPage />} path="/staff/walk-in" />
            <Route element={<StaffReservationsPage />} path="/staff/reservations" />
            <Route element={<StaffEquipmentPage />} path="/staff/equipment" />
            <Route element={<StaffSessionsPage />} path="/staff/sessions" />
            <Route element={<PaymentsPage />} path="/staff/payments" />
          </Route>
        </Route>
        <Route element={<ProtectedRoute allowedRoles={['admin']} />}>
          <Route element={<AdminLayout />}>
            <Route element={<AdminDashboardPage />} path="/admin" />
            <Route element={<WalkInPage />} path="/admin/walk-in" />
            <Route element={<AdminActivitiesPage />} path="/admin/activities" />
            <Route element={<AdminInstructorsPage />} path="/admin/instructors" />
            <Route element={<AdminEquipmentPage />} path="/admin/equipment" />
            <Route element={<AdminSchedulesPage />} path="/admin/schedules" />
            <Route element={<AdminRevenuePage />} path="/admin/revenue" />
            <Route element={<PaymentsPage />} path="/admin/payments" />
          </Route>
        </Route>
        <Route element={<Navigate replace to="/" />} path="*" />
      </Routes>
    </Suspense>
  )
}
