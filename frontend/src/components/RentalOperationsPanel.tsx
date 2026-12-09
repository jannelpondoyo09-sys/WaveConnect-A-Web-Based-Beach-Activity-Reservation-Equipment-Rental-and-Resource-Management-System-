import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { PackageCheck, ReceiptText, RotateCcw } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useNavigate } from 'react-router-dom'
import { z } from 'zod'
import type { Rental } from '../api/customer'
import { getApiErrorMessage } from '../api/errors'
import {
  checkoutRequestedRental,
  getAllCheckedOutRentals,
  getAllRequestedRentals,
  getAllReturnedRentals,
  recordRentalPayment,
  returnStaffRental,
} from '../api/staff'
import { Button } from './Button'
import { EquipmentImage } from './EquipmentImage'
import { EmptyState } from './EmptyState'
import { Input, Select, Textarea } from './FormFields'
import { Modal } from './Overlay'
import { QueryError } from './QueryError'
import { Skeleton } from './Skeleton'
import { StatusChip } from './StatusChip'
import { Table, type TableColumn } from './Table'
import { useToast } from './Toast'
import { formatCurrency } from '../lib/format'

const returnSchema = z.object({
  items: z.array(z.object({
    equipment_id: z.number().int().positive(),
    returned_good_qty: z.string().regex(/^\d+$/, 'Enter a whole number.'),
    returned_damaged_qty: z.string().regex(/^\d+$/, 'Enter a whole number.'),
    returned_maintenance_qty: z.string().regex(/^\d+$/, 'Enter a whole number.'),
    damage_fee: z.string(),
    damage_notes: z.string(),
  })).min(1),
})

type ReturnValues = z.infer<typeof returnSchema>
type ReturnQuantityField = 'returned_good_qty' | 'returned_damaged_qty' | 'returned_maintenance_qty'

const paymentOptions = [
  { label: 'Cash', value: 'cash' },
  { label: 'GCash', value: 'gcash' },
  { label: 'Maya', value: 'maya' },
  { label: 'Bank transfer', value: 'bank_transfer' },
  { label: 'Other', value: 'other' },
]

type PaymentMethod = 'cash' | 'gcash' | 'maya' | 'bank_transfer' | 'other'
const moneyInputPattern = /^(?:\d+(?:\.\d{0,2})?|\.\d{1,2})?$/

function isOnlineMethod(method: PaymentMethod): boolean {
  return ['gcash', 'maya', 'bank_transfer'].includes(method)
}

function PaymentReferenceFields({
  method,
  referenceNo,
  onReferenceChange,
  proof,
  onProofChange,
  error,
  onErrorChange,
}: {
  method: PaymentMethod
  referenceNo: string
  onReferenceChange: (value: string) => void
  proof: File | null
  onProofChange: (file: File | null) => void
  error: string | null
  onErrorChange: (error: string | null) => void
}) {
  if (!isOnlineMethod(method)) return null

  return (
    <>
      <Input
        error={referenceNo.trim() && !/^[A-Za-z0-9][A-Za-z0-9-]{5,99}$/.test(referenceNo.trim())
          ? 'Use 6–100 letters/numbers or hyphens.'
          : undefined}
        hint="Required for online payments."
        label="Transaction reference number"
        maxLength={100}
        onChange={(event) => onReferenceChange(event.target.value)}
        value={referenceNo}
      />
      <div className="field">
        <label className="field-label" htmlFor="rental-payment-proof">Proof of payment (optional)</label>
        <input
          accept="image/jpeg,image/png,image/webp"
          className="field-control payment-proof-control"
          id="rental-payment-proof"
          onChange={(event) => {
            const file = event.target.files?.[0]
            if (file && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
              onErrorChange('Choose a JPG, PNG, or WebP image.')
              onProofChange(null)
            } else if (file && file.size > 2 * 1024 * 1024) {
              onErrorChange('The image must be 2 MB or smaller.')
              onProofChange(null)
            } else {
              onErrorChange(null)
              onProofChange(file ?? null)
            }
          }}
          type="file"
        />
        <p className="field-message">{error ?? (proof ? `Selected: ${proof.name}` : 'Upload a JPG, PNG, or WebP image up to 2 MB.')}</p>
      </div>
    </>
  )
}

export function RentalOperationsPanel({ pausePolling = false }: { pausePolling?: boolean }) {
  const navigate = useNavigate()
  const [requestedCheckoutTarget, setRequestedCheckoutTarget] = useState<Rental | null>(null)
  const [paymentTarget, setPaymentTarget] = useState<Rental | null>(null)
  const [returnTarget, setReturnTarget] = useState<Rental | null>(null)
  const [lateFee, setLateFee] = useState('0.00')
  const [lateFeeAdjusted, setLateFeeAdjusted] = useState(false)
  const [collectBalance, setCollectBalance] = useState(false)
  const [requestedSearch, setRequestedSearch] = useState('')
  const [markAsPaid, setMarkAsPaid] = useState(false)
  const [paymentMethod, setPaymentMethod] = useState<PaymentMethod>('cash')
  const [amountReceived, setAmountReceived] = useState('')
  const [referenceNo, setReferenceNo] = useState('')
  const [proof, setProof] = useState<File | null>(null)
  const [proofError, setProofError] = useState<string | null>(null)
  const dialogOpen = Boolean(requestedCheckoutTarget || paymentTarget || returnTarget)
  const pollingPaused = pausePolling || dialogOpen
  const toast = useToast()
  const queryClient = useQueryClient()
  const requestedRentalsQuery = useQuery({
    queryKey: ['staff-requested-rentals'],
    queryFn: getAllRequestedRentals,
    refetchInterval: pollingPaused ? false : 15000,
  })
  const rentalsQuery = useQuery({
    queryKey: ['staff-rentals'],
    queryFn: getAllCheckedOutRentals,
    refetchInterval: pollingPaused ? false : 15000,
  })
  const returnedRentalsQuery = useQuery({
    queryKey: ['staff-returned-rentals'],
    queryFn: getAllReturnedRentals,
    refetchInterval: pollingPaused ? false : 30000,
  })
  const returnForm = useForm<ReturnValues>({
    resolver: zodResolver(returnSchema),
    defaultValues: { items: [] },
  })
  const returnItems = returnForm.watch('items')
  const damageFeesTotal = (returnItems ?? []).reduce((total, item) => (
    total + (Number(item.damage_fee || 0) * Number(item.returned_damaged_qty || 0))
  ), 0)
  const returnAdditionalCharges = Number(lateFee || 0) + damageFeesTotal
  const returnTotalCharges = Number(returnTarget?.total_amount ?? 0) + returnAdditionalCharges
  const returnBalanceDue = Math.max(0, returnTotalCharges - Number(returnTarget?.paid_amount ?? 0))

  async function refreshRentals() {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['staff-equipment'] }),
      queryClient.invalidateQueries({ queryKey: ['staff-rentals'] }),
      queryClient.invalidateQueries({ queryKey: ['staff-returned-rentals'] }),
      queryClient.invalidateQueries({ queryKey: ['staff-requested-rentals'] }),
      queryClient.invalidateQueries({ queryKey: ['rentals'] }),
      queryClient.invalidateQueries({ queryKey: ['equipment'] }),
      queryClient.invalidateQueries({ queryKey: ['staff-dashboard-stats'] }),
      queryClient.invalidateQueries({ queryKey: ['admin-equipment'] }),
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] }),
      queryClient.invalidateQueries({ queryKey: ['admin-revenue-report'] }),
    ])
  }

  const checkoutMutation = useMutation({
    mutationFn: (rental: Rental) => checkoutRequestedRental(
      rental.id,
      markAsPaid ? {
        payment_method: paymentMethod,
        amount_received: amountReceived,
        ...(isOnlineMethod(paymentMethod) ? { reference_no: referenceNo.trim(), proof } : {}),
      } : undefined,
    ),
    onSuccess: async () => {
      await refreshRentals()
      setRequestedCheckoutTarget(null)
      setMarkAsPaid(false)
      setAmountReceived('')
      setReferenceNo('')
      setProof(null)
      setProofError(null)
      toast.success(markAsPaid ? 'Rental checked out and payment recorded.' : 'Rental checked out.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not check out this rental.')),
  })
  const paymentMutation = useMutation({
    mutationFn: (rental: Rental) => recordRentalPayment(rental.id, {
      payment_method: paymentMethod,
      amount_received: amountReceived,
      ...(isOnlineMethod(paymentMethod) ? { reference_no: referenceNo.trim(), proof } : {}),
    }),
    onSuccess: async () => {
      await refreshRentals()
      setPaymentTarget(null)
      setAmountReceived('')
      setReferenceNo('')
      setProof(null)
      setProofError(null)
      toast.success('Rental payment recorded.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not record this payment.')),
  })
  const returnMutation = useMutation({
    mutationFn: (values: ReturnValues) => returnTarget
      ? returnStaffRental(returnTarget.id, {
        items: values.items.map((item) => ({
          equipment_id: item.equipment_id,
          returned_good_qty: Number(item.returned_good_qty),
          returned_damaged_qty: Number(item.returned_damaged_qty),
          returned_maintenance_qty: Number(item.returned_maintenance_qty),
          damage_fee: (Number(item.damage_fee) || 0).toFixed(2),
          damage_notes: item.damage_notes ?? '',
        })),
        ...(lateFeeAdjusted ? { late_fee: (Number(lateFee) || 0).toFixed(2) } : {}),
        ...(collectBalance && returnBalanceDue > 0
          ? {
            payment_method: paymentMethod,
            amount_received: amountReceived,
            ...(isOnlineMethod(paymentMethod) ? { reference_no: referenceNo.trim(), proof } : {}),
          }
          : {}),
      })
      : Promise.reject(new Error('Choose a rental before submitting its return.')),
    onSuccess: async (rental) => {
      await refreshRentals()
      setReturnTarget(null)
      toast.success(Number(rental.balance_due) > 0
        ? `Equipment return recorded. Balance due: ${formatCurrency(rental.balance_due)}.`
        : 'Equipment return recorded.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not record this equipment return.')),
  })

  const requestedRentals = (requestedRentalsQuery.data ?? []).filter((rental) => (
    `${rental.user?.name ?? rental.guest_name ?? ''} ${rental.items.map((item) => item.equipment.name).join(' ')}`
      .toLowerCase()
      .includes(requestedSearch.trim().toLowerCase())
  ))
  const checkedOutRentals = rentalsQuery.data ?? []
  const checkedOutColumns: TableColumn<Rental>[] = [
    {
      header: 'Rental',
      render: (rental) => (
        <div className="staff-active-rental-status">
          <strong>#{rental.id}</strong>
          <StatusChip status={rental.status} />
          {rental.is_overdue ? <StatusChip status="overdue" /> : null}
        </div>
      ),
    },
    {
      header: 'Customer',
      render: (rental) => (
        <div className="staff-active-rental-customer">
          <strong>{rental.user?.name ?? rental.guest_name ?? 'Walk-in customer'}</strong>
          <span>{rental.user?.phone ?? rental.guest_phone ?? rental.user?.email ?? 'No contact provided'}</span>
        </div>
      ),
    },
    {
      header: 'Equipment',
      render: (rental) => rental.items.map((item) => `${item.equipment.name} x${item.quantity}`).join(', '),
    },
    {
      header: 'Due',
      render: (rental) => rental.due_at
        ? new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(rental.due_at))
        : 'Time not recorded',
    },
    {
      header: 'Payment',
      render: (rental) => (
        <div className="staff-active-rental-payment">
          <strong>{formatCurrency(rental.total_amount)}</strong>
          <StatusChip status={rental.payment_status} type="payment" />
          {!rental.has_payment_record ? <span>No payment record</span> : null}
          {Number(rental.balance_due) > 0 ? <span>Balance due {formatCurrency(rental.balance_due)}</span> : null}
        </div>
      ),
    },
    {
      header: 'Actions',
      render: (rental) => (
        <div className="staff-rental-actions">
          {rental.latest_payment?.status === 'pending' ? (
            <Button
              onClick={() => navigate(`/staff/payments?status=pending&payment_id=${rental.latest_payment?.id}`)}
              variant="outline"
            >
              Review payment
            </Button>
          ) : Number(rental.balance_due) > 0 ? (
            <Button
              leadingIcon={<ReceiptText aria-hidden="true" size={15} />}
              onClick={() => openPayment(rental)}
              variant="outline"
            >
              Record payment
            </Button>
          ) : null}
          <Button leadingIcon={<RotateCcw aria-hidden="true" size={15} />} onClick={() => openReturn(rental)} variant="outline">
            Return items
          </Button>
        </div>
      ),
    },
  ]
  const returnedRentals = (returnedRentalsQuery.data ?? []).filter((rental) => (
    Number(rental.balance_due) > 0
  ))

  function paymentAmountInvalid(total: string) {
    const received = Number(amountReceived)
    const required = Number(total)
    return !Number.isFinite(received)
      || received < required
      || (paymentMethod !== 'cash' && received !== required)
  }

  function paymentReferenceInvalid(): boolean {
    return isOnlineMethod(paymentMethod) && !/^[A-Za-z0-9][A-Za-z0-9-]{5,99}$/.test(referenceNo.trim())
  }

  function cashChange(total: string) {
    return Math.max(0, Number(amountReceived || 0) - Number(total))
  }

  function openRequestedCheckout(rental: Rental) {
    setRequestedCheckoutTarget(rental)
    setMarkAsPaid(false)
    setPaymentMethod('cash')
    setAmountReceived(rental.total_amount)
    setReferenceNo('')
    setProof(null)
    setProofError(null)
  }

  function rentalAlreadyPaid(rental: Rental) {
    return rental.payment_status === 'paid'
      || rental.latest_payment?.status === 'confirmed'
      || Number(rental.paid_amount) >= Number(rental.total_amount)
  }

  function openPayment(rental: Rental) {
    setPaymentTarget(rental)
    setPaymentMethod('cash')
    setAmountReceived(rental.balance_due)
    setReferenceNo('')
    setProof(null)
    setProofError(null)
  }

  function openReturn(rental: Rental) {
    setReturnTarget(rental)
    setLateFee(rental.late_fee_estimate)
    setLateFeeAdjusted(false)
    setCollectBalance(false)
    setPaymentMethod('cash')
    setAmountReceived('')
    setReferenceNo('')
    setProof(null)
    setProofError(null)
    returnForm.reset({
      items: rental.items.map((item) => ({
        equipment_id: item.equipment_id,
        returned_good_qty: String(item.quantity),
        returned_damaged_qty: '0',
        returned_maintenance_qty: '0',
        damage_fee: '0.00',
        damage_notes: '',
      })),
    })
  }

  function updateReturnedQuantity(index: number, field: ReturnQuantityField, value: string) {
    const rentedQuantity = returnTarget?.items[index]?.quantity ?? 0
    const currentItem = returnForm.getValues(`items.${index}`)
    if (!currentItem) return

    const setQuantity = (quantityField: ReturnQuantityField, quantity: string) => {
      returnForm.setValue(`items.${index}.${quantityField}`, quantity, {
        shouldDirty: true,
        shouldValidate: true,
      })
    }

    if (!/^\d*$/.test(value)) {
      setQuantity(field, value)
      return
    }

    const requestedQuantity = Math.min(Number(value || 0), rentedQuantity)
    const damagedQuantity = Number(currentItem.returned_damaged_qty)
    const maintenanceQuantity = Number(currentItem.returned_maintenance_qty)

    if (field === 'returned_good_qty') {
      const maximumGoodQuantity = Math.max(0, rentedQuantity - damagedQuantity - maintenanceQuantity)
      setQuantity(field, String(Math.min(requestedQuantity, maximumGoodQuantity)))
      return
    }

    if (field === 'returned_damaged_qty') {
      const adjustedDamagedQuantity = Math.min(requestedQuantity, Math.max(0, rentedQuantity - maintenanceQuantity))
      setQuantity(field, String(adjustedDamagedQuantity))
      setQuantity('returned_good_qty', String(Math.max(0, rentedQuantity - adjustedDamagedQuantity - maintenanceQuantity)))
      return
    }

    const adjustedMaintenanceQuantity = Math.min(requestedQuantity, Math.max(0, rentedQuantity - damagedQuantity))
    setQuantity(field, String(adjustedMaintenanceQuantity))
    setQuantity('returned_good_qty', String(Math.max(0, rentedQuantity - damagedQuantity - adjustedMaintenanceQuantity)))
  }

  function submitReturn(values: ReturnValues) {
    if (!moneyInputPattern.test(lateFee)) {
      toast.error('Enter a valid late fee amount.')
      return
    }

    const mismatch = values.items.find((item, index) => (
      Number(item.returned_good_qty) + Number(item.returned_damaged_qty) + Number(item.returned_maintenance_qty)
      !== (returnTarget?.items[index]?.quantity ?? 0)
    ))
    if (mismatch) {
      toast.error('The good, damaged, and maintenance quantities must account for every rented unit.')
      return
    }

    if (values.items.some((item) => !moneyInputPattern.test(item.damage_fee))) {
      toast.error('Enter a valid damage fee for each damaged unit.')
      return
    }

    if (collectBalance && returnBalanceDue > 0 && paymentAmountInvalid(returnBalanceDue.toFixed(2))) {
      toast.error(paymentMethod === 'cash'
        ? 'The amount received must cover the balance due.'
        : 'Enter the exact balance for GCash or other payment.')
      return
    }

    returnMutation.mutate(values)
  }

  return (
    <>
      <section aria-labelledby="requested-rentals-title" className="staff-return-section">
        <div className="staff-section-heading">
          <div>
            <p className="eyebrow">Waiting for pickup</p>
            <h2 id="requested-rentals-title">Requested rentals</h2>
          </div>
        </div>
        <div className="staff-requested-toolbar">
          <Input
            label="Search requested rentals"
            onChange={(event) => setRequestedSearch(event.target.value)}
            placeholder="Customer name or equipment item"
            value={requestedSearch}
          />
        </div>
        {requestedRentalsQuery.isError ? (
          <QueryError error={requestedRentalsQuery.error} onRetry={() => void requestedRentalsQuery.refetch()} title="Requested rentals could not be loaded." />
        ) : requestedRentalsQuery.isLoading ? (
          <div aria-busy="true" className="staff-rental-grid">
            {[0, 1].map((item) => <Skeleton height="8rem" key={item} />)}
          </div>
        ) : requestedRentals.length ? (
          <div className="staff-rental-grid">
            {requestedRentals.map((rental) => (
              <article className="staff-rental-card" key={rental.id}>
                <div className="staff-rental-card-heading">
                  <div>
                    <p className="eyebrow">Rental #{rental.id}</p>
                    <h3>{rental.user?.name ?? rental.guest_name ?? 'Walk-in customer'}</h3>
                  </div>
                  <StatusChip status={rental.status} />
                </div>
                <p className="staff-rental-contact">{rental.user?.phone ?? rental.guest_phone ?? rental.user?.email ?? 'No contact provided'}</p>
                <p className="staff-rental-equipment">{rental.items.map((item) => `${item.equipment.name} x${item.quantity}`).join(', ')}</p>
                <div className="staff-rental-summary">
                  <strong>{formatCurrency(rental.total_amount)}</strong>
                  <StatusChip status={rental.payment_status} type="payment" />
                  {!rental.has_payment_record ? <small>No payment record</small> : null}
                </div>
                <div className="staff-rental-footer">
                  <span>Due {rental.due_at ? new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(rental.due_at)) : 'time not recorded'}</span>
                  <Button
                    disabled={checkoutMutation.isPending}
                    leadingIcon={<PackageCheck aria-hidden="true" size={15} />}
                    onClick={() => openRequestedCheckout(rental)}
                  >
                    Check out
                  </Button>
                  {rental.latest_payment?.status === 'pending' ? (
                    <Button
                      onClick={() => navigate(`/staff/payments?status=pending&payment_id=${rental.latest_payment?.id}`)}
                      variant="outline"
                    >
                      Review payment
                    </Button>
                  ) : null}
                </div>
              </article>
            ))}
          </div>
        ) : (
          <EmptyState
            description={requestedSearch ? 'Try another customer name or equipment item.' : 'Customer rental requests will appear here.'}
            title={requestedSearch ? 'No matching rentals' : 'No rentals waiting for pickup'}
          />
        )}
      </section>

      <section aria-labelledby="checked-out-title" className="staff-return-section staff-checked-out-section">
        <div className="staff-section-heading">
          <div>
            <p className="eyebrow">On the water</p>
            <h2 id="checked-out-title">Currently checked out</h2>
          </div>
        </div>
        {rentalsQuery.isError ? (
          <QueryError error={rentalsQuery.error} onRetry={() => void rentalsQuery.refetch()} title="Active rentals could not be loaded." />
        ) : rentalsQuery.isLoading ? (
          <Table
            caption="Currently checked out rentals"
            columns={checkedOutColumns}
            isLoading
            rowKey={(rental) => rental.id}
            rows={[]}
          />
        ) : checkedOutRentals.length ? (
          <Table
            caption="Currently checked out rentals"
            columns={checkedOutColumns}
            rowKey={(rental) => rental.id}
            rows={checkedOutRentals}
          />
        ) : (
          <EmptyState description="Equipment checked out by staff will appear here." title="No active checkouts" />
        )}
      </section>

      <section aria-labelledby="unpaid-fees-title" className="staff-return-section">
        <div className="staff-section-heading">
          <div>
            <p className="eyebrow">Collections</p>
            <h2 id="unpaid-fees-title">Outstanding rental balances</h2>
          </div>
        </div>
        {returnedRentalsQuery.isError ? (
          <QueryError error={returnedRentalsQuery.error} onRetry={() => void returnedRentalsQuery.refetch()} title="Outstanding balances could not be loaded." />
        ) : returnedRentalsQuery.isLoading ? (
          <div aria-busy="true" className="staff-rental-grid"><Skeleton height="8rem" /></div>
        ) : returnedRentals.length ? (
          <div className="staff-rental-grid">
            {returnedRentals.map((rental) => {
              return (
                <article className="staff-rental-card" key={rental.id}>
                  <div className="staff-rental-card-heading">
                    <div><p className="eyebrow">Rental #{rental.id}</p><h3>{rental.user?.name ?? rental.guest_name ?? 'Walk-in customer'}</h3></div>
                    <StatusChip status="balance_due" />
                  </div>
                  <p className="staff-rental-equipment">{rental.items.map((item) => item.equipment.name).join(', ')}</p>
                  <p className="staff-rental-equipment">
                    Total charges {formatCurrency(Number(rental.total_amount) + Number(rental.additional_charges_total))}
                    {' · '}Paid {formatCurrency(rental.amount_paid_total)}
                  </p>
                  <p className="staff-rental-outstanding">Balance due: {formatCurrency(rental.balance_due)}</p>
                  {rental.latest_payment?.status === 'pending' ? (
                    <Button
                      onClick={() => navigate(`/staff/payments?status=pending&payment_id=${rental.latest_payment?.id}`)}
                      variant="outline"
                    >
                      Review payment
                    </Button>
                  ) : (
                    <Button leadingIcon={<ReceiptText aria-hidden="true" size={15} />} onClick={() => openPayment(rental)} variant="outline">
                      Record balance payment
                    </Button>
                  )}
                </article>
              )
            })}
          </div>
        ) : (
          <EmptyState description="Returned rentals with an unpaid balance will appear here." title="No outstanding balances" />
        )}
      </section>

      {requestedCheckoutTarget ? (
        <Modal isOpen onClose={() => setRequestedCheckoutTarget(null)} title={`Check out rental #${requestedCheckoutTarget.id}`}>
          <div className="staff-form">
            <div className="staff-selected-equipment">
              <strong>Items</strong>
              <ul>
                {requestedCheckoutTarget.items.map((item) => (
                  <li className="staff-selected-equipment-item" key={item.id}>
                    <EquipmentImage
                      category={item.equipment.category}
                      imageUrl={item.equipment.image_url}
                      name={item.equipment.name}
                      variant="thumbnail"
                    />
                    <span>{item.equipment.name} x{item.quantity}</span>
                  </li>
                ))}
              </ul>
              <p className="staff-rental-total">Total: {formatCurrency(requestedCheckoutTarget.total_amount)}</p>
            </div>
            <div className="staff-payment-section">
              <h3>Payment</h3>
              {rentalAlreadyPaid(requestedCheckoutTarget) ? (
                <p className="staff-inline-hint">Payment is already confirmed. No payment is due at pickup.</p>
              ) : (
                <label className="staff-payment-toggle">
                  <input
                    checked={markAsPaid}
                    disabled={requestedCheckoutTarget.latest_payment?.status === 'pending'}
                    onChange={(event) => {
                      setMarkAsPaid(event.target.checked)
                      if (event.target.checked) setAmountReceived(requestedCheckoutTarget.total_amount)
                    }}
                    type="checkbox"
                  />
                  <span>Mark as paid at checkout</span>
                </label>
              )}
              {requestedCheckoutTarget.latest_payment?.status === 'pending' ? (
                <p className="staff-inline-hint">Review the submitted payment before recording another payment.</p>
              ) : null}
              {markAsPaid && !rentalAlreadyPaid(requestedCheckoutTarget) ? (
                <>
                  <Select
                    label="Payment method"
                    onChange={(event) => setPaymentMethod(event.target.value as PaymentMethod)}
                    options={paymentOptions}
                    value={paymentMethod}
                  />
                  <Input
                    error={paymentAmountInvalid(requestedCheckoutTarget.total_amount)
                      ? paymentMethod === 'cash'
                        ? 'Amount received must cover the rental total.'
                        : 'Enter the exact rental total for GCash or other payment.'
                      : undefined}
                    label="Amount received"
                    onChange={(event) => setAmountReceived(event.target.value)}
                    inputMode="decimal"
                    type="text"
                    value={amountReceived}
                  />
                  {paymentMethod === 'cash' ? (
                    <p className="staff-payment-change">Change due: {formatCurrency(cashChange(requestedCheckoutTarget.total_amount))}</p>
                  ) : null}
                  <PaymentReferenceFields
                    error={proofError}
                    method={paymentMethod}
                    onErrorChange={setProofError}
                    onProofChange={setProof}
                    onReferenceChange={setReferenceNo}
                    proof={proof}
                    referenceNo={referenceNo}
                  />
                </>
              ) : null}
            </div>
            <div className="staff-form-actions">
              <Button onClick={() => setRequestedCheckoutTarget(null)} type="button" variant="ghost">Close</Button>
              <Button
                disabled={markAsPaid && (
                  paymentAmountInvalid(requestedCheckoutTarget.total_amount)
                  || paymentReferenceInvalid()
                  || Boolean(proofError)
                )}
                isLoading={checkoutMutation.isPending}
                leadingIcon={<PackageCheck aria-hidden="true" size={16} />}
                onClick={() => checkoutMutation.mutate(requestedCheckoutTarget)}
              >
                {rentalAlreadyPaid(requestedCheckoutTarget)
                  ? 'Check out'
                  : markAsPaid
                    ? 'Check out & mark as paid'
                    : 'Check out without payment'}
              </Button>
            </div>
          </div>
        </Modal>
      ) : null}

      {paymentTarget ? (
        <Modal isOpen onClose={() => setPaymentTarget(null)} title={`Record payment for rental #${paymentTarget.id}`}>
          <div className="staff-form">
            <p className="staff-inline-hint">Balance due: {formatCurrency(paymentTarget.balance_due)}</p>
            <Select
              label="Payment method"
              onChange={(event) => setPaymentMethod(event.target.value as PaymentMethod)}
              options={paymentOptions}
              value={paymentMethod}
            />
            <Input
              error={paymentAmountInvalid(paymentTarget.balance_due)
                ? paymentMethod === 'cash'
                  ? 'Amount received must cover the outstanding balance.'
                  : 'Enter the exact balance for GCash or other payment.'
                : undefined}
              label="Amount received"
              onChange={(event) => setAmountReceived(event.target.value)}
              inputMode="decimal"
              type="text"
              value={amountReceived}
            />
            {paymentMethod === 'cash' ? (
              <p className="staff-payment-change">Change due: {formatCurrency(cashChange(paymentTarget.balance_due))}</p>
            ) : null}
            <PaymentReferenceFields
              error={proofError}
              method={paymentMethod}
              onErrorChange={setProofError}
              onProofChange={setProof}
              onReferenceChange={setReferenceNo}
              proof={proof}
              referenceNo={referenceNo}
            />
            <div className="staff-form-actions">
              <Button onClick={() => setPaymentTarget(null)} type="button" variant="ghost">Cancel</Button>
              <Button
                disabled={paymentAmountInvalid(paymentTarget.balance_due) || paymentReferenceInvalid() || Boolean(proofError)}
                isLoading={paymentMutation.isPending}
                leadingIcon={<ReceiptText aria-hidden="true" size={16} />}
                onClick={() => paymentMutation.mutate(paymentTarget)}
              >
                Record payment
              </Button>
            </div>
          </div>
        </Modal>
      ) : null}

      {returnTarget ? (
        <Modal isOpen onClose={() => setReturnTarget(null)} title={`Return rental #${returnTarget.id}`}>
          <form className="staff-form" noValidate onSubmit={returnForm.handleSubmit(submitReturn)}>
            <p className="staff-inline-hint">Record the condition of each returned item.</p>
            <Input
              hint="Calculated from overdue hours. Adjust the amount if needed."
              label="Late fee"
              inputMode="decimal"
              onChange={(event) => {
                setLateFee(event.target.value)
                setLateFeeAdjusted(true)
              }}
              type="text"
              value={lateFee}
            />
            {returnTarget.items.map((item, index) => (
              <div className="staff-return-item" key={item.equipment_id}>
                <div className="staff-return-item-heading">
                  <EquipmentImage
                    category={item.equipment.category}
                    imageUrl={item.equipment.image_url}
                    name={item.equipment.name}
                    variant="thumbnail"
                  />
                  <strong>{item.equipment.name} x{item.quantity}</strong>
                </div>
                <div className="staff-return-quantity-grid">
                  <Input
                    error={returnForm.formState.errors.items?.[index]?.returned_good_qty?.message}
                    inputMode="numeric"
                    label="Good"
                    type="text"
                    {...returnForm.register(`items.${index}.returned_good_qty`, {
                      onChange: (event) => updateReturnedQuantity(index, 'returned_good_qty', event.target.value),
                    })}
                  />
                  <Input
                    error={returnForm.formState.errors.items?.[index]?.returned_damaged_qty?.message}
                    inputMode="numeric"
                    label="Damaged"
                    type="text"
                    {...returnForm.register(`items.${index}.returned_damaged_qty`, {
                      onChange: (event) => updateReturnedQuantity(index, 'returned_damaged_qty', event.target.value),
                    })}
                  />
                  <Input
                    error={returnForm.formState.errors.items?.[index]?.returned_maintenance_qty?.message}
                    inputMode="numeric"
                    label="Under maintenance"
                    type="text"
                    {...returnForm.register(`items.${index}.returned_maintenance_qty`, {
                      onChange: (event) => updateReturnedQuantity(index, 'returned_maintenance_qty', event.target.value),
                    })}
                  />
                </div>
                <p aria-live="polite" className="staff-inline-hint">
                  Remaining to account for: {item.quantity - (
                    Number(returnItems?.[index]?.returned_good_qty || 0)
                    + Number(returnItems?.[index]?.returned_damaged_qty || 0)
                    + Number(returnItems?.[index]?.returned_maintenance_qty || 0)
                  )}
                </p>
                {Number(returnItems?.[index]?.returned_damaged_qty || 0)
                  + Number(returnItems?.[index]?.returned_maintenance_qty || 0) > 0 ? (
                  <>
                    <Input
                      readOnly={Number(returnItems?.[index]?.returned_damaged_qty || 0) === 0}
                      error={returnForm.formState.errors.items?.[index]?.damage_fee?.message}
                      hint={Number(returnItems?.[index]?.returned_damaged_qty || 0) > 0
                        ? 'Per damaged unit; included in the return balance.'
                        : 'Damage fees apply only to damaged units.'}
                      inputMode="decimal"
                      label="Damage fee per damaged unit"
                      type="text"
                      {...returnForm.register(`items.${index}.damage_fee`)}
                    />
                    <Textarea
                      label="Damage notes"
                      maxLength={2000}
                      rows={2}
                      {...returnForm.register(`items.${index}.damage_notes`)}
                    />
                  </>
                ) : null}
              </div>
            ))}
            <div className="staff-return-summary">
              <h3>Return summary</h3>
              <p><span>Base rental amount</span><strong>{formatCurrency(returnTarget.total_amount)}</strong></p>
              <p><span>Late fee</span><strong>{formatCurrency(lateFee || '0')}</strong></p>
              <p><span>Damage fees</span><strong>{formatCurrency(damageFeesTotal)}</strong></p>
              <p><span>Total charges</span><strong>{formatCurrency(returnTotalCharges)}</strong></p>
              <p><span>Amount already paid</span><strong>{formatCurrency(returnTarget.paid_amount)}</strong></p>
              <p className="staff-return-balance"><span>Balance due</span><strong>{formatCurrency(returnBalanceDue)}</strong></p>
            </div>
            {returnBalanceDue > 0 ? (
              <>
                <label className="staff-payment-toggle">
                  <input
                    checked={collectBalance}
                    onChange={(event) => {
                      setCollectBalance(event.target.checked)
                      if (event.target.checked) setAmountReceived(returnBalanceDue.toFixed(2))
                    }}
                    type="checkbox"
                  />
                  <span>Collect balance payment now</span>
                </label>
                {collectBalance ? (
                  <>
                    <Select
                      label="Payment method"
                      onChange={(event) => setPaymentMethod(event.target.value as PaymentMethod)}
                      options={paymentOptions}
                      value={paymentMethod}
                    />
                    <Input
                      error={paymentAmountInvalid(returnBalanceDue.toFixed(2))
                        ? paymentMethod === 'cash'
                          ? 'Amount received must cover the balance due.'
                          : 'Enter the exact balance for GCash or other payment.'
                        : undefined}
                      label="Amount received"
                      onChange={(event) => setAmountReceived(event.target.value)}
                      inputMode="decimal"
                      type="text"
                      value={amountReceived}
                    />
                    {paymentMethod === 'cash' ? (
                      <p className="staff-payment-change">Change due: {formatCurrency(cashChange(returnBalanceDue.toFixed(2)))}</p>
                    ) : null}
                    <PaymentReferenceFields
                      error={proofError}
                      method={paymentMethod}
                      onErrorChange={setProofError}
                      onProofChange={setProof}
                      onReferenceChange={setReferenceNo}
                      proof={proof}
                      referenceNo={referenceNo}
                    />
                  </>
                ) : null}
              </>
            ) : null}
            <div className="staff-form-actions">
              <Button onClick={() => setReturnTarget(null)} type="button" variant="ghost">Keep checked out</Button>
              <Button
                disabled={collectBalance && returnBalanceDue > 0 && (
                  paymentAmountInvalid(returnBalanceDue.toFixed(2))
                  || paymentReferenceInvalid()
                  || Boolean(proofError)
                )}
                isLoading={returnMutation.isPending}
                leadingIcon={<RotateCcw aria-hidden="true" size={16} />}
                type="submit"
              >
                Record return
              </Button>
            </div>
          </form>
        </Modal>
      ) : null}
    </>
  )
}
