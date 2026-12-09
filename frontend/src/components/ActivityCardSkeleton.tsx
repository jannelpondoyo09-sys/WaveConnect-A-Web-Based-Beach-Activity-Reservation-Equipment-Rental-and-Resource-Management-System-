import { Skeleton } from './Skeleton'

export function ActivityCardSkeleton() {
  return (
    <div aria-hidden="true" className="activity-card activity-card-skeleton">
      <Skeleton className="activity-card-image-skeleton" height="12rem" />
      <div className="activity-card-content">
        <Skeleton height="1.4rem" width="72%" />
        <Skeleton height="1rem" />
        <Skeleton height="1rem" width="55%" />
      </div>
    </div>
  )
}
