const statusLabels: Record<string, string> = {
  pending: 'Pending',
  confirmed: 'Confirmed',
  in_progress: 'In progress',
  checked_out: 'Checked out',
  under_maintenance: 'Maintenance',
  low_stock: 'Low stock',
  out_of_stock: 'Out of stock',
  unpaid: 'Unpaid',
  balance_due: 'Balance due',
  paid: 'Paid',
  overdue: 'Overdue',
  cancelled_non_refundable: 'Cancelled, non-refundable',
}

const paymentStatusLabels: Record<string, string> = {
  pending: 'Pending verification',
  confirmed: 'Paid',
  rejected: 'Payment rejected',
  unpaid: 'Unpaid',
}

const statusClasses: Record<string, string> = {
  pending: 'status-amber',
  confirmed: 'status-teal',
  waiting: 'status-amber',
  requested: 'status-amber',
  called: 'status-blue',
  in_progress: 'status-blue',
  completed: 'status-green',
  returned: 'status-green',
  rejected: 'status-red',
  cancelled: 'status-gray',
  cancelled_non_refundable: 'status-gray',
  unpaid: 'status-amber',
  balance_due: 'status-amber',
  paid: 'status-green',
  overdue: 'status-red',
  damaged: 'status-red',
  checked_out: 'status-blue',
  available: 'status-green',
  low_stock: 'status-amber',
  out_of_stock: 'status-red',
  under_maintenance: 'status-blue',
}

export function StatusChip({
  status,
  type = 'default',
}: {
  status: string | null | undefined
  type?: 'default' | 'payment'
}) {
  const safeStatus = typeof status === 'string' && status.trim() ? status : 'unknown'
  const normalized = safeStatus.toLowerCase().replaceAll('-', '_')
  const unavailableLabel = type === 'payment' ? 'Payment status unavailable' : 'Status unavailable'
  const label = (type === 'payment' ? paymentStatusLabels[normalized] : statusLabels[normalized])
    ?? (normalized === 'unknown'
      ? unavailableLabel
      : safeStatus.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase()))

  return (
    <span className={`status-chip ${statusClasses[normalized] ?? 'status-gray'}`}>
      <span aria-hidden="true" className="status-dot" />
      {label}
    </span>
  )
}
