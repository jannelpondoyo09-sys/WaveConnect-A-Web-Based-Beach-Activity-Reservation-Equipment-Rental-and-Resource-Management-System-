import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { getNotifications, getUnreadNotificationCount } from '../src/api/notifications'
import { App } from '../src/App'
import { ToastProvider } from '../src/components/Toast'
import { AuthContext, type AuthUser, type UserRole } from '../src/lib/AuthContext'

vi.mock('../src/api/notifications', () => ({
  deleteNotification: vi.fn(),
  getNotifications: vi.fn(),
  getUnreadNotificationCount: vi.fn(),
  markAllNotificationsRead: vi.fn(),
  markNotificationRead: vi.fn(),
}))

function authValue(role: UserRole) {
  const user: AuthUser = {
    id: 8,
    name: role === 'admin' ? 'Ava Admin' : 'Noel Staff',
    full_name: role === 'admin' ? 'Ava Admin' : 'Noel Staff',
    first_name: role === 'admin' ? 'Ava' : 'Noel',
    middle_name: null,
    last_name: role === 'admin' ? 'Admin' : 'Staff',
    suffix: null,
    email: `${role}@waveconnect.test`,
    phone: null,
    role,
  }

  return {
    user,
    role,
    isLoading: false,
    error: null,
    login: async () => user,
    register: async () => user,
    logout: async () => undefined,
    refreshUser: async () => undefined,
  }
}

function renderNotifications(role: UserRole) {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })

  return render(
    <QueryClientProvider client={queryClient}>
      <ToastProvider>
        <AuthContext.Provider value={authValue(role)}>
          <MemoryRouter initialEntries={['/notifications']}>
            <App />
          </MemoryRouter>
        </AuthContext.Provider>
      </ToastProvider>
    </QueryClientProvider>,
  )
}

describe('notifications route access', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    Object.defineProperty(window, 'matchMedia', {
      writable: true,
      value: vi.fn().mockImplementation((query: string) => ({
        matches: false,
        media: query,
        onchange: null,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
        addListener: vi.fn(),
        removeListener: vi.fn(),
        dispatchEvent: vi.fn(),
      })),
    })
    vi.mocked(getNotifications).mockResolvedValue({
      items: [],
      pagination: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
    })
    vi.mocked(getUnreadNotificationCount).mockResolvedValue(0)
  })

  it.each([
    ['staff', 'Walk-in'],
    ['admin', 'Revenue'],
  ] as const)('renders the notification page in the %s workspace', async (role, workspaceItem) => {
    renderNotifications(role)

    expect(await screen.findByRole('heading', { name: 'Notifications' })).toBeTruthy()
    expect(screen.getByRole('link', { name: workspaceItem })).toBeTruthy()
    expect(screen.getByRole('link', { name: 'Notifications' })).toBeTruthy()
    expect(screen.getByRole('link', { name: 'Back to workspace' })).toBeTruthy()
    expect(await screen.findByText("You're all caught up")).toBeTruthy()
  })
})
