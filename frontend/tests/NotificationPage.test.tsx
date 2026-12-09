import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { getNotifications } from '../src/api/notifications'
import type { AppNotification } from '../src/api/notifications'
import { NotificationsPage } from '../src/components/NotificationBell'
import { ToastProvider } from '../src/components/Toast'
import { AuthContext, type AuthUser } from '../src/lib/AuthContext'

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
  message: 'Your reservation is confirmed.',
  url: '/bookings',
  icon: 'calendar',
  related_type: 'reservation',
  related_id: 12,
  read_at: null,
  created_at: new Date().toISOString(),
}

function renderPage() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })
  const user: AuthUser = {
    id: 1,
    name: 'Noel Staff',
    full_name: 'Noel Staff',
    first_name: 'Noel',
    middle_name: null,
    last_name: 'Staff',
    suffix: null,
    email: 'staff@waveconnect.test',
    phone: null,
    role: 'staff',
  }
  const authValue = {
    user,
    role: 'staff' as const,
    isLoading: false,
    error: null,
    login: async () => user,
    register: async () => user,
    logout: async () => undefined,
    refreshUser: async () => undefined,
  }

  render(
    <QueryClientProvider client={queryClient}>
      <ToastProvider>
        <AuthContext.Provider value={authValue}>
          <MemoryRouter>
            <NotificationsPage />
          </MemoryRouter>
        </AuthContext.Provider>
      </ToastProvider>
    </QueryClientProvider>,
  )

  return queryClient
}

describe('NotificationsPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(getNotifications).mockResolvedValue({
      items: [notification],
      pagination: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
    })
  })

  it('renders the notification list and filters unread items', async () => {
    renderPage()

    expect(await screen.findByText('Reservation confirmed')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Unread' }))

    await waitFor(() => {
      expect(getNotifications).toHaveBeenLastCalledWith({ unread: true, page: 1, per_page: 10 })
    })
  })

  it('shows the caught-up state when the list is empty', async () => {
    vi.mocked(getNotifications).mockResolvedValue({
      items: [],
      pagination: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
    })
    renderPage()

    expect(await screen.findByText("You're all caught up")).toBeTruthy()
  })

  it('shows the real error and retries the failed request', async () => {
    vi.mocked(getNotifications)
      .mockRejectedValueOnce(new Error('The notification service is temporarily unavailable.'))
      .mockResolvedValueOnce({
        items: [notification],
        pagination: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
      })
    renderPage()

    expect(await screen.findByText('The notification service is temporarily unavailable.')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Retry' }))

    expect(await screen.findByText('Reservation confirmed')).toBeTruthy()
    expect(getNotifications).toHaveBeenCalledTimes(2)
  })
})
