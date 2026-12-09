import axios from 'axios'
import { createContext, useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { api } from '../api/client'
import { clearAccessToken, getAccessToken, onUnauthorized, setAccessToken } from './authStorage'

export type UserRole = 'customer' | 'staff' | 'admin'

export interface AuthUser {
  id: number
  name: string
  full_name: string
  first_name: string
  middle_name: string | null
  last_name: string
  suffix: string | null
  email: string
  phone: string | null
  role: UserRole
}

interface ApiEnvelope<T> {
  data: T
}

interface AuthContextValue {
  user: AuthUser | null
  role: UserRole | null
  isLoading: boolean
  error: string | null
  login: (credentials: { email: string; password: string }) => Promise<AuthUser>
  register: (details: {
    first_name: string
    middle_name: string
    last_name: string
    suffix: string
    email: string
    phone: string
    password: string
    password_confirmation: string
  }) => Promise<AuthUser>
  logout: () => Promise<void>
  refreshUser: () => Promise<void>
  clearError: () => void
}

export const AuthContext = createContext<AuthContextValue | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null)
  const [isLoading, setIsLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const hasAuthenticatedSession = useRef(Boolean(getAccessToken()))

  const clearError = useCallback(() => setError(null), [])

  const refreshUser = useCallback(async () => {
    if (!getAccessToken()) {
      hasAuthenticatedSession.current = false
      setUser(null)
      setIsLoading(false)
      return
    }

    setIsLoading(true)
    setError(null)

    try {
      const response = await api.get<ApiEnvelope<{ user: AuthUser }>>('/auth/me')
      setUser(response.data.data.user)
      hasAuthenticatedSession.current = true
    } finally {
      setIsLoading(false)
    }
  }, [])

  const login = useCallback(async (credentials: { email: string; password: string }) => {
    clearAccessToken()
    hasAuthenticatedSession.current = false
    setUser(null)
    setIsLoading(true)
    setError(null)

    try {
      const response = await api.post<ApiEnvelope<{ user: AuthUser; token: string }>>('/auth/login', credentials)
      setAccessToken(response.data.data.token)
      setUser(response.data.data.user)
      hasAuthenticatedSession.current = true
      return response.data.data.user
    } finally {
      setIsLoading(false)
    }
  }, [])

  const register = useCallback(async (details: {
    first_name: string
    middle_name: string
    last_name: string
    suffix: string
    email: string
    phone: string
    password: string
    password_confirmation: string
  }) => {
    clearAccessToken()
    hasAuthenticatedSession.current = false
    setUser(null)
    setIsLoading(true)
    setError(null)

    try {
      const response = await api.post<ApiEnvelope<{ user: AuthUser; token: string }>>('/auth/register', details)
      setAccessToken(response.data.data.token)
      setUser(response.data.data.user)
      hasAuthenticatedSession.current = true
      return response.data.data.user
    } finally {
      setIsLoading(false)
    }
  }, [])

  const logout = useCallback(async () => {
    try {
      if (getAccessToken()) {
        await api.post('/auth/logout')
      }
    } finally {
      clearAccessToken()
      hasAuthenticatedSession.current = false
      setUser(null)
      setError(null)
    }
  }, [])

  useEffect(() => onUnauthorized(() => {
    if (!hasAuthenticatedSession.current) return

    clearAccessToken()
    hasAuthenticatedSession.current = false
    setUser(null)
    setError('Your session has expired. Please sign in again.')
  }), [])

  useEffect(() => {
    void refreshUser().catch((requestError: unknown) => {
      if (!(axios.isAxiosError(requestError) && requestError.response?.status === 401)) {
        setError('Unable to verify your session. Check your connection and try again.')
      }
    })
  }, [refreshUser])

  const value = useMemo<AuthContextValue>(() => ({
    user,
    role: user?.role ?? null,
    isLoading,
    error,
    login,
    register,
    logout,
    refreshUser,
    clearError,
  }), [clearError, error, isLoading, login, logout, refreshUser, register, user])

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
