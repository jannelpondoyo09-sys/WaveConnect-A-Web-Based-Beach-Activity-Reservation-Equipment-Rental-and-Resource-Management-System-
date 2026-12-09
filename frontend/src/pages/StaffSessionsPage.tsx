import { useQuery } from '@tanstack/react-query'
import { CalendarDays, Clock3, UserRound } from 'lucide-react'
import { useMemo, useState } from 'react'
import { getAllStaffSessions } from '../api/staff'
import { EmptyState } from '../components/EmptyState'
import { QueryError } from '../components/QueryError'
import { Skeleton } from '../components/Skeleton'
import { StaffPageHeader } from '../components/StaffPageHeader'
import { StatusChip } from '../components/StatusChip'
import { Tabs, type TabItem } from '../components/Tabs'
import { beachDateString, formatScheduleRange } from '../lib/format'

export function StaffSessionsPage() {
  const [activeTab, setActiveTab] = useState<'today' | 'upcoming'>('today')
  const sessionsQuery = useQuery({
    queryKey: ['staff-sessions'],
    queryFn: getAllStaffSessions,
    refetchInterval: 30000,
  })
  const today = beachDateString(new Date())
  const sessions = useMemo(() => (sessionsQuery.data ?? []).filter((session) => (
    activeTab === 'today' ? session.date === today : session.date > today
  )), [activeTab, sessionsQuery.data, today])

  function renderSessions() {
    if (sessionsQuery.isLoading) {
      return (
        <div aria-busy="true" className="staff-session-grid">
          {[0, 1, 2].map((item) => <Skeleton height="10rem" key={item} />)}
        </div>
      )
    }

    if (sessionsQuery.isError) {
      return <QueryError error={sessionsQuery.error} onRetry={() => void sessionsQuery.refetch()} title="Assigned sessions could not be loaded." />
    }

    if (sessions.length === 0) {
      return (
        <EmptyState
          description={activeTab === 'today' ? 'There are no instructor sessions scheduled today.' : 'There are no upcoming instructor sessions.'}
          icon={<CalendarDays size={23} />}
          title={activeTab === 'today' ? 'No sessions today' : 'No upcoming sessions'}
        />
      )
    }

    return (
      <div className="staff-session-grid">
        {sessions.map((session) => {
          const participantCount = session.participants.reduce((total, participant) => total + participant.participants, 0)

          return (
            <article className="staff-session-card" key={session.id}>
              <div className="staff-session-card-heading">
                <div>
                  <p className="eyebrow">{formatScheduleRange(session.date, session.start_time, session.end_time)}</p>
                  <h3>{session.activity.name}</h3>
                </div>
                <StatusChip status={session.date === today ? 'today' : 'upcoming'} />
              </div>
              <p className="staff-session-instructor"><UserRound aria-hidden="true" size={15} />{session.instructor?.name ?? 'Instructor unassigned'}</p>
              <p className="staff-session-time"><Clock3 aria-hidden="true" size={15} />{session.start_time.slice(0, 5)}–{session.end_time.slice(0, 5)}</p>
              <div className="staff-session-participants">
                <div>
                  <strong>{participantCount} / {session.capacity}</strong>
                  <span>{participantCount === 1 ? 'participant' : 'participants'}</span>
                </div>
                {session.participants.length ? (
                  <ul>
                    {session.participants.map((participant) => (
                      <li key={participant.reservation_id}>
                        <span>{participant.name}</span>
                        <small>{participant.participants} {participant.participants === 1 ? 'person' : 'people'}</small>
                      </li>
                    ))}
                  </ul>
                ) : <p>No participant reservations are listed.</p>}
              </div>
            </article>
          )
        })}
      </div>
    )
  }

  const items: TabItem[] = [
    { id: 'sessions-today', label: 'Today', content: renderSessions() },
    { id: 'sessions-upcoming', label: 'Upcoming', content: renderSessions() },
  ]

  return (
    <div className="staff-page">
      <StaffPageHeader
        description="Review instructor-led activity sessions and their current participants."
        title="Assigned sessions"
      />
      <Tabs
        items={items}
        label="Session dates"
        onChange={(id) => setActiveTab(id === 'sessions-today' ? 'today' : 'upcoming')}
      />
    </div>
  )
}
