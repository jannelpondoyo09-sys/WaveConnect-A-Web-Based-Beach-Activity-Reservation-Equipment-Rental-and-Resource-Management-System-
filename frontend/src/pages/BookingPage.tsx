import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, ArrowRight, Check, Clock3, Minus, Plus, Users } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom'
import { z } from 'zod'
import { createReservation, getActivity, getActivitySchedules, getPaymentConfig, type OnlinePaymentMethod } from '../api/customer'
import { getApiErrorMessage } from '../api/errors'
import { Button } from '../components/Button'
import { Input, Select, Textarea } from '../components/FormFields'
import { ScheduleCalendar } from '../components/ScheduleCalendar'
import { EmptyState } from '../components/EmptyState'
import { QueryError } from '../components/QueryError'
import { Skeleton } from '../components/Skeleton'
import { Stepper } from '../components/Stepper'
import { useAuth } from '../hooks/useAuth'
import { formatCurrency, formatScheduleRange, localDateString } from '../lib/format'
import { useToast } from '../components/Toast'
import { PaymentInstructionsPanel } from '../components/PaymentInstructionsPanel'

const bookingSchema = z.object({
  participants: z.number().int().min(1, 'Choose at least one participant.'),
  notes: z.string().max(2000, 'Notes must be 2000 characters or fewer.'),
})

type BookingValues = z.infer<typeof bookingSchema>
const bookingSteps = ['Choose a time', 'Your group', 'Payment', 'Review']

export function BookingPage() {
  const activityId = Number(useParams().activityId)
  const navigate = useNavigate()
  const location = useLocation()
  const { user } = useAuth()
  const toast = useToast()
  const queryClient = useQueryClient()
  const [date, setDate] = useState(() => localDateString(new Date()))
  const [selectedScheduleId, setSelectedScheduleId] = useState<number | null>(null)
  const [step, setStep] = useState(0)
  const [conflictMessage, setConflictMessage] = useState<string | null>(null)
  const [paymentMethod, setPaymentMethod] = useState<OnlinePaymentMethod>('gcash')
  const [referenceNo, setReferenceNo] = useState('')
  const [proof, setProof] = useState<File | null>(null)
  const [proofError, setProofError] = useState<string | null>(null)
  const {
    formState: { errors },
    handleSubmit,
    register,
    setError,
    setValue,
    watch,
  } = useForm<BookingValues>({
    resolver: zodResolver(bookingSchema),
    defaultValues: { participants: 1, notes: '' },
  })

  const activityQuery = useQuery({
    queryKey: ['activity', activityId],
    queryFn: () => getActivity(activityId),
    enabled: Number.isInteger(activityId) && activityId > 0,
  })
  const schedulesQuery = useQuery({
    queryKey: ['activity-schedules', activityId, date],
    queryFn: () => getActivitySchedules(activityId, date),
    enabled: Number.isInteger(activityId) && activityId > 0,
    refetchInterval: step === 0 && selectedScheduleId === null ? 10000 : false,
  })
  const paymentConfigQuery = useQuery({
    queryKey: ['payment-config'],
    queryFn: getPaymentConfig,
  })
  const activity = activityQuery.data
  const schedules = schedulesQuery.data?.items ?? []
  const selectedSchedule = schedules.find((schedule) => schedule.id === selectedScheduleId)
  const participantCount = watch('participants')
  const participantNotes = watch('notes')
  const total = Number(activity?.price ?? 0) * (Number.isFinite(participantCount) ? participantCount : 1)
  const configuredPaymentMethods = (['gcash', 'maya', 'bank_transfer'] as const)
    .filter((method) => paymentConfigQuery.data?.methods[method]?.configured)
  const selectedInstructions = paymentMethod === 'demo'
    ? undefined
    : paymentConfigQuery.data?.methods[paymentMethod]
  const demoPaymentAvailable = paymentConfigQuery.data?.demo_mode === true
  const paymentReady = paymentMethod === 'demo' ? demoPaymentAvailable : selectedInstructions?.configured === true

  useEffect(() => {
    if (paymentMethod !== 'demo' && !selectedInstructions?.configured && configuredPaymentMethods.length > 0) {
      setPaymentMethod(configuredPaymentMethods[0])
    } else if (configuredPaymentMethods.length === 0 && demoPaymentAvailable && paymentMethod !== 'demo') {
      setPaymentMethod('demo')
    }
  }, [configuredPaymentMethods, demoPaymentAvailable, paymentMethod, selectedInstructions?.configured])

  const handleCalendarDateChange = useCallback((nextDate: string) => {
    setDate(nextDate)
    setSelectedScheduleId(null)
    setConflictMessage(null)
  }, [])

  useEffect(() => {
    const bookingDraft = (location.state as {
      bookingDraft?: {
        date?: string
        selectedScheduleId?: number | null
        step?: number
        participants?: number
        notes?: string
      }
    } | null)?.bookingDraft
    if (!bookingDraft) return

    if (bookingDraft.date) setDate(bookingDraft.date)
    if (bookingDraft.selectedScheduleId) setSelectedScheduleId(bookingDraft.selectedScheduleId)
    if (typeof bookingDraft.step === 'number') setStep(bookingDraft.step)
    if (bookingDraft.participants) setValue('participants', bookingDraft.participants)
    if (bookingDraft.notes) setValue('notes', bookingDraft.notes)
    navigate(location.pathname, { replace: true, state: null })
  }, [location.pathname, location.state, navigate, setValue])

  const reservationMutation = useMutation({
    mutationFn: createReservation,
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['reservations'] })
      toast.success('Your activity request is in. You can follow its status in My Bookings.')
      navigate('/bookings')
    },
    onError: (error: unknown) => {
      setConflictMessage(
        getApiErrorMessage(error, 'That time just changed. Please choose another open session and try again.'),
      )
      void queryClient.invalidateQueries({ queryKey: ['activity-schedules', activityId, date] })
    },
  })

  const isFull = Boolean(
    selectedSchedule && (selectedSchedule.remaining_capacity < participantCount || selectedSchedule.remaining_capacity === 0),
  )
  const review = {
    participants: Number(participantCount) || 1,
    notes: participantNotes,
  }

  if (!Number.isInteger(activityId) || activityId < 1) {
    return <EmptyState description="Choose an activity before starting a booking." title="Activity not found" />
  }

  if (activityQuery.isLoading) {
    return (
      <div aria-busy="true" className="page-section booking-page">
        <Skeleton height="2rem" width="48%" />
        <Skeleton height="5rem" />
        <Skeleton height="18rem" />
      </div>
    )
  }

  if (activityQuery.isError) {
    return <div className="page-section"><QueryError error={activityQuery.error} onRetry={() => void activityQuery.refetch()} /></div>
  }

  if (!activity) {
    return <EmptyState description="This activity may no longer be available." title="Activity not found" />
  }

  function continueToGroup() {
    if (!selectedSchedule || selectedSchedule.remaining_capacity < 1) {
      setConflictMessage('Choose a session with at least one spot remaining.')
      return
    }

    setConflictMessage(null)
    setStep(1)
  }

  function continueToReview(values: BookingValues) {
    if (!selectedSchedule || values.participants > selectedSchedule.remaining_capacity) {
      setError('participants', {
        message: 'There are not enough spots left in this session. Choose fewer participants or another time.',
      })
      return
    }

    setConflictMessage(null)
    setStep(2)
  }

  function continueToConfirmation() {
    if (!paymentReady) {
      setConflictMessage('Online payment is unavailable until the shop adds its payment account details. Please contact the shop before sending money.')
      return
    }
    if (paymentMethod !== 'demo' && !referenceNo.trim()) {
      setConflictMessage('Enter the payment reference number.')
      return
    }
    setConflictMessage(null)
    setStep(3)
  }

  function selectPaymentProof(file: File | undefined) {
    setProofError(null)
    if (!file) {
      setProof(null)
      return
    }
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
      setProofError('Choose a JPG, PNG, or WebP image.')
      setProof(null)
      return
    }
    if (file.size > 2 * 1024 * 1024) {
      setProofError('The image must be 2 MB or smaller.')
      setProof(null)
      return
    }
    setProof(file)
  }

  function confirmBooking() {
    if (!selectedSchedule || selectedSchedule.remaining_capacity < review.participants) {
      setConflictMessage('This session no longer has enough spots for your group. Please select another time.')
      setStep(0)
      return
    }

    if (!user) {
      navigate('/login', { state: { from: location } })
      return
    }

    if (user.role !== 'customer') {
      setConflictMessage('Activity reservations are available to customer accounts. Sign out and choose a customer account.')
      return
    }

    reservationMutation.mutate({
      activity_schedule_id: selectedSchedule.id,
      participants: review.participants,
      notes: review.notes,
      payment_method: paymentMethod,
      ...(paymentMethod === 'demo'
        ? {}
        : { reference_no: referenceNo.trim(), proof }),
    })
  }

  return (
    <div className="page-section booking-page">
      <Link className="back-link" to={`/activities/${activity.id}`}><ArrowLeft aria-hidden="true" size={16} /> Back to activity</Link>
      <div className="page-title-block booking-heading">
        <p className="eyebrow">Make it yours</p>
        <h1>Book {activity.name}</h1>
        <p>Choose an open session and tell us about your group.</p>
      </div>
      <Stepper currentStep={step} steps={bookingSteps} />
      <div className="booking-layout">
        <section className="booking-step-panel">
          {conflictMessage ? <p className="form-alert" role="alert">{conflictMessage}</p> : null}
          {step === 0 ? (
            <div className="booking-step-content">
              <div>
                <h2>Choose a day and time</h2>
                <p>Only future sessions with open capacity can be reserved.</p>
              </div>
              <ScheduleCalendar
                activityId={activityId}
                onChange={handleCalendarDateChange}
                value={date}
              />
              {schedulesQuery.isLoading ? (
                <div aria-busy="true" className="schedule-choice-list">
                  {Array.from({ length: 3 }, (_, index) => <Skeleton height="4.25rem" key={index} />)}
                </div>
              ) : schedulesQuery.isError ? (
                <QueryError error={schedulesQuery.error} onRetry={() => void schedulesQuery.refetch()} title="Schedule availability is unavailable." />
              ) : schedules.length === 0 ? (
                <EmptyState description="Try another date to find a session with open spots." title="No sessions on this date" />
              ) : (
                <div aria-label="Available sessions" className="schedule-choice-list" role="radiogroup">
                  {schedules.map((schedule) => {
                    const available = schedule.remaining_capacity > 0
                    const selected = schedule.id === selectedScheduleId

                    return (
                      <button
                        aria-checked={selected}
                        className={`schedule-choice ${selected ? 'is-selected' : ''}`}
                        disabled={!available}
                        key={schedule.id}
                        onClick={() => {
                          setConflictMessage(null)
                          setSelectedScheduleId(schedule.id)
                        }}
                        role="radio"
                        type="button"
                      >
                        <span className="schedule-choice-time">
                          <Clock3 aria-hidden="true" size={17} />
                          {formatScheduleRange(schedule.date, schedule.start_time, schedule.end_time)}
                        </span>
                        <span className={available ? 'schedule-choice-capacity' : 'schedule-choice-full'}>
                          {available ? `${schedule.remaining_capacity} spots left` : 'Fully booked'}
                        </span>
                      </button>
                    )
                  })}
                </div>
              )}
              <div className="booking-step-actions">
                <span>Availability refreshes every 10 seconds.</span>
                <Button disabled={!selectedSchedule || !selectedSchedule.remaining_capacity} onClick={continueToGroup}>
                  Continue <ArrowRight aria-hidden="true" size={16} />
                </Button>
              </div>
            </div>
          ) : null}

          {step === 1 ? (
            <div className="booking-step-content">
              <div>
                <h2>Tell us about your group</h2>
                <p>{selectedSchedule ? formatScheduleRange(selectedSchedule.date, selectedSchedule.start_time, selectedSchedule.end_time) : 'Selected session'}</p>
              </div>
              {isFull ? (
                <p className="form-alert" role="alert">There are fewer spots left than people in your group. Update your group size or choose another time.</p>
              ) : null}
              <div className="participant-stepper">
                <div>
                  <strong>Participants</strong>
                  <span>{selectedSchedule?.remaining_capacity ?? 0} spots remaining</span>
                </div>
                <div className="participant-controls">
                  <button
                    aria-label="Remove one participant"
                    className="icon-button"
                    disabled={participantCount <= 1}
                    onClick={() => setValue('participants', Math.max(1, participantCount - 1), { shouldValidate: true })}
                    type="button"
                  >
                    <Minus aria-hidden="true" size={17} />
                  </button>
                  <input
                    aria-label="Number of participants"
                    className="participant-count"
                    max={selectedSchedule?.remaining_capacity ?? activity.max_participants}
                    min="1"
                    type="number"
                    {...register('participants', { valueAsNumber: true })}
                  />
                  <button
                    aria-label="Add one participant"
                    className="icon-button"
                    disabled={
                      participantCount >= Math.min(
                        activity.max_participants,
                        selectedSchedule?.remaining_capacity ?? activity.max_participants,
                      )
                    }
                    onClick={() => setValue('participants', participantCount + 1, { shouldValidate: true })}
                    type="button"
                  >
                    <Plus aria-hidden="true" size={17} />
                  </button>
                </div>
              </div>
              {errors.participants ? <p className="field-message field-error" role="alert">{errors.participants.message}</p> : null}
              <Textarea
                error={errors.notes?.message}
                label="Notes for your instructor (optional)"
                maxLength={2000}
                placeholder="Share anything that would help us prepare."
                rows={4}
                {...register('notes')}
              />
              <div className="booking-step-actions">
                <Button onClick={() => setStep(0)} variant="ghost"><ArrowLeft aria-hidden="true" size={16} /> Back</Button>
                <Button onClick={handleSubmit(continueToReview)}>
                  Continue to payment <ArrowRight aria-hidden="true" size={16} />
                </Button>
              </div>
            </div>
          ) : null}

          {step === 2 ? (
            <div className="booking-step-content">
              <div>
                <h2>Pay for your booking</h2>
                <p>Online payments are reviewed before the booking is confirmed.</p>
              </div>
              <Select
                label="Payment method"
                disabled={paymentConfigQuery.isLoading || paymentConfigQuery.isError}
                onChange={(event) => {
                  const method = event.target.value as OnlinePaymentMethod
                  setPaymentMethod(method)
                  if (method === 'demo') {
                    setReferenceNo('')
                    setProof(null)
                    setProofError(null)
                  }
                  setConflictMessage(null)
                }}
                options={[
                  ...configuredPaymentMethods.map((method) => ({
                    label: paymentConfigQuery.data?.methods[method].label ?? method,
                    value: method,
                  })),
                  ...(demoPaymentAvailable
                    ? [{ label: 'Demo payment (no real money sent)', value: 'demo' }]
                    : []),
                  ...(configuredPaymentMethods.length === 0 && !demoPaymentAvailable
                    ? [{ label: 'No payment methods configured', value: 'gcash', disabled: true }]
                    : []),
                ]}
                value={paymentMethod}
              />
              <dl className="payment-summary">
                <div>
                  <dt>Booking total</dt>
                  <dd>{formatCurrency(total)}</dd>
                </div>
                <div>
                  <dt>Payment method</dt>
                  <dd>{paymentMethod === 'demo'
                    ? 'Demo payment (no real money sent)'
                    : selectedInstructions?.label ?? paymentMethod.replaceAll('_', ' ')}</dd>
                </div>
              </dl>
              {paymentMethod === 'demo' && demoPaymentAvailable ? (
                <PaymentInstructionsPanel amount={formatCurrency(total)} demo />
              ) : selectedInstructions?.configured ? (
                <>
                  <PaymentInstructionsPanel amount={formatCurrency(total)} instruction={selectedInstructions} />
                  <Input
                    autoComplete="off"
                    hint="Use 6–100 letters/numbers or hyphens from your payment receipt."
                    label="Transaction reference number"
                    maxLength={100}
                    onChange={(event) => setReferenceNo(event.target.value)}
                    placeholder="e.g. 123456789012"
                    required
                    value={referenceNo}
                  />
                  <div className="field">
                    <label className="field-label" htmlFor="booking-payment-proof">Proof of payment (optional)</label>
                    <input
                      accept="image/jpeg,image/png,image/webp"
                      aria-describedby="booking-payment-proof-hint"
                      aria-invalid={Boolean(proofError)}
                      className="field-control payment-proof-control"
                      id="booking-payment-proof"
                      onChange={(event) => selectPaymentProof(event.target.files?.[0])}
                      type="file"
                    />
                    <p className={proofError ? 'field-message field-error' : 'field-message'} id="booking-payment-proof-hint">
                      {proofError ?? (proof ? `Selected: ${proof.name}` : 'Upload a JPG, PNG, or WebP image up to 2 MB.')}
                    </p>
                  </div>
                </>
              ) : paymentConfigQuery.isLoading ? (
                <div className="payment-instructions" role="status">Loading payment options…</div>
              ) : paymentConfigQuery.isError ? (
                <p className="form-alert" role="alert">Payment options could not be loaded. Please try again.</p>
              ) : (
                <p className="form-alert" role="alert">Payment is unavailable. The shop must configure an account or enable demo mode.</p>
              )}
              <div className="booking-step-actions">
                <Button onClick={() => setStep(1)} variant="ghost"><ArrowLeft aria-hidden="true" size={16} /> Edit details</Button>
                <Button
                  disabled={
                    paymentConfigQuery.isLoading
                    || paymentConfigQuery.isError
                    || !paymentReady
                  }
                  onClick={continueToConfirmation}
                >
                  Review booking <ArrowRight aria-hidden="true" size={16} />
                </Button>
              </div>
            </div>
          ) : null}

          {step === 3 ? (
            <div className="booking-step-content">
              <div>
                <h2>Review and confirm</h2>
                <p>We will hold your selected capacity once your request is received.</p>
              </div>
              <dl className="booking-review-list">
                <div><dt>Activity</dt><dd>{activity.name}</dd></div>
                <div><dt>Session</dt><dd>{selectedSchedule ? formatScheduleRange(selectedSchedule.date, selectedSchedule.start_time, selectedSchedule.end_time) : 'Select a session'}</dd></div>
                <div><dt>Participants</dt><dd>{review.participants}</dd></div>
                <div><dt>Booking total</dt><dd>{formatCurrency(total)}</dd></div>
                <div><dt>Payment method</dt><dd>
                  {paymentMethod === 'demo'
                    ? 'Demo payment (no real money sent)'
                    : `${selectedInstructions?.label ?? paymentMethod} · ${referenceNo}`}
                </dd></div>
                <div><dt>Policy</dt><dd>Paid bookings are non-refundable if cancelled.</dd></div>
              </dl>
              {review.notes ? (
                <section aria-label="Note to instructor" className="booking-review-note">
                  <h3>Note to instructor</h3>
                  <p>{review.notes}</p>
                </section>
              ) : null}
              {selectedSchedule && selectedSchedule.remaining_capacity < review.participants ? (
                <div className="form-alert booking-capacity-alert" role="alert">
                  <span>This session no longer has enough spots. Choose another session or reduce your group size.</span>
                  <Button
                    onClick={() => {
                      setSelectedScheduleId(null)
                      setStep(0)
                      setConflictMessage(null)
                    }}
                    variant="outline"
                  >
                    Choose another session
                  </Button>
                </div>
              ) : null}
              <div className="booking-step-actions">
                <Button onClick={() => setStep(2)} variant="ghost"><ArrowLeft aria-hidden="true" size={16} /> Edit payment</Button>
                <Button
                  isLoading={reservationMutation.isPending}
                  onClick={confirmBooking}
                  disabled={!selectedSchedule || isFull}
                >
                  <Check aria-hidden="true" size={17} /> Confirm booking
                </Button>
              </div>
            </div>
          ) : null}
        </section>

        <aside aria-label="Price summary" className="booking-summary-card">
          <p className="eyebrow">Your summary</p>
          <h2>{activity.name}</h2>
          <div className="booking-summary-line">
            <span>{formatCurrency(activity.price)} × {Number(participantCount) || 1} {Number(participantCount) === 1 ? 'person' : 'people'}</span>
            <strong>{formatCurrency(total)}</strong>
          </div>
          <div className="booking-summary-total">
            <span>Total</span>
            <strong>{formatCurrency(total)}</strong>
          </div>
          <p><Users aria-hidden="true" size={15} /> Final availability is checked when you confirm.</p>
        </aside>
      </div>
    </div>
  )
}
