import { ChevronLeft, ChevronRight, Waves, X } from 'lucide-react'
import { useState, type ComponentType } from 'react'
import { NavLink } from 'react-router-dom'
import type { LucideProps } from 'lucide-react'

export interface SidebarItem {
  label: string
  to: string
  icon: ComponentType<LucideProps>
  end?: boolean
}

interface SidebarProps {
  items: SidebarItem[]
  title: string
  onClose?: () => void
  showCloseButton?: boolean
}

export function Sidebar({ items, onClose, showCloseButton = false, title }: SidebarProps) {
  const [collapsed, setCollapsed] = useState(false)

  return (
    <aside aria-label={`${title} navigation`} className={`sidebar ${collapsed ? 'sidebar-collapsed' : ''}`}>
      <div className="sidebar-brand">
        <span className="brand-mark"><Waves aria-hidden="true" size={20} /></span>
        {!collapsed ? <span className="sidebar-brand-name">WaveConnect</span> : null}
        {showCloseButton ? (
          <button aria-label="Close navigation" className="icon-button sidebar-close" onClick={onClose} type="button">
            <X aria-hidden="true" size={18} />
          </button>
        ) : null}
      </div>
      <p className="sidebar-section-label">{collapsed ? '· · ·' : title}</p>
      <nav aria-label={title} className="sidebar-nav">
        {items.map(({ end, icon: Icon, label, to }) => (
          <NavLink
            aria-label={collapsed ? label : undefined}
            className={({ isActive }) => `sidebar-link ${isActive ? 'sidebar-link-active' : ''}`}
            end={end}
            key={`${to}-${label}`}
            onClick={onClose}
            title={collapsed ? label : undefined}
            to={to}
          >
            <Icon aria-hidden="true" size={18} />
            {!collapsed ? <span>{label}</span> : null}
          </NavLink>
        ))}
      </nav>
      <button
        aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
        className="sidebar-collapse"
        onClick={() => setCollapsed((value) => !value)}
        type="button"
      >
        {collapsed ? <ChevronRight aria-hidden="true" size={17} /> : <ChevronLeft aria-hidden="true" size={17} />}
        {!collapsed ? <span>Collapse menu</span> : null}
      </button>
    </aside>
  )
}
