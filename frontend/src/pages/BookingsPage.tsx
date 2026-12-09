import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarDays, Clock3, PackageCheck, ReceiptText, RefreshCw, X } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import {
  cancelRental,
  cancelReservation,
  getPaymentConfig,
  getRentals,
  getReservations,
  resubmitRentalPayment,
  resubmitReservationPayment,
  type OnlinePaymentMethod,
  type Rental,
  type Reservation,
} from '../api/customer'
import { getApiErrorMessage } from '../api/errors'
import { Button } from '../components/Button'
import { EmptyState } from '../components/EmptyState'
import { Modal } from '../components/Overlay'
import { Input, Select } from '../components/FormFields'
import { PaymentInstructionsPanel } from '../components/PaymentInstructionsPanel'
import { QueryError } from '../components/QueryError'
import { Skeleton } from '../components/Skeleton'
import { StatusChip } from '../components/StatusChip'
import { Tabs, type TabItem } from '../components/Tabs'
import { formatCurrency, formatScheduleRange, localDateString } from '../lib/format'
import { useToast } from '../components/Toast'

type CancelTarget = { kind: 'reservation' | 'rental'; id: number; name: string; paymentStatus?: string }
type ResubmitTarget = { kind: 'reservation' | 'rental'; id: number; amount: string }

export function BookingsPage() {
  const [cancelTarget, setCancelTarget] = useState<CancelTarget | null>(null)
  const [resubmitTarget, setResubmitTarget] = useState<ResubmitTarget | null>(null)
  const [paymentMethod, setPaymentMethod] = useState<OnlinePaymentMethod>('gcash')
  const [referenceNo, setReferenceNo] = useState('')
  const [proof, setProof] = useState<File | null>(null)
  const [paymentFormError, setPaymentFormError] = useState<string | null>(null)
  const toast = useToast()
  const queryClient = useQueryClient()
  const reservationsQuery = useQuery({
    queryKey: ['reservations'],
    queryFn: () => getReservations(),
  })
  const rentalsQuery = useQuery({
    queryKey: ['rentals'],
    queryFn: () => getRentals(),
  })
  const paymentConfigQuery = useQuery({
    queryKey: ['payment-config'],
    queryFn: getPaymentConfig,
  })
  const closeCancelDialog = useCallback(() => setCancelTarget(null), [])
  const paymentMethods = (['gcash', 'maya', 'bank_transfer'] as const)
    .filter((method) => paymentConfigQuery.data?.methods[method]?.configured)
  const selectedInstructions = paymentMethod === 'demo'
    ? undefined
    : paymentConfigQuery.data?.methods[paymentMethod]

  useEffect(() => {
    if (paymentMethods.length > 0 && !selectedInstructions?.configured && paymentMethod !== 'demo') {
      setPaymentMethod(paymentMethods[0])
    } else if (paymentMethods.length === 0 && paymentConfigQuery.data?.demo_mode && paymentMethod !== 'demo') {
      setPaymentMethod('demo')
    }
  }, [paymentConfigQuery.data?.demo_mode, paymentMethod, paymentMethods, selectedInstructions?.configured])

  const cancelReservationMutation = useMutation({
    mutationFn: cancelReservation,
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['reservations'] })
      toast.success('Your activity booking was cancelled.')
      closeCancelDialog()
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'We could not cancel this booking. Please try again.')),
  })
  const cancelRentalMutation = useMutation({
    mutationFn: cancelRental,
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['rentals'] }),
        queryClient.invalidateQueries({ queryKey: ['equipment'] }),
      ])
      toast.success('Your equipment request was cancelled.')
      closeCancelDialog()
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'We could not cancel this rental. Please try again.')),
  })
  const resubmitPaymentMutation = useMutation({
    mutationFn: async () => {
      if (!resubmitTarget) throw new Error('Choose a payment to resubmit.')
      const input = {
        payment_method: paymentMethod,
        ...(paymentMethod === 'demo' ? {} : { reference_no: referenceNo.trim(), proof }),
      }

      return resubmitTarget.kind === 'reservation'
        ? resubmitReservationPayment(resubmitTarget.id, input)
        : resubmitRentalPayment(resubmitTarget.id, input)
    },
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['reservations'] }),
        queryClient.invalidateQueries({ queryKey: ['rentals'] }),
        queryClient.invalidateQueries({ queryKey: ['payments'] }),
      ])
      setResubmitTarget(null)
      setReferenceNo('')
      setProof(null)
      setPaymentFormError(null)
      toast.success('Your payment was resubmitted for verification.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not resubmit your payment.')),
  })

  const reservations = reservationsQuery.data?.items ?? []
  const rentals = rentalsQuery.data?.items ?? []
  const today = localDateString(new Date())
  const upcoming = reservations.filter((reservation) => (
    ['pending', 'confirmed'].includes(reservation.status) && reservation.schedule.date >= today
  ))
  const past = reservations.filter((reservation) => !upcoming.includes(reservation))

  function reservationList(items: Reservation[], emptyTitle: string, emptyDescription: string) {
    if (reservationsQuery.isLoading) return <BookingsSkeleton />
    if (reservationsQuery.isError) {
      return <QueryError error={reservationsQuery.error} onRetry={() => void reservationsQuery.refetch()} title="Your activity bookings are unavailable." />
    }
    if (!items.length) return <EmptyState description={emptyDescription} title={emptyTitle} />

    return (
      <div className="booking-history-list">
        {items.map((reservation) => {
          const canCancel = ['pending', 'confirmed'].includes(reservation.status) && reservation.schedule.date >= today

          return (
            <article className="booking-history-card" key={reservation.id}>
              <div className="booking-history-main">
                <span aria-hidden="true" className="booking-history-icon"><CalendarDays size={20} /></span>
                <div>
                  <div className="booking-history-heading">
                    <h3>{reservation.schedule.activity?.name ?? 'Activity booking'}</h3>
                    <StatusChip status={
                      reservation.status === 'cancelled' && reservation.latest_payment?.status === 'confirmed'
                        ? 'cancelled_non_refundable'
                        : reservation.status
                    } />
                    <StatusChip status={reservation.payment_status} type="payment" />
                  </div>
                  <p>{formatScheduleRange(reservation.schedule.date, reservation.schedule.start_time, reservation.schedule.end_time)}</p>
                  <div className="booking-history-meta">
                    <span><Clock3 aria-hidden="true" size={14} /> {reservation.schedule.activity?.duration_minutes ?? 0} min</span>
                    <span>{reservation.participants} {reservation.participants === 1 ? 'participant' : 'participants'}</span>
                  </div>
                  {reservation.latest_payment?.method ? (
                    <p className="booking-payment-note">
                      {reservation.latest_payment.method.replaceAll('_', ' ')} · {formatCurrency(reservation.latest_payment.amount)}
                    </p>
                  ) : !reservation.has_payment_record ? (
                    <p className="booking-payment-note">No payment record</p>
                  ) : null}
                  {reservation.latest_payment?.status === 'rejected' ? (
                    <div className="booking-payment-note">
                      {reservation.latest_payment.rejection_reason ? <p>{reservation.latest_payment.rejection_reason}</p> : null}
                      <Button
                        leadingIcon={<RefreshCw aria-hidden="true" size={15} />}
                        onClick={() => {
                          setPaymentMethod('gcash')
                          setReferenceNo('')
                          setProof(null)
                          setPaymentFormError(null)
                          setResubmitTarget({
                            kind: 'reservation',
                            id: reservation.id,
                            amount: reservation.total_amount,
                          })
                        }}
                        variant="outline"
                      >
                        Resubmit payment
                      </Button>
                    </div>
                  ) : null}
                </div>
              </div>
              <div className="booking-history-actions">
                <strong>{formatCurrency(Number(reservation.schedule.activity?.price ?? 0) * reservation.participants)}</strong>
                {canCancel ? (
                  <Button
                    leadingIcon={<X aria-hidden="true" size={15} />}
                    onClick={() => setCancelTarget({
                      kind: 'reservation',
                      id: reservation.id,
                      name: reservation.schedule.activity?.name ?? 'this booking',
                      paymentStatus: reservation.payment_status,
                    })}
                    variant="outline"
                  >
                    Cancel
                  </Button>
                ) : null}
              </div>
            </article>
          )
        })}
      </div>
    )
  }

  function rentalList() {
    if (rentalsQuery.isLoading) return <BookingsSkeleton />
    if (rentalsQuery.isError) {
      return <QueryError error={rentalsQuery.error} onRetry={() => void rentalsQuery.refetch()} title="Your equipment rentals are unavailable." />
    }
    if (!rentals.length) {
      return <EmptyState description="Your equipment-only rental requests will appear here." icon={<PackageCheck size={23} />} title="No rentals yet" />
    }

    return (
      <div className="booking-history-list">
        {rentals.map((rental: Rental) => (
          <article className="booking-history-card" key={rental.id}>
            <div className="booking-history-main">
              <span aria-hidden="true" className="booking-history-icon"><PackageCheck size={20} /></span>
              <div>
                <div className="booking-history-heading">
                  <h3>{rental.items.map((item) => `${item.equipment.name} x${item.quantity}`).join(', ') || 'Equipment rental'}</h3>
                  <StatusChip status={
                    rental.status === 'cancelled' && rental.latest_payment?.status === 'confirmed'
                      ? 'cancelled_non_refundable'
                      : rental.status
                  } />
                </div>
                <p>{rental.due_at ? `Due ${new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(rental.due_at))}` : 'Return time to be confirmed'}</p>
                <div className="booking-history-meta">
                  <span>{rental.items.reduce((quantity, item) => quantity + item.quantity, 0)} units</span>
                  <span>Payment</span>
                  <StatusChip type="payment" status={rental.payment_status} />
                </div>
                {rental.latest_payment?.method ? (
                  <p className="booking-payment-note">
                    {rental.latest_payment.method.replaceAll('_', ' ')} · {formatCurrency(rental.latest_payment.amount)}
                  </p>
                ) : !rental.has_payment_record ? (
                  <p className="booking-payment-note">No payment record</p>
                ) : null}
                {rental.latest_payment?.status === 'rejected' ? (
                  <div className="booking-payment-note">
                    {rental.latest_payment.rejection_reason ? <p>{rental.latest_payment.rejection_reason}</p> : null}
                    <Button
                      leadingIcon={<RefreshCw aria-hidden="true" size={15} />}
                      onClick={() => {
                        setPaymentMethod('gcash')
                        setReferenceNo('')
                        setProof(null)
                        setPaymentFormError(null)
                        setResubmitTarget({
                          kind: 'rental',
                          id: rental.id,
                          amount: rental.total_amount,
                        })
                      }}
                      variant="outline"
                    >
                      Resubmit payment
                    </Button>
                  </div>
                ) : null}
                {rental.status === 'requested' && rental.payment_status === 'unpaid' ? (
                  <p className="booking-payment-note">Pay at the counter when you pick up your equipment.</p>
                ) : null}
                {rental.status === 'returned' ? (
                  <div className="booking-rental-charges">
                    <p><span>Base rental</span><strong>{formatCurrency(rental.total_amount)}</strong></p>
                    {Number(rental.late_fee) > 0 ? (
                      <p><span>Late fee</span><strong>{formatCurrency(rental.late_fee)}</strong></p>
                    ) : null}
                    {rental.items.filter((item) => Number(item.damage_fee) > 0).map((item) => (
                      <p key={item.id}>
                        <span>Damage fee · {item.equipment.name}{item.damage_notes ? ` — ${item.damage_notes}` : ''}</span>
                        <strong>{formatCurrency(item.damage_fee)}</strong>
                      </p>
                    ))}
                    <p><span>Total charges</span><strong>{formatCurrency(Number(rental.total_amount) + Number(rental.additional_charges_total))}</strong></p>
                    <p><span>Paid</span><strong>{formatCurrency(rental.amount_paid_total)}</strong></p>
                    {Number(rental.balance_due) > 0 ? (
                      <p className="booking-rental-balance"><span>Balance due</span><strong>{formatCurrency(rental.balance_due)}</strong></p>
                    ) : null}
                  </div>
                ) : null}
                {rental.status !== 'returned' && Number(rental.late_fee) > 0 ? (
                  <p className="booking-late-fee">Late fee: {formatCurrency(rental.late_fee)}</p>
                ) : null}
              </div>
            </div>
            <div className="booking-history-actions">
              <strong>{formatCurrency(
                rental.status === 'returned'
                  ? Number(rental.total_amount) + Number(rental.additional_charges_total)
                  : rental.total_amount,
              )}</strong>
              {rental.status === 'requested' ? (
                <Button
                  leadingIcon={<X aria-hidden="true" size={15} />}
                  onClick={() => setCancelTarget({
                    kind: 'rental',
                    id: rental.id,
                    name: 'this equipment request',
                    paymentStatus: rental.payment_status,
                  })}
                  variant="outline"
                >
                  Cancel
                </Button>
              ) : null}
            </div>
          </article>
        ))}
      </div>
    )
  }

  const tabItems: TabItem[] = [
    { id: 'upcoming-bookings', label: 'Upcoming', content: reservationList(upcoming, 'Nothing planned yet', 'Browse activities and reserve a time for your next ocean day.') },
    { id: 'past-bookings', label: 'Past', content: reservationList(past, 'No past bookings', 'Completed and previous activity bookings will appear here.') },
    { id: 'equipment-rentals', label: 'Rentals', content: rentalList() },
  ]

  function confirmCancellation() {
    if (!cancelTarget) return
    if (cancelTarget.kind === 'reservation') cancelReservationMutation.mutate(cancelTarget.id)
    else cancelRentalMutation.mutate(cancelTarget.id)
  }

  const cancelPending = cancelReservationMutation.isPending || cancelRentalMutation.isPending

  return (
    <div className="page-section customer-page">
      <div className="page-title-block">
        <p className="eyebrow">Your plans by the water</p>
        <h1>My bookings</h1>
        <p>Keep track of activity reservations and equipment requests in one place.</p>
      </div>
      <Tabs items={tabItems} label="My bookings" />
      {cancelTarget ? (
        <Modal isOpen onClose={closeCancelDialog} title="Cancel this request">
          <div className="cancel-dialog-content">
            <span aria-hidden="true" className="cancel-dialog-icon"><ReceiptText size={22} /></span>
            <p>
              Are you sure you want to cancel {cancelTarget.name}? This action cannot be undone.
              {cancelTarget.kind === 'rental' && cancelTarget.paymentStatus === 'confirmed'
                ? ' Paid bookings are non-refundable.'
                : cancelTarget.kind === 'reservation' && cancelTarget.paymentStatus === 'confirmed'
                  ? ' Paid bookings are non-refundable.'
                : ''}
            </p>
            <div className="cancel-dialog-actions">
              <Button onClick={closeCancelDialog} variant="ghost">Keep it</Button>
              <Button
                isLoading={cancelPending}
                leadingIcon={<X aria-hidden="true" size={16} />}
                onClick={confirmCancellation}
                variant="danger"
              >
                Cancel request
              </Button>
            </div>
          </div>
        </Modal>
      ) : null}
      {resubmitTarget ? (
        <Modal isOpen onClose={() => setResubmitTarget(null)} title="Resubmit payment">
          <div className="staff-form">
            <p>Amount due: <strong>{formatCurrency(resubmitTarget.amount)}</strong></p>
            <Select
              label="Payment method"
              onChange={(event) => {
                setPaymentMethod(event.target.value as OnlinePaymentMethod)
                setPaymentFormError(null)
              }}
              options={[
                ...paymentMethods.map((method) => ({
                  label: paymentConfigQuery.data?.methods[method].label ?? method,
                  value: method,
                })),
                ...(paymentConfigQuery.data?.demo_mode
                  ? [{ label: 'Demo payment (no real money sent)', value: 'demo' }]
                  : []),
                ...(paymentMethods.length === 0 && !paymentConfigQuery.data?.demo_mode
                  ? [{ label: 'No payment methods configured', value: 'gcash', disabled: true }]
                  : []),
              ]}
              value={paymentMethod}
            />
            {paymentMethod === 'demo' && paymentConfigQuery.data?.demo_mode ? (
              <PaymentInstructionsPanel amount={formatCurrency(resubmitTarget.amount)} demo />
            ) : selectedInstructions?.configured ? (
              <>
                <PaymentInstructionsPanel amount={formatCurrency(resubmitTarget.amount)} instruction={selectedInstructions} />
                <Input
                  hint="Use 6–100 letters/numbers or hyphens from your payment receipt."
                  label="Transaction reference number"
                  maxLength={100}
                  onChange={(event) => setReferenceNo(event.target.value)}
                  value={referenceNo}
                />
                <div className="field">
                  <label className="field-label" htmlFor="resubmit-payment-proof">Proof of payment (optional)</label>
                  <input
                    accept="image/jpeg,image/png,image/webp"
                    className="field-control payment-proof-control"
                    id="resubmit-payment-proof"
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
                  <p className="field-message">{proof ? `Selected: ${proof.name}` : 'Upload a JPG, PNG, or WebP image up to 2 MB.'}</p>
                </div>
              </>
            ) : (
              <p className="form-alert" role="alert">Payment instructions could not be loaded or are not configured.</p>
            )}
            {paymentFormError ? <p className="form-alert" role="alert">{paymentFormError}</p> : null}
            <div className="staff-form-actions">
              <Button onClick={() => setResubmitTarget(null)} variant="ghost">Cancel</Button>
              <Button
                disabled={
                  paymentConfigQuery.isLoading
                  || paymentConfigQuery.isError
                  || (paymentMethod !== 'demo' && !selectedInstructions?.configured)
                  || (paymentMethod !== 'demo' && !/^[A-Za-z0-9][A-Za-z0-9-]{5,99}$/.test(referenceNo.trim()))
                  || Boolean(paymentFormError)
                }
                isLoading={resubmitPaymentMutation.isPending}
                onClick={() => resubmitPaymentMutation.mutate()}
              >
                Submit for review
              </Button>
            </div>
          </div>
        </Modal>
      ) : null}
    </div>
  )
}

function BookingsSkeleton() {
  return (
    <div aria-busy="true" className="booking-history-list">
      {Array.from({ length: 2 }, (_, index) => (
        <div className="booking-history-card booking-history-skeleton" key={index}>
          <Skeleton height="3rem" width="3rem" rounded />
          <div><Skeleton height="1rem" width="14rem" /><Skeleton height="1rem" width="10rem" /></div>
        </div>
      ))}
    </div>
  )
}
