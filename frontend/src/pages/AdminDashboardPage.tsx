import { useQuery } from '@tanstack/react-query'
import { Activity, CalendarCheck, CalendarDays, PackageCheck, Users } from 'lucide-react'
import { Link } from 'react-router-dom'
import { getAdminDashboardStats } from '../api/admin'
import { QueryError } from '../components/QueryError'
import { Skeleton } from '../components/Skeleton'
import { StaffPageHeader } from '../components/StaffPageHeader'
import { StatCard } from '../components/StatCard'
import { AdminRevenueReport } from '../components/AdminRevenueReport'

const shortcuts = [
  { to: '/admin/activities', title: 'Activities', description: 'Manage public activities, prices, and booking limits.', icon: Activity },
  { to: '/admin/instructors', title: 'Instructors', description: 'Maintain instructor profiles and availability.', icon: Users },
  { to: '/admin/equipment', title: 'Equipment', description: 'Manage rental inventory, condition, and pricing.', icon: PackageCheck },
  { to: '/admin/schedules', title: 'Schedules', description: 'Create sessions and assign instructors.', icon: CalendarDays },
]

export function AdminDashboardPage() {
  const statsQuery = useQuery({
    queryKey: ['admin-dashboard'],
    queryFn: getAdminDashboardStats,
    refetchInterval: 30000,
  })
  const stats = statsQuery.data

  return (
    <div className="staff-page admin-page">
      <StaffPageHeader
        description="Monitor WaveConnect operations and manage the core business records."
        eyebrow="Admin workspace"
        title="Admin overview"
      />
      {statsQuery.isError ? (
        <QueryError error={statsQuery.error} onRetry={() => void statsQuery.refetch()} title="The admin overview could not be loaded." />
      ) : (
        <>
          <section aria-label="WaveConnect operational statistics" className="admin-stat-grid">
            {statsQuery.isLoading ? (
              Array.from({ length: 6 }, (_, index) => (
                <div className="staff-stat-skeleton" key={index}><Skeleton height="5.8rem" /></div>
              ))
            ) : (
              <>
                <StatCard
                  change={`${stats?.totalActivities ?? 0} total`}
                  icon={Activity}
                  label="Active activities"
                  tone="coral"
                  value={String(stats?.activeActivities ?? 0)}
                />
                <StatCard
                  icon={Users}
                  label="Instructors"
                  tone="blue"
                  value={String(stats?.instructors ?? 0)}
                />
                <StatCard
                  change={`${stats?.availableEquipment ?? 0} available`}
                  icon={PackageCheck}
                  label="Equipment inventory"
                  tone="green"
                  value={String(stats?.equipment ?? 0)}
                />
                <StatCard
                  icon={CalendarDays}
                  label="Sessions this week"
                  tone="teal"
                  value={String(stats?.upcomingSessions ?? 0)}
                />
                <StatCard
                  icon={CalendarCheck}
                  label="Pending reservations"
                  tone="coral"
                  value={String(stats?.pendingReservations ?? 0)}
                />
                <StatCard
                  icon={PackageCheck}
                  label="Equipment checked out"
                  tone="green"
                  value={String(stats?.equipmentOut ?? 0)}
                />
              </>
            )}
          </section>
          <section aria-labelledby="admin-management-title" className="admin-shortcuts">
            <div className="staff-section-heading">
              <div>
                <p className="eyebrow">Admin tools</p>
                <h2 id="admin-management-title">Manage WaveConnect</h2>
              </div>
            </div>
            <div className="admin-shortcut-grid">
              {shortcuts.map(({ description, icon: Icon, title, to }) => (
                <Link className="admin-shortcut" key={to} to={to}>
                  <span className="admin-shortcut-icon"><Icon aria-hidden="true" size={20} /></span>
                  <span><strong>{title}</strong><small>{description}</small></span>
                </Link>
              ))}
            </div>
          </section>
        </>
      )}
      <AdminRevenueReport />
    </div>
  )
}
