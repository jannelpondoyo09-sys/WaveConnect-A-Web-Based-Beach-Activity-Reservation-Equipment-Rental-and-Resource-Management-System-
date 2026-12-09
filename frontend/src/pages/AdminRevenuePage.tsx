import { AdminRevenueReport } from '../components/AdminRevenueReport'
import { StaffPageHeader } from '../components/StaffPageHeader'

export function AdminRevenuePage() {
  return (
    <div className="staff-page admin-page">
      <StaffPageHeader
        description="Review collected income and revenue trends."
        title="Revenue"
      />
      <AdminRevenueReport />
    </div>
  )
}
