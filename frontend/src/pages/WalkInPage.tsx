import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Printer, ReceiptText } from 'lucide-react'
import { useMemo, useState, type FormEvent } from 'react'
import { getActivities, getActivitySchedules, type Activity, type ActivitySchedule, type Equipment } from '../api/customer'
import { getApiErrorMessage } from '../api/errors'
import { getAllEquipment } from '../api/staff'
import { createWalkIn, type WalkInReceipt } from '../api/walkins'
import { Button } from '../components/Button'
import { EmptyState } from '../components/EmptyState'
import { Input, Select } from '../components/FormFields'
import { QueryError } from '../components/QueryError'
import { ScheduleCalendar } from '../components/ScheduleCalendar'
import { Skeleton } from '../components/Skeleton'
import { StaffPageHeader } from '../components/StaffPageHeader'
import { useToast } from '../components/Toast'
import { beachDateString, formatCurrency } from '../lib/format'

function scheduleDateTime(schedule: ActivitySchedule, time: string) {
  return new Date(`${schedule.date}T${time}`)
}

function formatTime(date: Date) {
  return date.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' })
}

function formatReceiptItem(item: WalkInReceipt['items'][number]) {
  if (item.type === 'activity' && item.date && item.start_time && item.end_time) {
    const start = new Date(`${item.date}T${item.start_time}`)
    const end = new Date(`${item.date}T${item.end_time}`)
    const date = start.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })
    return `${date}, ${formatTime(start)} to ${formatTime(end)} · ${item.quantity} participant${item.quantity === 1 ? '' : 's'}`
  }

  return `${item.quantity} × ${item.duration_hours}h (${item.billable_days} day${item.billable_days === 1 ? '' : 's'})`
}

export function WalkInPage() {
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [activityId, setActivityId] = useState('')
  const [scheduleDate, setScheduleDate] = useState(beachDateString(new Date()))
  const [scheduleId, setScheduleId] = useState('')
  const [participants, setParticipants] = useState(1)
  const [selectedQuantities, setSelectedQuantities] = useState<Record<number, string>>({})
  const [durationHours, setDurationHours] = useState(4)
  const [paymentMethod, setPaymentMethod] = useState<'cash' | 'gcash'>('cash')
  const [amountReceived, setAmountReceived] = useState('')
  const [referenceNo, setReferenceNo] = useState('')
  const [receipt, setReceipt] = useState<WalkInReceipt | null>(null)
  const [submitError, setSubmitError] = useState<string | null>(null)
  const queryClient = useQueryClient()
  const toast = useToast()

  const activitiesQuery = useQuery({
    queryKey: ['walk-in-activities'],
    queryFn: () => getActivities({ per_page: 50 }),
  })
  const equipmentQuery = useQuery({
    queryKey: ['walk-in-equipment'],
    queryFn: getAllEquipment,
  })
  const schedulesQuery = useQuery({
    queryKey: ['walk-in-schedules', activityId, scheduleDate],
    queryFn: () => getActivitySchedules(Number(activityId), scheduleDate),
    enabled: Boolean(activityId && scheduleDate),
  })
  const activities = activitiesQuery.data?.items ?? []
  const equipment = (equipmentQuery.data ?? []).filter((item) => item.is_active && item.quantity_available > 0)
  const selectedActivity = activities.find((activity) => String(activity.id) === activityId)
  const availableSchedules = (schedulesQuery.data?.items ?? []).filter((schedule) => (
    schedule.remaining_capacity > 0 && scheduleDateTime(schedule, schedule.start_time).getTime() > Date.now()
  ))
  const selectedSchedule = availableSchedules.find((schedule) => String(schedule.id) === scheduleId)
  const selectedEquipment = equipment.filter((item) => item.id in selectedQuantities)
  const billableDays = Math.max(1, Math.ceil(durationHours / 24))
  const activityTotal = selectedActivity && selectedSchedule
    ? Number(selectedActivity.price) * participants
    : 0
  const equipmentTotal = selectedEquipment.reduce(
    (total, item) => total + Number(item.rental_price) * Number(selectedQuantities[item.id] || 0) * billableDays,
    0,
  )
  const total = activityTotal + equipmentTotal
  const selectedParticipantLimit = selectedSchedule
    ? Math.min(selectedSchedule.remaining_capacity, selectedActivity?.max_participants ?? 1)
    : 1
  const phoneValid = /^09\d{9}$/.test(phone.trim())
  const canSubmit = Boolean(
    name.trim()
    && phoneValid
    && total > 0
    && selectedEquipment.every((item) => isEquipmentQuantityValid(item))
    && (!activityId || selectedSchedule)
    && (selectedSchedule || selectedEquipment.length > 0)
    && (paymentMethod === 'gcash'
      ? referenceNo.trim().length > 0
      : Number(amountReceived) >= total),
  )

  const submitMutation = useMutation({
    mutationFn: createWalkIn,
    onSuccess: async (result) => {
      setReceipt(result.receipt)
      setSubmitError(null)
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['staff-equipment'] }),
        queryClient.invalidateQueries({ queryKey: ['admin-equipment'] }),
        queryClient.invalidateQueries({ queryKey: ['equipment'] }),
        queryClient.invalidateQueries({ queryKey: ['rentals'] }),
        queryClient.invalidateQueries({ queryKey: ['reservations'] }),
        queryClient.invalidateQueries({ queryKey: ['staff-dashboard-stats'] }),
        queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] }),
      ])
      toast.success('Walk-in transaction completed.')
    },
    onError: (error: unknown) => setSubmitError(getApiErrorMessage(error, 'Could not complete the walk-in transaction.')),
  })

  const activityOptions = useMemo(() => [
    { label: 'No activity reservation', value: '' },
    ...activities.map((activity: Activity) => ({ label: activity.name, value: String(activity.id) })),
  ], [activities])

  function handleActivityChange(value: string) {
    setActivityId(value)
    setScheduleId('')
    setParticipants(1)
  }

  function handleScheduleChange(value: string) {
    setScheduleId(value)
    const schedule = availableSchedules.find((entry) => String(entry.id) === value)
    const limit = Math.min(schedule?.remaining_capacity ?? 1, selectedActivity?.max_participants ?? 1)
    setParticipants((current) => Math.min(current, limit))
  }

  function toggleEquipment(item: Equipment, checked: boolean) {
    setSelectedQuantities((current) => {
      if (!checked) {
        const next = { ...current }
        delete next[item.id]
        return next
      }

      return { ...current, [item.id]: current[item.id] ?? '1' }
    })
  }

  function isEquipmentQuantityValid(item: Equipment): boolean {
    const quantity = selectedQuantities[item.id] ?? ''
    return /^\d+$/.test(quantity)
      && Number(quantity) >= 1
      && Number(quantity) <= item.quantity_available
  }

  function equipmentQuantityError(item: Equipment): string | undefined {
    const quantity = selectedQuantities[item.id] ?? ''
    if (!quantity) return 'Enter a quantity to rent.'
    if (!/^\d+$/.test(quantity) || Number(quantity) < 1) return 'Enter a whole quantity of at least 1.'
    if (Number(quantity) > item.quantity_available) {
      return `Only ${item.quantity_available} ${item.quantity_available === 1 ? 'unit is' : 'units are'} available.`
    }

    return undefined
  }

  function updateEquipmentQuantity(item: Equipment, quantity: string) {
    const enteredQuantity = Number(quantity)
    const boundedQuantity = /^\d+$/.test(quantity) && enteredQuantity > item.quantity_available
      ? String(item.quantity_available)
      : quantity

    setSelectedQuantities((current) => ({
      ...current,
      [item.id]: boundedQuantity,
    }))
  }

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSubmitError(null)
    if (!canSubmit) return

    submitMutation.mutate({
      name: name.trim(),
      phone: phone.trim(),
      ...(selectedSchedule ? {
        activity_schedule_id: selectedSchedule.id,
        participants,
      } : {}),
      ...(selectedEquipment.length > 0 ? {
        items: selectedEquipment.map((item) => ({
          equipment_id: item.id,
          quantity: Number(selectedQuantities[item.id]),
        })),
        duration_hours: durationHours,
      } : {}),
      payment_method: paymentMethod,
      ...(paymentMethod === 'cash'
        ? { amount_received: amountReceived }
        : { reference_no: referenceNo.trim() }),
    })
  }

  async function refreshReceiptData() {
    setReceipt(null)
    setScheduleId('')
    setSelectedQuantities({})
    setAmountReceived('')
    setReferenceNo('')
    setSubmitError(null)
  }

  if (activitiesQuery.isError || equipmentQuery.isError) {
    return (
      <div className="staff-page">
        <StaffPageHeader description="Register a counter customer and complete their booking or rental." title="Walk-in" />
        <QueryError
          error={activitiesQuery.error ?? equipmentQuery.error}
          onRetry={() => {
            void activitiesQuery.refetch()
            void equipmentQuery.refetch()
          }}
          title="Walk-in options could not be loaded."
        />
      </div>
    )
  }

  return (
    <div className="staff-page walk-in-page">
      <StaffPageHeader
        description="Register a customer without an account, add an activity and/or equipment, then collect full payment."
        title="Walk-in"
      />
      {activitiesQuery.isLoading || equipmentQuery.isLoading ? (
        <div aria-busy="true" className="walk-in-loading">
          <Skeleton height="3rem" />
          <Skeleton height="18rem" />
        </div>
      ) : (
        <div className="walk-in-columns">
          <form className="walk-in-form" onSubmit={handleSubmit}>
            <section aria-labelledby="walk-in-customer-title" className="walk-in-panel">
              <h2 id="walk-in-customer-title">Customer</h2>
              <div className="walk-in-fields">
                <Input
                  autoComplete="name"
                  label="Full name"
                  onChange={(event) => setName(event.target.value)}
                  required
                  value={name}
                />
                <Input
                  autoComplete="tel"
                  error={phone && !phoneValid ? 'Enter a Philippine mobile number, e.g. 09171234567.' : undefined}
                  inputMode="numeric"
                  label="Mobile number"
                  maxLength={11}
                  onChange={(event) => setPhone(event.target.value)}
                  pattern="09[0-9]{9}"
                  placeholder="09171234567"
                  required
                  value={phone}
                />
              </div>
            </section>

            <section aria-labelledby="walk-in-activity-title" className="walk-in-panel">
              <h2 id="walk-in-activity-title">Activity session <span>Optional</span></h2>
              <div className="walk-in-fields">
                <Select
                  label="Activity"
                  onChange={(event) => handleActivityChange(event.target.value)}
                  options={activityOptions}
                  value={activityId}
                />
                {activityId ? (
                  <>
                    <div className="walk-in-calendar-field">
                      <span className="field-label">Session date</span>
                      <p className="field-message">Highlighted dates have open sessions; the number shows available spots.</p>
                      <ScheduleCalendar
                        activityId={Number(activityId)}
                        onChange={(nextDate) => {
                          setScheduleDate(nextDate)
                          setScheduleId('')
                        }}
                        value={scheduleDate}
                      />
                    </div>
                    {schedulesQuery.isError ? (
                      <QueryError
                        error={schedulesQuery.error}
                        onRetry={() => void schedulesQuery.refetch()}
                        title="Sessions could not be loaded."
                      />
                    ) : schedulesQuery.isLoading ? (
                      <Skeleton height="3rem" />
                    ) : availableSchedules.length > 0 ? (
                      <Select
                        label="Time slot"
                        onChange={(event) => handleScheduleChange(event.target.value)}
                        options={[
                          { label: 'Choose a session', value: '' },
                          ...availableSchedules.map((schedule) => {
                            const startsAt = scheduleDateTime(schedule, schedule.start_time)
                            const endsAt = scheduleDateTime(schedule, schedule.end_time)
                            return {
                              label: `${formatTime(startsAt)} to ${formatTime(endsAt)} · ${schedule.remaining_capacity} spots · ${schedule.instructor?.name ?? 'No instructor assigned'}`,
                              value: String(schedule.id),
                            }
                          }),
                        ]}
                        value={scheduleId}
                      />
                    ) : (
                      <p className="walk-in-inline-message">No open sessions are available on this date.</p>
                    )}
                    {selectedSchedule ? (
                      <Input
                        label="Participants"
                        max={selectedParticipantLimit}
                        min={1}
                        onChange={(event) => setParticipants(Math.max(1, Math.min(selectedParticipantLimit, Number(event.target.value) || 1)))}
                        type="number"
                        value={participants}
                      />
                    ) : null}
                  </>
                ) : null}
              </div>
            </section>

            <section aria-labelledby="walk-in-equipment-title" className="walk-in-panel">
              <h2 id="walk-in-equipment-title">Equipment rental <span>Optional</span></h2>
              {equipment.length === 0 ? (
                <EmptyState description="There is no available equipment to rent right now." title="No available equipment" />
              ) : (
                <>
                  <div className="walk-in-equipment-list">
                    {equipment.map((item) => {
                      const selected = item.id in selectedQuantities
                      return (
                        <div className={`walk-in-equipment-row ${selected ? 'walk-in-equipment-selected' : ''}`} key={item.id}>
                          <input
                            aria-label={`Add ${item.name} to this rental`}
                            checked={selected}
                            id={`walk-in-equipment-${item.id}`}
                            onChange={(event) => toggleEquipment(item, event.target.checked)}
                            type="checkbox"
                          />
                          <label htmlFor={`walk-in-equipment-${item.id}`}>
                            <strong>{item.name}</strong>
                            <span>{formatCurrency(item.rental_price)} / day · {item.quantity_available} available</span>
                          </label>
                          {selected ? (
                            <Input
                              aria-label={`${item.name} quantity`}
                              error={equipmentQuantityError(item)}
                              label="Qty"
                              max={item.quantity_available}
                              min={1}
                              onChange={(event) => updateEquipmentQuantity(item, event.target.value)}
                              step={1}
                              type="number"
                              value={selectedQuantities[item.id] ?? ''}
                            />
                          ) : null}
                        </div>
                      )
                    })}
                  </div>
                  {selectedEquipment.length > 0 ? (
                    <Input
                      hint={`Billed by full days; this rental uses ${billableDays} day${billableDays === 1 ? '' : 's'}.`}
                      label="Rental duration (hours)"
                      max={72}
                      min={1}
                      onChange={(event) => setDurationHours(Math.max(1, Math.min(72, Number(event.target.value) || 1)))}
                      type="number"
                      value={durationHours}
                    />
                  ) : null}
                </>
              )}
            </section>

            <section aria-labelledby="walk-in-payment-title" className="walk-in-panel">
              <h2 id="walk-in-payment-title">Payment</h2>
              <div className="walk-in-fields">
                <Select
                  label="Payment method"
                  onChange={(event) => setPaymentMethod(event.target.value as 'cash' | 'gcash')}
                  options={[
                    { label: 'Cash', value: 'cash' },
                    { label: 'GCash', value: 'gcash' },
                  ]}
                  value={paymentMethod}
                />
                {paymentMethod === 'cash' ? (
                  <Input
                    label="Amount received"
                    min="0.01"
                    onChange={(event) => setAmountReceived(event.target.value)}
                    required
                    step="0.01"
                    type="number"
                    value={amountReceived}
                  />
                ) : (
                  <Input
                    label="GCash reference number"
                    onChange={(event) => setReferenceNo(event.target.value)}
                    required
                    value={referenceNo}
                  />
                )}
              </div>
            </section>

            {submitError ? <p className="walk-in-error" role="alert">{submitError}</p> : null}
            <div className="walk-in-submit">
              <div>
                <span>Total due</span>
                <strong>{formatCurrency(total)}</strong>
              </div>
              {paymentMethod === 'cash' && Number(amountReceived) >= total && total > 0 ? (
                <span>Change due: {formatCurrency(Number(amountReceived) - total)}</span>
              ) : null}
              <Button disabled={!canSubmit || submitMutation.isPending} type="submit">
                {submitMutation.isPending ? 'Processing…' : 'Confirm and complete'}
              </Button>
            </div>
          </form>

          <aside className="walk-in-summary" aria-label="Walk-in summary">
            <div className="walk-in-panel">
              <h2>Transaction summary</h2>
              {!selectedSchedule && selectedEquipment.length === 0 ? (
                <p className="walk-in-inline-message">Choose an activity session, equipment, or both.</p>
              ) : (
                <ul>
                  {selectedSchedule && selectedActivity ? (
                    <li>
                      <span>{selectedActivity.name} × {participants}</span>
                      <strong>{formatCurrency(activityTotal)}</strong>
                    </li>
                  ) : null}
                  {selectedEquipment.map((item) => (
                    <li key={item.id}>
                      <span>{item.name} × {selectedQuantities[item.id] || '—'} · {billableDays} day{billableDays === 1 ? '' : 's'}</span>
                      <strong>{formatCurrency(Number(item.rental_price) * Number(selectedQuantities[item.id] || 0) * billableDays)}</strong>
                    </li>
                  ))}
                </ul>
              )}
              <div className="walk-in-summary-total">
                <span>Total</span>
                <strong>{formatCurrency(total)}</strong>
              </div>
              {selectedSchedule ? (
                <p className="walk-in-inline-message">
                  {selectedSchedule.date} · {formatTime(scheduleDateTime(selectedSchedule, selectedSchedule.start_time))}
                  {' to '}
                  {formatTime(scheduleDateTime(selectedSchedule, selectedSchedule.end_time))}
                </p>
              ) : null}
            </div>
          </aside>
        </div>
      )}

      {receipt ? (
        <section aria-labelledby="walk-in-receipt-title" className="walk-in-receipt" id="walk-in-receipt">
          <div className="walk-in-receipt-heading">
            <div>
              <p className="eyebrow">Transaction complete</p>
              <h2 id="walk-in-receipt-title"><ReceiptText aria-hidden="true" size={20} /> Walk-in receipt</h2>
            </div>
            <div className="walk-in-receipt-actions">
              <Button leadingIcon={<Printer aria-hidden="true" size={16} />} onClick={() => window.print()} variant="outline">
                Print receipt
              </Button>
              <Button onClick={() => void refreshReceiptData()} variant="ghost">New walk-in</Button>
            </div>
          </div>
          <div className="walk-in-receipt-card">
            <p>{new Date(receipt.created_at).toLocaleString()}</p>
            <p><strong>{receipt.customer.name}</strong> · {receipt.customer.phone}</p>
            <ul>
              {receipt.items.map((item, index) => (
                <li key={`${item.type}-${item.description}-${index}`}>
                  <div>
                    <strong>{item.description}</strong>
                    <span>{formatReceiptItem(item)}</span>
                  </div>
                  <strong>{formatCurrency(item.total)}</strong>
                </li>
              ))}
            </ul>
            <div className="walk-in-receipt-total"><span>Total paid</span><strong>{formatCurrency(receipt.total)}</strong></div>
            <div className="walk-in-receipt-payment">
              <span>Payment: {receipt.payment.method === 'gcash' ? 'GCash' : 'Cash'}</span>
              {receipt.payment.reference_no ? <span>Reference: {receipt.payment.reference_no}</span> : null}
              {receipt.payment.method === 'cash' ? (
                <>
                  <span>Received: {formatCurrency(receipt.payment.amount_received)}</span>
                  <span>Change: {formatCurrency(receipt.payment.change_due)}</span>
                </>
              ) : null}
            </div>
          </div>
        </section>
      ) : null}
    </div>
  )
}
