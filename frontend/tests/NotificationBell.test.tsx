import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, useLocation } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { NotificationBell } from '../src/components/NotificationBell'
import { ToastProvider } from '../src/components/Toast'
import type { AppNotification } from '../src/api/notifications'
import {
  getNotifications,
  getUnreadNotificationCount,
  markNotificationRead,
} from '../src/api/notifications'

vi.mock('../src/api/notifications', () => ({
  deleteNotification: vi.fn(),
  getNotifications: vi.fn(),
  getUnreadNotificationCount: vi.fn(),
  markAllNotificationsRead: vi.fn(),
  markNotificationRead: vi.fn(),
}))

const notification: AppNotification = {
  id: 'notice-1',
  event: 'reservation.confirmed',
  title: 'Reservation confirmed',
  message: 'Your reservation has been confirmed.',
  url: '/bookings',
  icon: 'calendar',
  related_type: 'reservation',
  related_id: 3,
  read_at: null,
  created_at: new Date().toISOString(),
}

function CurrentPath() {
  const location = useLocation()
  return <span data-testid="current-path">{location.pathname}</span>
}

function renderBell() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })

  return render(
    <QueryClientProvider client={queryClient}>
      <ToastProvider>
        <MemoryRouter initialEntries={['/bookings']}>
          <NotificationBell />
          <CurrentPath />
        </MemoryRouter>
      </ToastProvider>
    </QueryClientProvider>,
  )
}

describe('NotificationBell', () => {
  beforeEach(() => {
    vi.mocked(getUnreadNotificationCount).mockResolvedValue(1)
    vi.mocked(getNotifications).mockResolvedValue({
      items: [notification],
      pagination: { current_page: 1, last_page: 1, per_page: 5, total: 1 },
    })
    vi.mocked(markNotificationRead).mockResolvedValue()
  })

  it('shows unread count and loads a recent notification when opened', async () => {
    renderBell()
    const trigger = await screen.findByRole('button', { name: 'Notifications, 1 unread' })

    fireEvent.click(trigger)
    expect(await screen.findByRole('dialog', { name: 'Recent notifications' })).toBeTruthy()
    expect(await screen.findByText('Reservation confirmed')).toBeTruthy()
    expect(getUnreadNotificationCount).toHaveBeenCalled()
    expect(getNotifications).toHaveBeenCalled()
  })

  it('marks a notification read and navigates to its related page', async () => {
    renderBell()
    fireEvent.click(await screen.findByRole('button', { name: 'Notifications, 1 unread' }))
    fireEvent.click(await screen.findByText('Reservation confirmed'))

    await waitFor(() => expect(vi.mocked(markNotificationRead).mock.calls[0]?.[0]).toBe('notice-1'))
    await waitFor(() => expect(screen.getByTestId('current-path').textContent).toBe('/bookings'))
  })
})
