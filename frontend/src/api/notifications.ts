import { api } from './client'

interface ApiEnvelope<T> {
  data: T
}

export interface AppNotification {
  id: string
  event: string
  title: string
  message: string
  url: string
  icon: string
  related_type: string | null
  related_id: string | number | null
  read_at: string | null
  created_at: string | null
}

export interface NotificationPage {
  items: AppNotification[]
  pagination: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}

export async function getUnreadNotificationCount() {
  const response = await api.get<ApiEnvelope<{ count: number }>>('/notifications/unread-count')
  return response.data.data.count
}

export async function getNotifications(options: { unread?: boolean; page?: number; per_page?: number } = {}) {
  const { unread, ...pagination } = options
  const response = await api.get<ApiEnvelope<NotificationPage>>('/notifications', {
    params: { ...pagination, ...(unread === undefined ? {} : { unread: unread ? 1 : 0 }) },
  })
  return response.data.data
}

export async function markNotificationRead(notificationId: string) {
  await api.patch(`/notifications/${encodeURIComponent(notificationId)}/read`)
}

export async function markAllNotificationsRead() {
  await api.patch('/notifications/read-all')
}

export async function deleteNotification(notificationId: string) {
  await api.delete(`/notifications/${encodeURIComponent(notificationId)}`)
}
