import { Navigate, Outlet, useLocation } from 'react-router-dom'
import type { UserRole } from '../lib/AuthContext'
import { useAuth } from '../hooks/useAuth'
import { Skeleton } from '../components/Skeleton'

export function ProtectedRoute({ allowedRoles }: { allowedRoles: UserRole[] }) {
  const { isLoading, user } = useAuth()
  const location = useLocation()

  if (isLoading) {
    return (
      <main aria-busy="true" aria-label="Checking your session" className="route-loading">
        <Skeleton height="2.5rem" width="14rem" />
        <Skeleton height="1rem" width="22rem" />
      </main>
    )
  }

  if (!user) {
    return <Navigate replace state={{ from: location }} to="/login" />
  }

  if (!allowedRoles.includes(user.role)) {
    return <Navigate replace to={user.role === 'customer' ? '/bookings' : user.role === 'admin' ? '/admin' : '/staff'} />
  }

  return <Outlet />
}
