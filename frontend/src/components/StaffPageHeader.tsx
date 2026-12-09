import type { ReactNode } from 'react'

export function StaffPageHeader({
  actions,
  description,
  eyebrow = 'Staff workspace',
  title,
}: {
  actions?: ReactNode
  description: string
  eyebrow?: string
  title: string
}) {
  return (
    <header className="staff-page-heading">
      <div>
        <p className="eyebrow">{eyebrow}</p>
        <h1>{title}</h1>
        <p>{description}</p>
      </div>
      {actions ? <div className="staff-page-actions">{actions}</div> : null}
    </header>
  )
}
