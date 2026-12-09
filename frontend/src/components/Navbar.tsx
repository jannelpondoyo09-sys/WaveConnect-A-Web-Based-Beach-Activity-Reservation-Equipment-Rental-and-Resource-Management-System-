import { Compass, LogOut, Menu, Waves } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useAuth } from '../hooks/useAuth'
import { useToast } from './Toast'
import { Button } from './Button'
import { Skeleton } from './Skeleton'
import { NotificationBell } from './NotificationBell'

export function Navbar({ onMenuClick, showMenuButton = false }: { onMenuClick?: () => void; showMenuButton?: boolean }) {
  const { isLoading, user, logout } = useAuth()
  const toast = useToast()

  async function handleLogout() {
    try {
      await logout()
      toast.success('You have signed out.')
    } catch (error: unknown) {
      toast.error(error instanceof Error
        ? `Signed out locally. ${error.message}`
        : 'Signed out locally, but the server could not be reached.')
    }
  }

  return (
    <header className="site-navbar">
      <div className="navbar-inner">
        {showMenuButton ? (
          <button aria-label="Open navigation" className="icon-button mobile-menu-button" onClick={onMenuClick} type="button">
            <Menu aria-hidden="true" size={20} />
          </button>
        ) : null}
        <Link aria-label="WaveConnect home" className="brand" to="/">
          <span className="brand-mark"><Waves aria-hidden="true" size={21} /></span>
          <span>Wave<span>Connect</span></span>
        </Link>
        <nav aria-label="Main navigation" className="navbar-links">
          <Link to="/activities">Activities</Link>
          <Link to="/equipment">Equipment</Link>
          {user?.role === 'customer' ? (
            <Link to="/bookings">My bookings</Link>
          ) : null}
        </nav>
        <div className="navbar-actions">
          {isLoading ? (
            <Skeleton height="2.5rem" width="6rem" />
          ) : user ? (
            <>
              {user.role === 'customer' ? <NotificationBell /> : null}
              <span className="navbar-user">{user.name}</span>
              <Button leadingIcon={<LogOut size={16} />} onClick={() => void handleLogout()} variant="outline">
                Sign out
              </Button>
            </>
          ) : (
            <>
              <Link className="button button-ghost" to="/register">Create account</Link>
              <Link className="button button-primary" to="/login">
                <Compass aria-hidden="true" size={16} />
                Sign in
              </Link>
            </>
          )}
        </div>
      </div>
    </header>
  )
}
