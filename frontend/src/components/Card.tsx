import type { HTMLAttributes, ReactNode } from 'react'

interface CardProps extends HTMLAttributes<HTMLElement> {
  children: ReactNode
  title?: string
  description?: string
  action?: ReactNode
}

export function Card({ action, children, className = '', description, title, ...props }: CardProps) {
  return (
    <section className={`surface-card ${className}`} {...props}>
      {title || description || action ? (
        <header className="surface-card-header">
          <div>
            {title ? <h3 className="surface-card-title">{title}</h3> : null}
            {description ? <p className="surface-card-description">{description}</p> : null}
          </div>
          {action}
        </header>
      ) : null}
      {children}
    </section>
  )
}
