import { CheckCircle2, Info, X, XCircle } from 'lucide-react'
import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react'

type ToastKind = 'success' | 'error' | 'info'

interface ToastMessage {
  id: number
  kind: ToastKind
  message: string
}

interface ToastContextValue {
  success: (message: string) => void
  error: (message: string) => void
  info: (message: string) => void
}

const ToastContext = createContext<ToastContextValue | null>(null)
let nextToastId = 0

export function ToastProvider({ children }: { children: ReactNode }) {
  const [toasts, setToasts] = useState<ToastMessage[]>([])
  const timers = useRef<number[]>([])

  const dismiss = useCallback((id: number) => {
    setToasts((items) => items.filter((toast) => toast.id !== id))
  }, [])

  const notify = useCallback((kind: ToastKind, message: string) => {
    const id = ++nextToastId
    setToasts((items) => [...items, { id, kind, message }])
    timers.current.push(window.setTimeout(() => dismiss(id), 4500))
  }, [dismiss])

  useEffect(() => () => timers.current.forEach(window.clearTimeout), [])

  const value = {
    success: (message: string) => notify('success', message),
    error: (message: string) => notify('error', message),
    info: (message: string) => notify('info', message),
  }

  return (
    <ToastContext.Provider value={value}>
      {children}
      <div aria-label="Notifications" aria-live="polite" className="toast-stack" role="status">
        {toasts.map((toast) => {
          const Icon = toast.kind === 'success' ? CheckCircle2 : toast.kind === 'error' ? XCircle : Info

          return (
            <div className={`toast toast-${toast.kind}`} key={toast.id}>
              <Icon aria-hidden="true" size={19} />
              <p>{toast.message}</p>
              <button aria-label="Dismiss notification" className="toast-dismiss" onClick={() => dismiss(toast.id)} type="button">
                <X aria-hidden="true" size={16} />
              </button>
            </div>
          )
        })}
      </div>
    </ToastContext.Provider>
  )
}

export function useToast() {
  const context = useContext(ToastContext)

  if (!context) {
    throw new Error('useToast must be used within ToastProvider.')
  }

  return context
}
