import { Activity, Bell, CalendarDays, ChevronDown, CircleDollarSign, ClipboardList, ClipboardPlus, LayoutDashboard, Menu, PackageCheck, ReceiptText, Search, Users } from 'lucide-react'
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { Outlet, useNavigate } from 'react-router-dom'
import { Button } from '../components/Button'
import { Sidebar, type SidebarItem } from '../components/Sidebar'
import { useAuth } from '../hooks/useAuth'
import { useToast } from '../components/Toast'
import { NotificationBell } from '../components/NotificationBell'

const staffItems: SidebarItem[] = [
  { label: 'Today', to: '/staff', icon: LayoutDashboard, end: true },
  { label: 'Walk-in', to: '/staff/walk-in', icon: ClipboardPlus },
  { label: 'Reservations', to: '/staff/reservations', icon: ClipboardList },
  { label: 'Equipment', to: '/staff/equipment', icon: PackageCheck },
  { label: 'Assigned sessions', to: '/staff/sessions', icon: CalendarDays },
  { label: 'Payments', to: '/staff/payments', icon: ReceiptText },
  { label: 'Notifications', to: '/notifications', icon: Bell },
]

const adminItems: SidebarItem[] = [
  { label: 'Overview', to: '/admin', icon: LayoutDashboard, end: true },
  { label: 'Walk-in', to: '/admin/walk-in', icon: ClipboardPlus },
  { label: 'Activities', to: '/admin/activities', icon: Activity },
  { label: 'Instructors', to: '/admin/instructors', icon: Users },
  { label: 'Equipment', to: '/admin/equipment', icon: PackageCheck },
  { label: 'Schedules', to: '/admin/schedules', icon: CalendarDays },
  { label: 'Revenue', to: '/admin/revenue', icon: CircleDollarSign },
  { label: 'Payments', to: '/admin/payments', icon: ReceiptText },
  { label: 'Notifications', to: '/notifications', icon: Bell },
]

function DashboardLayout({
  items,
  title,
  searchTo,
  showWelcome = true,
  children,
}: {
  items: SidebarItem[]
  title: string
  searchTo?: string
  showWelcome?: boolean
  children?: ReactNode
}) {
  const { user, logout } = useAuth()
  const toast = useToast()
  const navigate = useNavigate()
  const [mobileOpen, setMobileOpen] = useState(false)
  const [profileOpen, setProfileOpen] = useState(false)
  const [isMobile, setIsMobile] = useState(false)
  const [workspaceSearch, setWorkspaceSearch] = useState('')
  const mobileMenuTrigger = useRef<HTMLButtonElement>(null)

  useEffect(() => {
    const mediaQuery = window.matchMedia('(max-width: 680px)')
    const updateViewport = () => setIsMobile(mediaQuery.matches)
    updateViewport()
    mediaQuery.addEventListener('change', updateViewport)

    return () => mediaQuery.removeEventListener('change', updateViewport)
  }, [])

  useEffect(() => {
    if (!mobileOpen) return

    document.querySelector<HTMLButtonElement>('.sidebar-close')?.focus()
    const closeOnEscape = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        mobileMenuTrigger.current?.focus()
        setMobileOpen(false)
      }
    }

    document.addEventListener('keydown', closeOnEscape)
    return () => document.removeEventListener('keydown', closeOnEscape)
  }, [mobileOpen])

  function closeMobileNavigation() {
    if (isMobile && mobileOpen) mobileMenuTrigger.current?.focus()
    setMobileOpen(false)
  }

  function submitWorkspaceSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!searchTo || !workspaceSearch.trim()) return
    navigate(`${searchTo}?search=${encodeURIComponent(workspaceSearch.trim())}`)
    setWorkspaceSearch('')
  }

  async function handleLogout() {
    try {
      await logout()
      navigate('/login')
    } catch (error) {
      toast.error(error instanceof Error ? `Signed out locally. ${error.message}` : 'Signed out locally; the server could not be reached.')
      navigate('/login')
    }
  }

  return (
    <div className="dashboard-layout">
      {mobileOpen ? (
        <button aria-label="Close navigation" className="sidebar-scrim" onClick={closeMobileNavigation} type="button" />
      ) : null}
      <div
        aria-hidden={isMobile && !mobileOpen}
        className={`dashboard-sidebar-wrap ${mobileOpen ? 'dashboard-sidebar-open' : ''}`}
        inert={isMobile && !mobileOpen}
      >
        <Sidebar items={items} onClose={closeMobileNavigation} showCloseButton title={title} />
      </div>
      <div className="dashboard-main">
        <header className="dashboard-topbar">
          <button
            aria-label="Open navigation"
            className="icon-button mobile-menu-button"
            onClick={() => setMobileOpen(true)}
            ref={mobileMenuTrigger}
            type="button"
          >
            <Menu aria-hidden="true" size={20} />
          </button>
          <form className="topbar-search" onSubmit={submitWorkspaceSearch}>
            <Search aria-hidden="true" size={17} />
            <input
              aria-label={searchTo ? 'Search reservations' : 'Search this workspace'}
              onChange={(event) => setWorkspaceSearch(event.target.value)}
              placeholder={searchTo ? 'Search reservations' : 'Search this workspace'}
              type="search"
              value={workspaceSearch}
            />
            {searchTo ? <button className="sr-only" type="submit">Search</button> : <kbd>⌘ K</kbd>}
          </form>
          <div className="topbar-actions">
            <NotificationBell />
            <div className="profile-wrap">
              <button
                aria-expanded={profileOpen}
                aria-haspopup="menu"
                className="profile-trigger"
                onClick={() => setProfileOpen((open) => !open)}
                type="button"
              >
                <span className="avatar">{user?.name.slice(0, 1).toUpperCase() ?? 'W'}</span>
                <span className="profile-copy">
                  <strong>{user?.name ?? 'WaveConnect user'}</strong>
                  <small>{user?.role ?? 'Guest'}</small>
                </span>
                <ChevronDown aria-hidden="true" size={16} />
              </button>
              {profileOpen ? (
                <div className="profile-menu" role="menu">
                  <Button onClick={() => void handleLogout()} role="menuitem" variant="ghost">Sign out</Button>
                </div>
              ) : null}
            </div>
          </div>
        </header>
        <main className="dashboard-content">
          {showWelcome ? (
            <div className="dashboard-page-heading">
              <div>
                <p className="eyebrow">{title}</p>
                <h1>Welcome back, {user?.name.split(' ')[0] ?? 'there'}</h1>
                <p>Your WaveConnect workspace is ready to go.</p>
              </div>
              <Button leadingIcon={<Bell aria-hidden="true" size={16} />} variant="outline">
                Quick guide
              </Button>
            </div>
          ) : null}
          {children ?? <Outlet />}
        </main>
      </div>
    </div>
  )
}

export function CustomerLayout() {
  return <DashboardLayout items={[]} title="Customer space" />
}

export function StaffLayout() {
  return <DashboardLayout items={staffItems} searchTo="/staff/reservations" showWelcome={false} title="Staff workspace" />
}

export function AdminLayout() {
  return <DashboardLayout items={adminItems} showWelcome={false} title="Admin workspace" />
}

export function StaffNotificationsLayout({ children }: { children: ReactNode }) {
  return <DashboardLayout items={staffItems} showWelcome={false} title="Staff workspace">{children}</DashboardLayout>
}

export function AdminNotificationsLayout({ children }: { children: ReactNode }) {
  return <DashboardLayout items={adminItems} showWelcome={false} title="Admin workspace">{children}</DashboardLayout>
}
