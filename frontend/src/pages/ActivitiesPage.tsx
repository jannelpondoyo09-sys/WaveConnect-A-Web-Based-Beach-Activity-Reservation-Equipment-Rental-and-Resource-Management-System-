import { useQueries, useQuery } from '@tanstack/react-query'
import { Search } from 'lucide-react'
import { useMemo, useState } from 'react'
import { getActivities, getActivitySchedules } from '../api/customer'
import { ActivityCard } from '../components/ActivityCard'
import { ActivityCardSkeleton } from '../components/ActivityCardSkeleton'
import { DatePicker, Input, Select } from '../components/FormFields'
import { EmptyState } from '../components/EmptyState'
import { QueryError } from '../components/QueryError'
import { localDateString } from '../lib/format'

export function ActivitiesPage() {
  const [activityType, setActivityType] = useState('')
  const [maxPrice, setMaxPrice] = useState('')
  const [date, setDate] = useState('')
  const allActivitiesQuery = useQuery({
    queryKey: ['activities', 'filters'],
    queryFn: () => getActivities(),
  })
  const activitiesQuery = useQuery({
    queryKey: ['activities', { activityType, maxPrice }],
    queryFn: () => getActivities({
      ...(activityType ? { type: activityType } : {}),
      ...(maxPrice ? { max_price: Number(maxPrice) } : {}),
    }),
  })
  const activities = activitiesQuery.data?.items ?? []
  const scheduleQueries = useQueries({
    queries: date
      ? activities.map((activity) => ({
          queryKey: ['activity-schedules', activity.id, date],
          queryFn: () => getActivitySchedules(activity.id, date),
        }))
      : [],
  })
  const matchingScheduleIds = useMemo(() => new Set(
    scheduleQueries.flatMap((query, index) => (
      query.data?.items.some((schedule) => schedule.remaining_capacity > 0) ? [activities[index]?.id] : []
    )),
  ), [activities, scheduleQueries])
  const visibleActivities = date ? activities.filter((activity) => matchingScheduleIds.has(activity.id)) : activities
  const activityTypes = [...new Set((allActivitiesQuery.data?.items ?? []).map((activity) => activity.type))].sort()
  const scheduleError = scheduleQueries.find((query) => query.isError)

  return (
    <div className="page-section customer-page">
      <div className="page-title-block">
        <p className="eyebrow">Find your next experience</p>
        <h1>Activities on the coast</h1>
        <p>Choose an activity, find a time, and reserve your spot at Dahican.</p>
      </div>

      <section aria-label="Filter activities" className="activity-filters">
        <Select
          label="Activity type"
          onChange={(event) => setActivityType(event.target.value)}
          options={[
            { label: 'All types', value: '' },
            ...activityTypes.map((type) => ({ label: type.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase()), value: type })),
          ]}
          value={activityType}
        />
        <Input
          label="Maximum price (PHP)"
          min="0"
          onChange={(event) => setMaxPrice(event.target.value)}
          placeholder="Any price"
          type="number"
          value={maxPrice}
        />
        <DatePicker
          label="Available on"
          min={localDateString(new Date())}
          onChange={(event) => setDate(event.target.value)}
          value={date}
        />
      </section>

      {allActivitiesQuery.isError ? (
        <QueryError error={allActivitiesQuery.error} onRetry={() => void allActivitiesQuery.refetch()} title="Activity filters are unavailable." />
      ) : activitiesQuery.isLoading || (date && scheduleQueries.some((query) => query.isLoading)) ? (
        <div aria-busy="true" className="activity-grid">
          {Array.from({ length: 3 }, (_, index) => <ActivityCardSkeleton key={index} />)}
        </div>
      ) : activitiesQuery.isError ? (
        <QueryError error={activitiesQuery.error} onRetry={() => void activitiesQuery.refetch()} />
      ) : scheduleError ? (
        <QueryError error={scheduleError.error} onRetry={() => void scheduleError.refetch()} title="We could not check that date." />
      ) : visibleActivities.length === 0 ? (
        <EmptyState
          description={date ? 'Try another day or clear the date filter to see all activities.' : 'Try changing your filters or check back soon.'}
          icon={<Search aria-hidden="true" size={23} />}
          title="No activities match those filters"
        />
      ) : (
        <div className="activity-grid">
          {visibleActivities.map((activity) => <ActivityCard activity={activity} key={activity.id} />)}
        </div>
      )}
    </div>
  )
}

