import { AlertCircle, RefreshCw } from 'lucide-react'
import { getApiErrorMessage } from '../api/errors'
import { Button } from './Button'

export function QueryError({
  error,
  onRetry,
  title = 'We could not load this right now.',
}: {
  error: unknown
  onRetry: () => void
  title?: string
}) {
  return (
    <section aria-live="polite" className="query-error" role="alert">
      <AlertCircle aria-hidden="true" size={22} />
      <div>
        <h2>{title}</h2>
        <p>{getApiErrorMessage(error, 'Please check your connection and try again.')}</p>
        <Button leadingIcon={<RefreshCw aria-hidden="true" size={16} />} onClick={onRetry} variant="outline">
          Try again
        </Button>
      </div>
    </section>
  )
}
