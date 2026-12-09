import { Bell, CalendarDays, Check, Clock3, Info, PackageCheck, Trash2, Users, X } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate } from 'react-router-dom'
import {
  deleteNotification,
  getNotifications,
  getUnreadNotificationCount,
  markAllNotificationsRead,
  markNotificationRead,
  type AppNotification,
} from '../api/notifications'
import { getApiErrorMessage } from '../api/errors'
import { useToast } from './Toast'
import { Skeleton } from './Skeleton'
import { useAuth } from '../hooks/useAuth'

export const notificationKeys = {
  all: ['notifications'] as const,
  lists: () => [...notificationKeys.all, 'list'] as const,
  list: (unread: boolean, page: number, perPage: number) => [...notificationKeys.lists(), unread, page, perPage] as const,
  unreadCount: () => [...notificationKeys.all, 'unread-count'] as const,
}

function NotificationIcon({ kind }: { kind: string }) {
  const Icon = kind === 'calendar'
    ? CalendarDays
    : kind === 'equipment'
      ? PackageCheck
      : kind === 'users'
          ? Users
          : kind === 'clock'
            ? Clock3
            : kind === 'bell'
              ? Bell
              : Info

  return <Icon aria-hidden="true" size={18} />
}

export function relativeNotificationTime(timestamp: string | null) {
  if (!timestamp) return 'Just now'
  const date = new Date(timestamp)
  if (Number.isNaN(date.getTime())) return 'Just now'

  const seconds = Math.round((date.getTime() - Date.now()) / 1000)
  const units: Array<[Intl.RelativeTimeFormatUnit, number]> = [
    ['year', 31_536_000],
    ['month', 2_592_000],
    ['week', 604_800],
    ['day', 86_400],
    ['hour', 3_600],
    ['minute', 60],
  ]
  const formatter = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' })

  for (const [unit, unitSeconds] of units) {
    if (Math.abs(seconds) >= unitSeconds) return formatter.format(Math.round(seconds / unitSeconds), unit)
  }

  return formatter.format(seconds, 'second')
}

function NotificationRow({
  item,
  onOpen,
  onDelete,
  deleting,
}: {
  item: AppNotification
  onOpen: (item: AppNotification) => void
  onDelete?: (item: AppNotification) => void
  deleting?: boolean
}) {
  return (
    <div className={`notification-row ${item.read_at ? '' : 'notification-row-unread'}`}>
      <button className="notification-open" onClick={() => onOpen(item)} type="button">
        <span className="notification-type-icon"><NotificationIcon kind={item.icon} /></span>
        <span className="notification-copy">
          <strong>{item.title}</strong>
          <span>{item.message}</span>
          <time dateTime={item.created_at ?? undefined}>{relativeNotificationTime(item.created_at)}</time>
        </span>
        {!item.read_at ? <span aria-label="Unread" className="notification-unread-indicator" /> : null}
      </button>
      {onDelete ? (
        <button
          aria-label={`Delete notification: ${item.title}`}
          className="notification-delete icon-button"
          disabled={deleting}
          onClick={() => onDelete(item)}
          type="button"
        >
          <Trash2 aria-hidden="true" size={16} />
        </button>
      ) : null}
    </div>
  )
}

export function NotificationBell() {
  const [open, setOpen] = useState(false)
  const triggerRef = useRef<HTMLButtonElement>(null)
  const latestIdRef = useRef<string | null>(null)
  const previousUnreadCountRef = useRef<number | null>(null)
  const navigate = useNavigate()
  const toast = useToast()
  const queryClient = useQueryClient()
  const countQuery = useQuery({
    queryKey: notificationKeys.unreadCount(),
    queryFn: getUnreadNotificationCount,
    refetchInterval: 20_000,
  })
  const listQuery = useQuery({
    queryKey: notificationKeys.list(false, 1, 5),
    queryFn: () => getNotifications({ per_page: 5 }),
    enabled: open,
    refetchInterval: open ? 20_000 : false,
  })

  const markReadMutation = useMutation({
    mutationFn: markNotificationRead,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: notificationKeys.all }),
    onError: () => toast.error('Could not mark the notification as read. Please try again.'),
  })
  const markAllMutation = useMutation({
    mutationFn: markAllNotificationsRead,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: notificationKeys.all }),
    onError: () => toast.error('Could not mark all notifications as read. Please try again.'),
  })
  useEffect(() => {
    if (!open || !listQuery.data?.items.length) return
    const newest = listQuery.data.items[0]
    if (latestIdRef.current !== null && newest.id !== latestIdRef.current) {
      toast.info(`New notification: ${newest.title}`)
    }
    latestIdRef.current = newest.id
  }, [listQuery.data, open, toast])

  useEffect(() => {
    const unreadCount = countQuery.data
    if (unreadCount === undefined) return
    if (previousUnreadCountRef.current !== null && unreadCount > previousUnreadCountRef.current && !open) {
      toast.info('You have a new notification.')
    }
    previousUnreadCountRef.current = unreadCount
  }, [countQuery.data, open, toast])

  useEffect(() => {
    if (!open) return
    void listQuery.refetch()
  }, [open])

  useEffect(() => {
    if (!open) return
    function closeOnEscape(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        setOpen(false)
        triggerRef.current?.focus()
      }
    }
    document.addEventListener('keydown', closeOnEscape)
    return () => document.removeEventListener('keydown', closeOnEscape)
  }, [open])

  async function openNotification(item: AppNotification) {
    if (!item.read_at) {
      try {
        await markReadMutation.mutateAsync(item.id)
      } catch {
        // The API mutation already reports the failure; navigation should still work.
      }
    }
    setOpen(false)
    navigate(item.url || '/notifications')
  }

  function closePanel() {
    setOpen(false)
    triggerRef.current?.focus()
  }

  const count = countQuery.data ?? 0

  return (
    <div className="notification-bell-wrap">
      <button
        aria-expanded={open}
        aria-haspopup="dialog"
        aria-label={`Notifications${count ? `, ${count} unread` : ''}`}
        className="icon-button notification-button"
        onClick={() => setOpen((value) => !value)}
        ref={triggerRef}
        type="button"
      >
        <Bell aria-hidden="true" size={19} />
        <span
          aria-atomic="true"
          aria-live="polite"
          className={count > 0 ? 'notification-count' : 'sr-only'}
        >
          {count > 0 ? (count > 99 ? '99+' : count) : '0 unread'}
        </span>
      </button>
      {open ? (
        <>
          <button aria-label="Close notifications" className="notification-panel-scrim" onClick={closePanel} tabIndex={-1} type="button" />
          <section aria-label="Recent notifications" className="notification-panel" role="dialog">
            <header className="notification-panel-header">
              <div><h2>Notifications</h2><span>{count} unread</span></div>
              <button aria-label="Close notifications" className="icon-button notification-close" onClick={closePanel} type="button">
                <X aria-hidden="true" size={18} />
              </button>
            </header>
            {count > 0 ? (
              <button
                className="notification-mark-all"
                disabled={markAllMutation.isPending}
                onClick={() => markAllMutation.mutate()}
                type="button"
              >
                <Check aria-hidden="true" size={15} /> Mark all as read
              </button>
            ) : null}
            <div className="notification-panel-list">
              {listQuery.isPending ? (
                <div className="notification-loading" aria-label="Loading notifications">
                  <Skeleton height="4.25rem" />
                  <Skeleton height="4.25rem" />
                  <Skeleton height="4.25rem" />
                </div>
              ) : listQuery.isError ? (
                <div className="notification-error" role="alert">
                  <p>{getApiErrorMessage(listQuery.error, 'Notifications could not be loaded.')}</p>
                  <button className="button button-outline" onClick={() => void listQuery.refetch()} type="button">Retry</button>
                </div>
              ) : listQuery.data.items.length ? (
                listQuery.data.items.map((item) => (
                  <NotificationRow key={item.id} item={item} onOpen={(notification) => void openNotification(notification)} />
                ))
              ) : (
                <p className="notification-empty">You're all caught up.</p>
              )}
            </div>
            <Link className="notification-view-all" onClick={() => setOpen(false)} to="/notifications">View all notifications</Link>
          </section>
        </>
      ) : null}
    </div>
  )
}

export function NotificationsPage() {
  const [unreadOnly, setUnreadOnly] = useState(false)
  const [page, setPage] = useState(1)
  const navigate = useNavigate()
  const { user } = useAuth()
  const toast = useToast()
  const queryClient = useQueryClient()
  const notificationsQuery = useQuery({
    queryKey: notificationKeys.list(unreadOnly, page, 10),
    queryFn: () => getNotifications({ unread: unreadOnly, page, per_page: 10 }),
  })
  const markReadMutation = useMutation({
    mutationFn: markNotificationRead,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: notificationKeys.all }),
    onError: () => toast.error('Could not mark the notification as read. Please try again.'),
  })
  const deleteMutation = useMutation({
    mutationFn: deleteNotification,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: notificationKeys.all }),
    onError: () => toast.error('Could not delete the notification. Please try again.'),
  })

  async function openNotification(item: AppNotification) {
    if (!item.read_at) {
      try {
        await markReadMutation.mutateAsync(item.id)
      } catch {
        // The API mutation already reports the failure; navigation should still work.
      }
    }
    navigate(item.url || '/notifications')
  }

  const data = notificationsQuery.data
  const pages = data?.pagination.last_page ?? 1
  const backTo = user?.role === 'admin'
    ? '/admin'
    : user?.role === 'staff'
      ? '/staff'
      : '/'
  const backLabel = user?.role === 'customer'
    ? 'Back to WaveConnect'
    : 'Back to workspace'

  return (
    <main className="notifications-page">
      <div className="notifications-page-heading">
        <div>
          <p className="eyebrow">Updates</p>
          <h1>Notifications</h1>
          <p>Stay up to date with reservations, rentals, and equipment updates.</p>
        </div>
        <Link className="button button-outline" to={backTo}>{backLabel}</Link>
      </div>
      <section aria-label="Your notifications" className="notifications-card">
        <div aria-label="Notification filters" className="notification-tabs">
          <button
            aria-pressed={!unreadOnly}
            className={!unreadOnly ? 'notification-tab active' : 'notification-tab'}
            onClick={() => { setUnreadOnly(false); setPage(1) }}
            type="button"
          >
            All
          </button>
          <button
            aria-pressed={unreadOnly}
            className={unreadOnly ? 'notification-tab active' : 'notification-tab'}
            onClick={() => { setUnreadOnly(true); setPage(1) }}
            type="button"
          >
            Unread
          </button>
        </div>
        {notificationsQuery.isPending ? (
          <div className="notification-page-loading" aria-label="Loading notifications">
            <Skeleton height="5rem" />
            <Skeleton height="5rem" />
            <Skeleton height="5rem" />
          </div>
        ) : notificationsQuery.isError ? (
          <div className="notification-error" role="alert">
            <p>{getApiErrorMessage(notificationsQuery.error, 'Notifications could not be loaded.')}</p>
            <button className="button button-outline" onClick={() => void notificationsQuery.refetch()} type="button">Retry</button>
          </div>
        ) : data?.items.length ? (
          <>
            <div className="notification-page-list">
              {data.items.map((item) => (
                <NotificationRow
                  deleting={deleteMutation.isPending}
                  item={item}
                  key={item.id}
                  onDelete={(notification) => deleteMutation.mutate(notification.id)}
                  onOpen={(notification) => void openNotification(notification)}
                />
              ))}
            </div>
            <nav aria-label="Notification pages" className="notification-pagination">
              <button className="button button-outline" disabled={page <= 1} onClick={() => setPage((value) => value - 1)} type="button">
                Previous
              </button>
              <span>Page {page} of {pages}</span>
              <button className="button button-outline" disabled={page >= pages} onClick={() => setPage((value) => value + 1)} type="button">
                Next
              </button>
            </nav>
          </>
        ) : (
          <div className="notifications-empty-state">
            <span className="notification-type-icon"><Bell aria-hidden="true" size={20} /></span>
            <h2>You're all caught up</h2>
            <p>New updates will appear here.</p>
          </div>
        )}
      </section>
    </main>
  )
}
