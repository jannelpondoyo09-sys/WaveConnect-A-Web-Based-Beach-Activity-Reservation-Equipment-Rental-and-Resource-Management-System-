import { useQuery } from '@tanstack/react-query'
import { ArrowLeft, ArrowRight, Clock3, MapPin, Users } from 'lucide-react'
import { Link, useParams } from 'react-router-dom'
import { getActivity, getActivitySchedules } from '../api/customer'
import { EmptyState } from '../components/EmptyState'
import { QueryError } from '../components/QueryError'
import { Skeleton } from '../components/Skeleton'
import { StatusChip } from '../components/StatusChip'
import { formatCurrency, formatScheduleRange, formatType, dateAfterDays } from '../lib/format'

export function ActivityDetailPage() {
  const activityId = Number(useParams().activityId)
  const scheduleDate = dateAfterDays(1)
  const activityQuery = useQuery({
    queryKey: ['activity', activityId],
    queryFn: () => getActivity(activityId),
    enabled: Number.isInteger(activityId) && activityId > 0,
  })
  const schedulesQuery = useQuery({
    queryKey: ['activity-schedules', activityId, scheduleDate],
    queryFn: () => getActivitySchedules(activityId, scheduleDate),
    enabled: Number.isInteger(activityId) && activityId > 0,
  })
  const activity = activityQuery.data
  const schedules = schedulesQuery.data?.items.filter((schedule) => schedule.remaining_capacity > 0) ?? []

  if (!Number.isInteger(activityId) || activityId < 1) {
    return <EmptyState description="Choose an activity from the list to see more details." title="Activity not found" />
  }

  if (activityQuery.isLoading) {
    return (
      <div aria-busy="true" className="page-section detail-skeleton">
        <Skeleton height="22rem" />
        <Skeleton height="2rem" width="50%" />
        <Skeleton height="1rem" width="75%" />
      </div>
    )
  }

  if (activityQuery.isError) {
    return <div className="page-section"><QueryError error={activityQuery.error} onRetry={() => void activityQuery.refetch()} /></div>
  }

  if (!activity) {
    return <EmptyState description="This activity may no longer be available." title="Activity not found" />
  }

  return (
    <div className="page-section activity-detail-page">
      <Link className="back-link" to="/activities"><ArrowLeft aria-hidden="true" size={16} /> All activities</Link>
      <div className="activity-detail-hero">
        <img alt="" onError={(event) => { event.currentTarget.src = '/images/dahican-beach.jpg' }} src={activity.image_url ?? '/images/dahican-beach.jpg'} />
        <div className="activity-detail-overlay">
          <StatusChip status={activity.type} />
          <h1>{activity.name}</h1>
          <p><MapPin aria-hidden="true" size={16} /> Dahican Beach, Mati City</p>
        </div>
      </div>
      <div className="activity-detail-grid">
        <section className="activity-detail-copy">
          <p className="eyebrow">{formatType(activity.type)} · Small group experience</p>
          <h2>A little more time on the water</h2>
          <p>{activity.description}</p>
          <div className="activity-detail-facts">
            <span><Clock3 aria-hidden="true" size={17} /> {activity.duration_minutes} minutes</span>
            <span><Users aria-hidden="true" size={17} /> Up to {activity.max_participants} guests</span>
          </div>
          <div className="activity-detail-price">
            <strong>{formatCurrency(activity.price)}</strong>
            <span>per person</span>
          </div>
          <Link className="button button-primary" to={`/activities/${activity.id}/book`}>
            Choose a time <ArrowRight aria-hidden="true" size={17} />
          </Link>
        </section>
        <aside aria-labelledby="availability-title" className="activity-availability-card">
          <p className="eyebrow">Plan ahead</p>
          <h2 id="availability-title">Next available times</h2>
          <p>Open sessions for {new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium' }).format(new Date(`${scheduleDate}T12:00:00`))}</p>
          {schedulesQuery.isLoading ? (
            <div aria-busy="true" className="schedule-preview-list">
              <Skeleton height="3.5rem" />
              <Skeleton height="3.5rem" />
            </div>
          ) : schedulesQuery.isError ? (
            <QueryError error={schedulesQuery.error} onRetry={() => void schedulesQuery.refetch()} />
          ) : schedules.length === 0 ? (
            <EmptyState description="Choose another day to find an open time." title="No open sessions tomorrow" />
          ) : (
            <ul className="schedule-preview-list">
              {schedules.slice(0, 3).map((schedule) => (
                <li key={schedule.id}>
                  <span>{formatScheduleRange(schedule.date, schedule.start_time, schedule.end_time)}</span>
                  <span>{schedule.remaining_capacity} spots</span>
                </li>
              ))}
            </ul>
          )}
          <Link className="text-link" to={`/activities/${activity.id}/book`}>View all available times <ArrowRight aria-hidden="true" size={15} /></Link>
        </aside>
      </div>
    </div>
  )
}
