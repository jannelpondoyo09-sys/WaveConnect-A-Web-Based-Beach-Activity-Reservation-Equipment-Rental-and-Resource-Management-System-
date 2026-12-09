import { useAuth } from '../hooks/useAuth'
import { NotificationsPage } from '../components/NotificationBell'
import { AdminNotificationsLayout, StaffNotificationsLayout } from './DashboardLayouts'
import { PublicLayout } from './PublicLayout'

export function NotificationsLayout() {
  const { user } = useAuth()

  if (user?.role === 'staff') {
    return <StaffNotificationsLayout><NotificationsPage /></StaffNotificationsLayout>
  }

  if (user?.role === 'admin') {
    return <AdminNotificationsLayout><NotificationsPage /></AdminNotificationsLayout>
  }

  return <PublicLayout><NotificationsPage /></PublicLayout>
}
