const tokenKey = 'waveconnect.access-token'
const unauthorizedEvent = 'waveconnect:unauthorized'

export function getAccessToken(): string | null {
  return window.localStorage.getItem(tokenKey)
}

export function setAccessToken(token: string): void {
  window.localStorage.setItem(tokenKey, token)
}

export function clearAccessToken(): void {
  window.localStorage.removeItem(tokenKey)
}

export function notifyUnauthorized(): void {
  window.dispatchEvent(new Event(unauthorizedEvent))
}

export function onUnauthorized(callback: () => void): () => void {
  window.addEventListener(unauthorizedEvent, callback)
  return () => window.removeEventListener(unauthorizedEvent, callback)
}
