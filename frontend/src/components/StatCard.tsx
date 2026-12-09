import type { ComponentType } from 'react'
import type { LucideProps } from 'lucide-react'
import { Skeleton } from './Skeleton'

interface StatCardProps {
  label: string
  value: string
  change?: string
  icon: ComponentType<LucideProps>
  tone?: 'teal' | 'coral' | 'blue' | 'green'
  isLoading?: boolean
  error?: string
}

export function StatCard({ change, error, icon: Icon, isLoading = false, label, tone = 'teal', value }: StatCardProps) {
  if (isLoading) {
    return (
      <article aria-busy="true" className="stat-card stat-card-loading">
        <Skeleton height="2.3rem" rounded width="2.3rem" />
        <div><Skeleton height=".75rem" width="5.5rem" /><Skeleton height="1.25rem" width="4rem" /></div>
      </article>
    )
  }

  if (error) {
    return (
      <article aria-label={`${label} unavailable`} className="stat-card stat-card-error">
        <Icon aria-hidden="true" size={20} />
        <div><p>{label}</p><strong>Unavailable</strong><span>{error}</span></div>
      </article>
    )
  }

  return (
    <article className="stat-card">
      <div className={`stat-icon stat-icon-${tone}`}><Icon aria-hidden="true" size={20} /></div>
      <div className="stat-copy">
        <p>{label}</p>
        <strong>{value}</strong>
        {change ? <span>{change}</span> : null}
      </div>
    </article>
  )
}
