import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, CircleAlert, ReceiptText, Search } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { getActivities, getReservations, type Reservation } from '../api/customer'
import { getApiErrorMessage } from '../api/errors'
import { recordReservationPayment, transitionReservation } from '../api/staff'
import { Button } from '../components/Button'
import { DatePicker, Input, Select } from '../components/FormFields'
import { Modal } from '../components/Overlay'
import { QueryError } from '../components/QueryError'
import { StaffPageHeader } from '../components/StaffPageHeader'
import { StatusChip } from '../components/StatusChip'
import { Table, type TableColumn } from '../components/Table'
import { useToast } from '../components/Toast'
import { formatCurrency, formatScheduleRange, formatType } from '../lib/format'

type ReservationAction = 'confirm' | 'reject' | 'complete'
type ActionTarget = { reservation: Reservation; action: ReservationAction } | null
type PaymentMethod = 'cash' | 'gcash' | 'maya' | 'bank_transfer' | 'other'

const paymentOptions = [
  { label: 'Cash', value: 'cash' },
  { label: 'GCash', value: 'gcash' },
  { label: 'Maya', value: 'maya' },
  { label: 'Bank transfer', value: 'bank_transfer' },
  { label: 'Other', value: 'other' },
]

const pageSize = 20

export function StaffReservationsPage() {
  const [searchParams] = useSearchParams()
  const [status, setStatus] = useState(() => searchParams.get('status') ?? 'all')
  const [date, setDate] = useState('')
  const [activityId, setActivityId] = useState('')
  const [search, setSearch] = useState(() => searchParams.get('search') ?? '')
  const [page, setPage] = useState(1)
  const [actionTarget, setActionTarget] = useState<ActionTarget>(null)
  const [paymentTarget, setPaymentTarget] = useState<Reservation | null>(null)
  const [paymentMethod, setPaymentMethod] = useState<PaymentMethod>('cash')
  const [amountReceived, setAmountReceived] = useState('')
  const [referenceNo, setReferenceNo] = useState('')
  const [proof, setProof] = useState<File | null>(null)
  const [paymentFormError, setPaymentFormError] = useState<string | null>(null)
  const searchParam = searchParams.get('search') ?? ''
  const statusParam = searchParams.get('status') ?? 'all'
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const toast = useToast()
  const reservationsQuery = useQuery({
    queryKey: ['staff-reservations', status, date, activityId, search, page],
    queryFn: () => getReservations({
      ...(status !== 'all' ? { status } : {}),
      ...(date ? { date } : {}),
      ...(activityId ? { activity_id: Number(activityId) } : {}),
      ...(search.trim() ? { search: search.trim() } : {}),
      page,
      per_page: pageSize,
    }),
  })
  const activitiesQuery = useQuery({
    queryKey: ['activities'],
    queryFn: () => getActivities({ per_page: 50 }),
  })

  useEffect(() => {
    setSearch(searchParam)
    setStatus(statusParam)
    setPage(1)
  }, [searchParam, statusParam])

  const closeActionDialog = useCallback(() => setActionTarget(null), [])
  const actionMutation = useMutation({
    mutationFn: ({ reservationId, action }: { reservationId: number; action: ReservationAction }) => (
      transitionReservation(reservationId, action)
    ),
    onSuccess: async (_reservation, variables) => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['staff-reservations'] }),
        queryClient.invalidateQueries({ queryKey: ['staff-dashboard-stats'] }),
      ])
      toast.success(
        variables.action === 'confirm'
          ? 'Reservation confirmed.'
          : variables.action === 'reject'
            ? 'Reservation rejected.'
            : 'Reservation marked complete.',
      )
      closeActionDialog()
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not update this reservation.')),
  })
  const paymentMutation = useMutation({
    mutationFn: (reservation: Reservation) => recordReservationPayment(reservation.id, {
      payment_method: paymentMethod,
      amount_received: amountReceived,
      ...(paymentMethod !== 'cash' && paymentMethod !== 'other' ? { reference_no: referenceNo.trim(), proof } : {}),
    }),
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['staff-reservations'] }),
        queryClient.invalidateQueries({ queryKey: ['admin-revenue-report'] }),
      ])
      toast.success('Reservation payment recorded.')
      setPaymentTarget(null)
      setReferenceNo('')
      setProof(null)
      setPaymentFormError(null)
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not record this payment.')),
  })

  function resetPage(action: () => void) {
    action()
    setPage(1)
  }

  const columns: TableColumn<Reservation>[] = [
    {
      header: 'Customer',
      render: (reservation) => (
        <div className="staff-table-customer">
          <strong>{reservation.user?.name ?? reservation.walk_in_name ?? 'Customer'}</strong>
          <small>{reservation.user?.phone ?? reservation.walk_in_phone ?? reservation.user?.email ?? 'Contact unavailable'}</small>
        </div>
      ),
    },
    {
      header: 'Activity',
      render: (reservation) => (
        <div className="staff-table-customer">
          <strong>{reservation.schedule.activity?.name ?? 'Activity'}</strong>
          <small>{formatType(reservation.schedule.activity?.type ?? 'other')}</small>
        </div>
      ),
    },
    {
      header: 'Session',
      render: (reservation) => (
        <div className="staff-table-customer">
          <strong>{formatScheduleRange(reservation.schedule.date, reservation.schedule.start_time, reservation.schedule.end_time)}</strong>
          <small>{reservation.participants} {reservation.participants === 1 ? 'participant' : 'participants'}</small>
        </div>
      ),
    },
    { header: 'Status', render: (reservation) => <StatusChip status={reservation.status} /> },
    {
      header: 'Payment',
      render: (reservation) => (
        <div className="staff-table-customer">
          <StatusChip status={reservation.payment_status} type="payment" />
          <small>{formatCurrency(reservation.total_amount)}</small>
          {!reservation.has_payment_record ? <small>No payment record</small> : null}
          {reservation.latest_payment?.reference_no ? <small>Ref: {reservation.latest_payment.reference_no}</small> : null}
        </div>
      ),
    },
    {
      header: 'Actions',
      render: (reservation) => (
        <div className="staff-row-actions">
          {reservation.latest_payment?.status === 'pending' ? (
            <Button
              className="staff-row-action"
              onClick={() => navigate(`/staff/payments?status=pending&payment_id=${reservation.latest_payment?.id}`)}
              variant="outline"
            >
              Review payment
            </Button>
          ) : (!reservation.has_payment_record || reservation.latest_payment?.status === 'rejected')
            && ['pending', 'confirmed', 'completed'].includes(reservation.status) ? (
            <Button
              className="staff-row-action"
              leadingIcon={<ReceiptText aria-hidden="true" size={15} />}
              onClick={() => {
                setPaymentTarget(reservation)
                setPaymentMethod('cash')
                setAmountReceived(reservation.total_amount)
                setReferenceNo('')
                setProof(null)
                setPaymentFormError(null)
              }}
              variant="outline"
            >
              Record payment
            </Button>
          ) : null}
          {reservation.status === 'pending' ? (
            <>
              {reservation.latest_payment?.status === 'confirmed' ? (
                <Button
                  className="staff-row-action"
                  leadingIcon={<Check aria-hidden="true" size={15} />}
                  onClick={() => setActionTarget({ reservation, action: 'confirm' })}
                  variant="secondary"
                >
                  Confirm
                </Button>
              ) : null}
              <Button
                className="staff-row-action"
                onClick={() => setActionTarget({ reservation, action: 'reject' })}
                variant="danger"
              >
                Reject
              </Button>
            </>
          ) : null}
          {reservation.status === 'confirmed' ? (
            <Button
              className="staff-row-action"
              onClick={() => setActionTarget({ reservation, action: 'complete' })}
              variant="outline"
            >
              Complete
            </Button>
          ) : null}
        </div>
      ),
    },
  ]

  const activityOptions = (activitiesQuery.data?.items ?? []).map((activity) => ({
    label: activity.name,
    value: String(activity.id),
  }))
  const pageInfo = reservationsQuery.data?.pagination
  const actionTitle = actionTarget?.action === 'confirm'
    ? 'Confirm reservation'
    : actionTarget?.action === 'reject'
      ? 'Reject reservation'
      : 'Complete reservation'

  return (
    <div className="staff-page">
      <StaffPageHeader
        description="Review activity bookings and update their status."
        title="Reservations"
      />
      <section aria-label="Reservation filters" className="staff-filter-panel">
        <Input
          label="Search"
          onChange={(event) => resetPage(() => setSearch(event.target.value))}
          placeholder="Name, phone, email, or activity"
          value={search}
        />
        <Select
          label="Status"
          onChange={(event) => resetPage(() => setStatus(event.target.value))}
          options={[
            { label: 'All statuses', value: 'all' },
            { label: 'Pending', value: 'pending' },
            { label: 'Confirmed', value: 'confirmed' },
            { label: 'Completed', value: 'completed' },
            { label: 'Rejected', value: 'rejected' },
            { label: 'Cancelled', value: 'cancelled' },
          ]}
          value={status}
        />
        <DatePicker label="Session date" onChange={(event) => resetPage(() => setDate(event.target.value))} value={date} />
        <Select
          label="Activity"
          onChange={(event) => resetPage(() => setActivityId(event.target.value))}
          options={[{ label: 'All activities', value: '' }, ...activityOptions]}
          value={activityId}
        />
      </section>
      {activitiesQuery.isError ? (
        <QueryError error={activitiesQuery.error} onRetry={() => void activitiesQuery.refetch()} title="Activity filters are unavailable." />
      ) : null}
      {reservationsQuery.isError ? (
        <QueryError error={reservationsQuery.error} onRetry={() => void reservationsQuery.refetch()} title="Reservations could not be loaded." />
      ) : (
        <>
          <div className="staff-table-card">
            <Table
              caption="Reservations"
              columns={columns}
              emptyDescription="Try changing the filters or check back later."
              emptyTitle="No reservations found"
              isLoading={reservationsQuery.isLoading}
              rowKey={(reservation) => reservation.id}
              rows={reservationsQuery.data?.items ?? []}
            />
          </div>
          {pageInfo && pageInfo.last_page > 1 ? (
            <nav aria-label="Reservation pages" className="staff-pagination">
              <p>{pageInfo.total} reservations</p>
              <div>
                <Button disabled={page <= 1} onClick={() => setPage((current) => Math.max(1, current - 1))} variant="outline">Previous</Button>
                <span>Page {pageInfo.current_page} of {pageInfo.last_page}</span>
                <Button disabled={page >= pageInfo.last_page} onClick={() => setPage((current) => Math.min(pageInfo.last_page, current + 1))} variant="outline">Next</Button>
              </div>
            </nav>
          ) : null}
        </>
      )}
      {actionTarget ? (
        <Modal isOpen onClose={closeActionDialog} title={actionTitle}>
          <div className="staff-confirm-dialog">
            <CircleAlert aria-hidden="true" className="staff-confirm-icon" size={24} />
            <p>
              {actionTarget.action === 'confirm'
                ? `Confirm ${actionTarget.reservation.user?.name ?? actionTarget.reservation.walk_in_name ?? 'this customer'}’s booking for ${actionTarget.reservation.schedule.activity?.name ?? 'this activity'}?`
                : actionTarget.action === 'reject'
                  ? `Reject ${actionTarget.reservation.user?.name ?? actionTarget.reservation.walk_in_name ?? 'this customer'}’s reservation? They will lose this booking.`
                  : `Mark ${actionTarget.reservation.schedule.activity?.name ?? 'this activity'} as completed?`}
            </p>
            <div className="staff-form-actions">
              <Button onClick={closeActionDialog} variant="ghost">Go back</Button>
              <Button
                isLoading={actionMutation.isPending}
                leadingIcon={<Search aria-hidden="true" size={15} />}
                onClick={() => actionMutation.mutate({
                  reservationId: actionTarget.reservation.id,
                  action: actionTarget.action,
                })}
                variant={actionTarget.action === 'reject' ? 'danger' : 'primary'}
              >
                {actionTarget.action === 'confirm' ? 'Confirm booking' : actionTarget.action === 'reject' ? 'Reject booking' : 'Mark complete'}
              </Button>
            </div>
          </div>
        </Modal>
      ) : null}
      {paymentTarget ? (
        <Modal isOpen onClose={() => setPaymentTarget(null)} title={`Record payment for reservation #${paymentTarget.id}`}>
          <div className="staff-form">
            <p className="staff-inline-hint">
              {paymentTarget.schedule.activity.name} · {paymentTarget.participants} participant{paymentTarget.participants === 1 ? '' : 's'} · Total {formatCurrency(paymentTarget.total_amount)}
            </p>
            <Select
              label="Payment method"
              onChange={(event) => setPaymentMethod(event.target.value as PaymentMethod)}
              options={paymentOptions}
              value={paymentMethod}
            />
            <Input
              error={!Number.isFinite(Number(amountReceived)) || Number(amountReceived) < Number(paymentTarget.total_amount)
                ? 'Amount received must cover the reservation total.'
                : paymentMethod !== 'cash' && Number(amountReceived) !== Number(paymentTarget.total_amount)
                  ? 'Enter the exact reservation total for GCash or other payment.'
                  : undefined}
              label="Amount received"
              inputMode="decimal"
              onChange={(event) => setAmountReceived(event.target.value)}
              type="text"
              value={amountReceived}
            />
            {paymentMethod === 'cash' ? (
              <p className="staff-payment-change">
                Change due: {formatCurrency(Math.max(0, Number(amountReceived || 0) - Number(paymentTarget.total_amount)))}
              </p>
            ) : null}
            {paymentMethod !== 'cash' && paymentMethod !== 'other' ? (
              <>
                <Input
                  error={referenceNo.trim() && !/^[A-Za-z0-9][A-Za-z0-9-]{5,99}$/.test(referenceNo.trim())
                    ? 'Use 6–100 letters/numbers or hyphens.'
                    : undefined}
                  hint="Required for online payments."
                  label="Transaction reference number"
                  maxLength={100}
                  onChange={(event) => setReferenceNo(event.target.value)}
                  value={referenceNo}
                />
                <div className="field">
                  <label className="field-label" htmlFor="staff-reservation-proof">Proof of payment (optional)</label>
                  <input
                    accept="image/jpeg,image/png,image/webp"
                    className="field-control payment-proof-control"
                    id="staff-reservation-proof"
                    onChange={(event) => {
                      const file = event.target.files?.[0]
                      if (file && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                        setPaymentFormError('Choose a JPG, PNG, or WebP image.')
                        setProof(null)
                      } else if (file && file.size > 2 * 1024 * 1024) {
                        setPaymentFormError('The image must be 2 MB or smaller.')
                        setProof(null)
                      } else {
                        setPaymentFormError(null)
                        setProof(file ?? null)
                      }
                    }}
                    type="file"
                  />
                  <p className="field-message">{paymentFormError ?? (proof ? `Selected: ${proof.name}` : 'Upload a JPG, PNG, or WebP image up to 2 MB.')}</p>
                </div>
              </>
            ) : null}
            <div className="staff-form-actions">
              <Button onClick={() => setPaymentTarget(null)} type="button" variant="ghost">Cancel</Button>
              <Button
                disabled={!Number.isFinite(Number(amountReceived))
                  || Number(amountReceived) < Number(paymentTarget.total_amount)
                  || (paymentMethod !== 'cash' && Number(amountReceived) !== Number(paymentTarget.total_amount))
                  || (['gcash', 'maya', 'bank_transfer'].includes(paymentMethod)
                    && !/^[A-Za-z0-9][A-Za-z0-9-]{5,99}$/.test(referenceNo.trim()))
                  || Boolean(paymentFormError)}
                isLoading={paymentMutation.isPending}
                leadingIcon={<ReceiptText aria-hidden="true" size={16} />}
                onClick={() => paymentMutation.mutate(paymentTarget)}
              >
                Mark as paid
              </Button>
            </div>
          </div>
        </Modal>
      ) : null}
    </div>
  )
}
