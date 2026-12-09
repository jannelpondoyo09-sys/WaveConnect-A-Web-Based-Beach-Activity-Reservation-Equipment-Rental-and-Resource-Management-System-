import { useQuery } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { getActivityScheduleDates } from '../api/customer'
import { localDateString } from '../lib/format'

export function ScheduleCalendar({
  activityId,
  value,
  onChange,
}: {
  activityId: number
  value: string
  onChange: (date: string) => void
}) {
  const [month, setMonth] = useState(() => {
    const selected = new Date(`${value || localDateString(new Date())}T12:00:00`)
    return new Date(selected.getFullYear(), selected.getMonth(), 1)
  })

  const monthKey = `${month.getFullYear()}-${String(month.getMonth() + 1).padStart(2, '0')}`
  const today = localDateString(new Date())
  const datesQuery = useQuery({
    queryKey: ['activity-schedule-dates', activityId, monthKey],
    queryFn: () => getActivityScheduleDates(activityId, monthKey),
  })

  const openDates = useMemo(
    () => new Map((datesQuery.data?.items ?? []).map((item) => [item.date, item])),
    [datesQuery.data],
  )
  useEffect(() => {
    if (datesQuery.isLoading || !datesQuery.data || value.slice(0, 7) !== monthKey || openDates.has(value)) return

    const nextOpenDate = datesQuery.data.items.find((item) => item.date >= today)
    if (nextOpenDate) onChange(nextOpenDate.date)
  }, [datesQuery.data, datesQuery.isLoading, monthKey, onChange, openDates, today, value])

  const firstDay = month.getDay()
  const daysInMonth = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate()
  const cells = Array.from({ length: firstDay + daysInMonth }, (_, index) =>
    index < firstDay ? null : index - firstDay + 1,
  )

  function moveMonth(delta: number) {
    setMonth((current) => new Date(current.getFullYear(), current.getMonth() + delta, 1))
  }

  return (
    <div className="schedule-calendar">
      <div className="schedule-calendar-header">
        <button aria-label="Previous month" className="icon-button" onClick={() => moveMonth(-1)} type="button">
          <ChevronLeft aria-hidden="true" size={18} />
        </button>
        <strong>
          {month.toLocaleDateString('en-PH', { month: 'long', year: 'numeric' })}
        </strong>
        <button aria-label="Next month" className="icon-button" onClick={() => moveMonth(1)} type="button">
          <ChevronRight aria-hidden="true" size={18} />
        </button>
      </div>
      <div aria-label="Calendar" className="schedule-calendar-grid" role="grid">
        {['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map((day) => (
          <span className="schedule-calendar-weekday" key={day}>{day}</span>
        ))}
        {cells.map((day, index) => {
          if (!day) return <span aria-hidden="true" key={`empty-${index}`} />
          const date = `${monthKey}-${String(day).padStart(2, '0')}`
          const session = openDates.get(date)
          const disabled = date < today || !session
          return (
            <button
              aria-label={`${date}${session ? `, ${session.open_spots} open spots` : ', no open sessions'}`}
              aria-selected={value === date}
              className={`schedule-calendar-day ${session ? 'has-sessions' : ''} ${value === date ? 'is-selected' : ''}`}
              disabled={disabled}
              key={date}
              onClick={() => onChange(date)}
              role="gridcell"
              type="button"
            >
              <span>{day}</span>
              {session ? <small>{session.open_spots} spots</small> : null}
            </button>
          )
        })}
      </div>
      {datesQuery.isError ? (
        <p className="field-message field-error">Could not load session dates.</p>
      ) : null}
      {!datesQuery.isLoading && (datesQuery.data?.items.length ?? 0) === 0 ? (
        <p className="form-alert" role="status">
          {datesQuery.data?.next_date
            ? `No open sessions this month. The next session is ${datesQuery.data.next_date}.`
            : 'No future sessions have open capacity for this activity. Please choose another activity or check back later.'}
        </p>
      ) : null}
    </div>
  )
}
