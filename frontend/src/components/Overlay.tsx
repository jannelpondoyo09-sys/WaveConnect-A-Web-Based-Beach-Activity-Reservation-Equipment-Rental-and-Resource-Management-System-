import { X } from 'lucide-react'
import { useEffect, useRef, type ReactNode } from 'react'

interface OverlayProps {
  isOpen: boolean
  onClose: () => void
  title: string
  children: ReactNode
  kind: 'modal' | 'drawer'
}

function DialogOverlay({ children, isOpen, kind, onClose, title }: OverlayProps) {
  const closeButton = useRef<HTMLButtonElement>(null)
  const onCloseRef = useRef(onClose)
  const titleId = `${kind}-title`
  onCloseRef.current = onClose

  useEffect(() => {
    if (!isOpen) return

    const previousFocus = document.activeElement
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    closeButton.current?.focus()

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        onCloseRef.current()
      }

      if (event.key === 'Tab') {
        const focusable = document.querySelectorAll<HTMLElement>(
          '[role="dialog"] button:not([disabled]), [role="dialog"] a[href], [role="dialog"] input:not([disabled]), [role="dialog"] select:not([disabled]), [role="dialog"] textarea:not([disabled]), [role="dialog"] [tabindex]:not([tabindex="-1"])',
        )
        const first = focusable.item(0)
        const last = focusable.item(focusable.length - 1)

        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault()
          last?.focus()
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault()
          first?.focus()
        }
      }
    }

    document.addEventListener('keydown', handleKeyDown)

    return () => {
      document.body.style.overflow = previousOverflow
      document.removeEventListener('keydown', handleKeyDown)
      if (previousFocus instanceof HTMLElement) previousFocus.focus()
    }
  }, [isOpen])

  if (!isOpen) return null

  return (
    <div
      className={`overlay-backdrop ${kind === 'drawer' ? 'drawer-backdrop' : ''}`}
      onMouseDown={(event) => {
        if (event.target === event.currentTarget) onClose()
      }}
    >
      <section
        aria-labelledby={titleId}
        aria-modal="true"
        className={kind === 'modal' ? 'dialog-panel' : 'drawer-panel'}
        role="dialog"
      >
        <header className="dialog-header">
          <h2 id={titleId}>{title}</h2>
          <button
            aria-label={`Close ${kind}`}
            className="icon-button"
            onClick={onClose}
            ref={closeButton}
            type="button"
          >
            <X aria-hidden="true" size={18} />
          </button>
        </header>
        <div className="dialog-body">{children}</div>
      </section>
    </div>
  )
}

export function Modal(props: Omit<OverlayProps, 'kind'>) {
  return <DialogOverlay {...props} kind="modal" />
}

export function Drawer(props: Omit<OverlayProps, 'kind'>) {
  return <DialogOverlay {...props} kind="drawer" />
}
