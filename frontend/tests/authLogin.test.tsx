import axios, { type AxiosResponse } from 'axios'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../src/api/client'
import { LoginPage } from '../src/pages/LoginPage'
import { AuthProvider } from '../src/lib/AuthContext'
import { clearAccessToken, getAccessToken, onUnauthorized, setAccessToken } from '../src/lib/authStorage'

const user = {
  id: 8,
  name: 'Noel Staff',
  full_name: 'Noel Staff',
  first_name: 'Noel',
  middle_name: null,
  last_name: 'Staff',
  suffix: null,
  email: 'staff@waveconnect.test',
  phone: null,
  role: 'staff' as const,
}

const originalAdapter = api.defaults.adapter
let requestConfig: Parameters<NonNullable<typeof api.defaults.adapter>>[0] | undefined
const localStorageData = new Map<string, string>()
const localStorageMock = {
  getItem: (key: string) => localStorageData.get(key) ?? null,
  setItem: (key: string, value: string) => localStorageData.set(key, value),
  removeItem: (key: string) => localStorageData.delete(key),
  clear: () => localStorageData.clear(),
}

function installResponse(data: unknown, status = 200) {
  api.defaults.adapter = async (config) => {
    requestConfig = config
    const response: AxiosResponse = {
      data,
      status,
      statusText: status === 401 ? 'Unauthorized' : 'OK',
      headers: {},
      config,
    }

    if (status >= 400) {
      throw new axios.AxiosError(
        `Request failed with status code ${status}`,
        status === 401 ? 'ERR_BAD_REQUEST' : 'ERR_BAD_RESPONSE',
        config,
        undefined,
        response,
      )
    }

    return response
  }
}

function renderLogin() {
  return render(
    <AuthProvider>
      <MemoryRouter initialEntries={['/login']}>
        <Routes>
          <Route element={<LoginPage />} path="/login" />
          <Route element={<h1>Staff dashboard</h1>} path="/staff" />
          <Route element={<h1>Customer home</h1>} path="/customer" />
          <Route element={<h1>Admin dashboard</h1>} path="/admin" />
        </Routes>
      </MemoryRouter>
    </AuthProvider>,
  )
}

describe('login session handling', () => {
  beforeEach(() => {
    Object.defineProperty(window, 'localStorage', {
      configurable: true,
      value: localStorageMock as Storage,
    })
    localStorageData.clear()
    clearAccessToken()
    requestConfig = undefined
  })

  afterEach(() => {
    clearAccessToken()
    api.defaults.adapter = originalAdapter
  })

  it('shows invalid credentials without turning the login 401 into an expired session', async () => {
    installResponse({
      success: false,
      message: 'The provided credentials are incorrect.',
      data: null,
      errors: { email: ['The provided credentials are incorrect.'] },
    }, 401)
    const onExpired = vi.fn()
    const stopListening = onUnauthorized(onExpired)
    const userInteraction = userEvent.setup()
    renderLogin()

    await userInteraction.type(screen.getByRole('textbox', { name: 'Email address' }), 'staff@waveconnect.test')
    await userInteraction.type(screen.getByLabelText('Password'), 'incorrect-password')
    await userInteraction.click(screen.getByRole('button', { name: /sign in/i }))

    expect(await screen.findByText('Invalid email or password.')).toBeTruthy()
    expect(screen.queryByText('Your session has expired. Please sign in again.')).toBeNull()
    expect(onExpired).not.toHaveBeenCalled()
    expect(requestConfig?.url).toBe('/auth/login')
    expect(requestConfig?.headers.get('Authorization')).toBeUndefined()
    expect(getAccessToken()).toBeNull()
    stopListening()
  })

  it('stores the returned token and navigates to the role dashboard after successful login', async () => {
    installResponse({
      success: true,
      message: 'Logged in successfully.',
      data: { user, token: 'new-access-token' },
      errors: null,
    })
    const userInteraction = userEvent.setup()
    renderLogin()

    await userInteraction.type(screen.getByRole('textbox', { name: 'Email address' }), user.email)
    await userInteraction.type(screen.getByLabelText('Password'), 'valid-demo-password')
    await userInteraction.click(screen.getByRole('button', { name: /sign in/i }))

    expect(await screen.findByRole('heading', { name: 'Staff dashboard' })).toBeTruthy()
    await waitFor(() => expect(getAccessToken()).toBe('new-access-token'))
  })

  it('reports an actionable message when the backend cannot be reached', async () => {
    api.defaults.adapter = async (config) => {
      requestConfig = config
      throw new axios.AxiosError('Network Error', 'ERR_NETWORK', config)
    }
    const userInteraction = userEvent.setup()
    renderLogin()

    await userInteraction.type(screen.getByRole('textbox', { name: 'Email address' }), user.email)
    await userInteraction.type(screen.getByLabelText('Password'), 'valid-demo-password')
    await userInteraction.click(screen.getByRole('button', { name: /sign in/i }))

    expect(await screen.findByText(
      'Cannot reach the server. Check that the WaveConnect backend is running and try again.',
    )).toBeTruthy()
    expect(getAccessToken()).toBeNull()
  })

  it('only treats a protected request 401 as an expired authenticated session', async () => {
    setAccessToken('existing-access-token')
    installResponse({ message: 'Unauthenticated.' }, 401)
    const onExpired = vi.fn()
    const stopListening = onUnauthorized(onExpired)

    await expect(api.get('/auth/me')).rejects.toMatchObject({ response: { status: 401 } })

    expect(onExpired).toHaveBeenCalledTimes(1)
    expect(getAccessToken()).toBeNull()
    stopListening()
  })
})
