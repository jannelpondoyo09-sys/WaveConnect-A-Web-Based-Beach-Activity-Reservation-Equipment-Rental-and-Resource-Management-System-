import axios from 'axios'
import { clearAccessToken, getAccessToken, notifyUnauthorized } from '../lib/authStorage'

export const api = axios.create({
  adapter: 'fetch',
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api/v1',
  withCredentials: false,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

function isLoginOrRegistrationRequest(config: { baseURL?: string; url?: string }): boolean {
  const path = `${config.baseURL ?? ''}${config.url ?? ''}`.split('?', 1)[0]

  return /\/auth\/(?:login|register)\/?$/.test(path)
} 
// Axios interceptors 
api.interceptors.request.use((config) => {
  if (typeof FormData !== 'undefined' && config.data instanceof FormData) {
    config.headers.delete('Content-Type')
  }

  if (isLoginOrRegistrationRequest(config)) {
    return config
  }

  const token = getAccessToken()
// Authorization header as a Bearer token
  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }

  return config
})

api.interceptors.response.use(
  (response) => response,
  (error: unknown) => {
    if (
      axios.isAxiosError(error)
      && error.response?.status === 401
      && !isLoginOrRegistrationRequest(error.config ?? {})
    ) {
      clearAccessToken()
      notifyUnauthorized()
    }

    return Promise.reject(error)
  },
)
