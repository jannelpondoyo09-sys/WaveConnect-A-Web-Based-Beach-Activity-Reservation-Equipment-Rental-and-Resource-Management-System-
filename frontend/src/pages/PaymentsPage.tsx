import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, X } from 'lucide-react'
import { useCallback, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { confirmPayment, getPayments, rejectPayment, type StaffPayment } from '../api/staff'
import { getApiErrorMessage } from '../api/errors'
import { Button } from '../components/Button'
import { Input, Select } from '../components/FormFields'
import { Modal } from '../components/Overlay'
import { QueryError } from '../components/QueryError'
import { StaffPageHeader } from '../components/StaffPageHeader'
import { StatusChip } from '../components/StatusChip'
import { Table, type TableColumn } from '../components/Table'
import { useToast } from '../components/Toast'
import { formatCurrency } from '../lib/format'

export function PaymentsPage() {
  const [searchParams] = useSearchParams()
  const [status, setStatus] = useState(() => searchParams.get('status') ?? 'pending')
  const [method, setMethod] = useState('all')
  const [page, setPage] = useState(1)
  const paymentIdParam = Number(searchParams.get('payment_id'))
  const paymentId = Number.isInteger(paymentIdParam) && paymentIdParam > 0 ? paymentIdParam : undefined
  const [rejectTarget, setRejectTarget] = useState<StaffPayment | null>(null)
  const [reason, setReason] = useState('')
  const queryClient = useQueryClient()
  const toast = useToast()

  const paymentsQuery = useQuery({
    queryKey: ['payments', status, method, page, paymentId],
    queryFn: () => getPayments(status, method, page, paymentId),
  })

  const confirmMutation = useMutation({
    mutationFn: confirmPayment,
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['payments'] }),
        queryClient.invalidateQueries({ queryKey: ['reservations'] }),
        queryClient.invalidateQueries({ queryKey: ['rentals'] }),
        queryClient.invalidateQueries({ queryKey: ['staff-requested-rentals'] }),
        queryClient.invalidateQueries({ queryKey: ['staff-reservations'] }),
        queryClient.invalidateQueries({ queryKey: ['admin-revenue-report'] }),
      ])
      toast.success('Payment confirmed.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not confirm this payment.')),
  })

  const rejectMutation = useMutation({
    mutationFn: ({ id, reason }: { id: number; reason: string }) => rejectPayment(id, reason),
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['payments'] }),
        queryClient.invalidateQueries({ queryKey: ['reservations'] }),
        queryClient.invalidateQueries({ queryKey: ['rentals'] }),
        queryClient.invalidateQueries({ queryKey: ['staff-requested-rentals'] }),
      ])
      setRejectTarget(null)
      setReason('')
      toast.success('Payment rejected.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not reject this payment.')),
  })

  const closeReject = useCallback(() => {
    setRejectTarget(null)
    setReason('')
  }, [])

  const columns: TableColumn<StaffPayment>[] = [
    { header: 'Customer', render: (payment) => <strong>{payment.customer ?? 'Customer'}</strong> },
    {
      header: 'Booking / rental',
      render: (payment) => (
        <div className="staff-table-customer">
          <strong>{payment.payable_summary.kind} · {payment.payable_summary.reference}</strong>
          <small>{payment.payable_summary.details}</small>
        </div>
      ),
    },
    { header: 'Amount', render: (payment) => <strong>{formatCurrency(payment.amount)}</strong> },
    {
      header: 'Method',
      render: (payment) => (
        <span>
          {payment.method === 'demo'
            ? 'Demo payment (no real money sent)'
            : payment.method === 'bank_transfer'
              ? 'Bank transfer'
              : payment.method.toUpperCase()}
        </span>
      ),
    },
    { header: 'Reference', render: (payment) => <span>{payment.reference_no ?? '—'}</span> },
    {
      header: 'Proof',
      render: (payment) => payment.proof_url
        ? (
            <a aria-label="Open payment proof image" href={payment.proof_url} rel="noreferrer" target="_blank">
              <img alt="Payment proof" className="payment-proof-thumbnail" loading="lazy" src={payment.proof_url} />
            </a>
          )
        : <span>Not provided</span>,
    },
    { header: 'Status', render: (payment) => <StatusChip status={payment.status} type="payment" /> },
    { header: 'Time', render: (payment) => <span>{new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(payment.created_at))}</span> },
    {
      header: 'Actions',
      render: (payment) => payment.status === 'pending' ? (
        <div className="staff-row-actions">
          <Button
            leadingIcon={<Check aria-hidden="true" size={15} />}
            isLoading={confirmMutation.isPending}
            onClick={() => confirmMutation.mutate(payment.id)}
            variant="secondary"
          >
            Confirm
          </Button>
          <Button
            leadingIcon={<X aria-hidden="true" size={15} />}
            onClick={() => setRejectTarget(payment)}
            variant="danger"
          >
            Reject
          </Button>
        </div>
      ) : <span>{payment.received_by ?? '—'}</span>,
    },
  ]

  const pageInfo = paymentsQuery.data?.pagination

  return (
    <div className="staff-page">
      <StaffPageHeader description="Review online payments and confirm or reject submissions." title="Payments" />
      <section aria-label="Payment filters" className="staff-filter-panel">
        <Select
          label="Status"
          onChange={(event) => { setStatus(event.target.value); setPage(1) }}
          options={[
            { label: 'All', value: 'all' },
            { label: 'Pending verification', value: 'pending' },
            { label: 'Paid', value: 'confirmed' },
            { label: 'Rejected', value: 'rejected' },
          ]}
          value={status}
        />
        <Select
          label="Method"
          onChange={(event) => { setMethod(event.target.value); setPage(1) }}
          options={[
            { label: 'All methods', value: 'all' },
            { label: 'Cash', value: 'cash' },
            { label: 'GCash', value: 'gcash' },
            { label: 'Maya', value: 'maya' },
            { label: 'Bank transfer', value: 'bank_transfer' },
            { label: 'Demo payment', value: 'demo' },
            { label: 'Other', value: 'other' },
          ]}
          value={method}
        />
      </section>
      {paymentsQuery.isLoading ? (
        <div aria-busy="true" className="staff-table-loading">Loading payments...</div>
      ) : paymentsQuery.isError ? (
        <QueryError error={paymentsQuery.error} onRetry={() => void paymentsQuery.refetch()} title="Payments are unavailable." />
      ) : (
        <Table
          caption="Payments"
          columns={columns}
          rows={paymentsQuery.data?.items ?? []}
          rowKey={(payment) => payment.id}
        />
      )}
      {pageInfo && pageInfo.last_page > 1 ? (
        <div className="table-pagination">
          <Button disabled={page <= 1} onClick={() => setPage((current) => current - 1)} variant="outline">Previous</Button>
          <span>Page {pageInfo.current_page} of {pageInfo.last_page}</span>
          <Button disabled={page >= pageInfo.last_page} onClick={() => setPage((current) => current + 1)} variant="outline">Next</Button>
        </div>
      ) : null}
      {rejectTarget ? (
        <Modal isOpen onClose={closeReject} title="Reject payment">
          <div className="cancel-dialog-content">
            <Input
              label="Rejection reason"
              onChange={(event) => setReason(event.target.value)}
              placeholder="Explain what needs to be corrected"
              value={reason}
            />
            <div className="cancel-dialog-actions">
              <Button onClick={closeReject} variant="ghost">Keep payment</Button>
              <Button
                disabled={reason.trim().length < 3}
                isLoading={rejectMutation.isPending}
                onClick={() => rejectMutation.mutate({ id: rejectTarget.id, reason: reason.trim() })}
                variant="danger"
              >
                Reject
              </Button>
            </div>
          </div>
        </Modal>
      ) : null}
    </div>
  )
}
