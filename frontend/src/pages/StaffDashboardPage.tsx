import { useQuery } from '@tanstack/react-query'
import { ArrowRight, CalendarCheck, ClipboardPlus, PackageCheck } from 'lucide-react'
import { Link } from 'react-router-dom'
import { getStaffDashboardStats } from '../api/staff'
import { QueryError } from '../components/QueryError'
import { Skeleton } from '../components/Skeleton'
import { StatCard } from '../components/StatCard'
import { StaffPageHeader } from '../components/StaffPageHeader'

export function StaffDashboardPage() {
  const statsQuery = useQuery({
    queryKey: ['staff-dashboard-stats'],
    queryFn: getStaffDashboardStats,
    refetchInterval: 10000,
  })

  return (
    <div className="staff-page">
      <StaffPageHeader
        description="A quick read on today’s bookings and equipment."
        title="Today at a glance"
      />
      {statsQuery.isError ? (
        <QueryError
          error={statsQuery.error}
          onRetry={() => void statsQuery.refetch()}
          title="Today’s overview is unavailable."
        />
      ) : (
        <>
          <section aria-label="Today's staff statistics" className="staff-stat-grid">
            {statsQuery.isLoading ? (
              Array.from({ length: 2 }, (_, index) => (
                <div className="staff-stat-skeleton" key={index}><Skeleton height="5.8rem" /></div>
              ))
            ) : (
              <>
                <StatCard
                  icon={CalendarCheck}
                  label="Pending reservations"
                  tone="coral"
                  value={String(statsQuery.data?.pendingReservations ?? 0)}
                />
                <StatCard
                  icon={PackageCheck}
                  label="Equipment out"
                  tone="green"
                  value={String(statsQuery.data?.equipmentOut ?? 0)}
                />
              </>
            )}
          </section>
          <section aria-labelledby="staff-quick-links-title" className="staff-quick-links">
            <div className="staff-section-heading">
              <div>
                <p className="eyebrow">Jump back in</p>
                <h2 id="staff-quick-links-title">Quick links</h2>
              </div>
            </div>
            <div className="staff-quick-link-grid">
              <Link className="staff-quick-link" to="/staff/walk-in">
                <span className="staff-quick-link-icon"><ClipboardPlus aria-hidden="true" size={20} /></span>
                <span><strong>Register a walk-in</strong><small>Book an activity or rent equipment at the counter.</small></span>
                <ArrowRight aria-hidden="true" size={18} />
              </Link>
              <Link className="staff-quick-link" to="/staff/reservations?status=pending">
                <span className="staff-quick-link-icon"><CalendarCheck aria-hidden="true" size={20} /></span>
                <span><strong>Review pending reservations</strong><small>Confirm or reject incoming activity bookings.</small></span>
                <ArrowRight aria-hidden="true" size={18} />
              </Link>
            </div>
          </section>
        </>
      )}
    </div>
  )
}
