import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Minus, Plus, ShoppingBag, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useLocation, useNavigate } from 'react-router-dom'
import { useEffect } from 'react'
import { z } from 'zod'
import { createRental, getEquipment, getPaymentConfig, type Equipment, type OnlinePaymentMethod } from '../api/customer'
import { getApiErrorMessage } from '../api/errors'
import { Button } from '../components/Button'
import { EquipmentImage } from '../components/EquipmentImage'
import { EmptyState } from '../components/EmptyState'
import { Input, Select } from '../components/FormFields'
import { QueryError } from '../components/QueryError'
import { Skeleton } from '../components/Skeleton'
import { StatusChip } from '../components/StatusChip'
import { Tabs, type TabItem } from '../components/Tabs'
import { useAuth } from '../hooks/useAuth'
import { formatCurrency } from '../lib/format'
import { useToast } from '../components/Toast'
import { PaymentInstructionsPanel } from '../components/PaymentInstructionsPanel'
import {
  clampEquipmentQuantity,
  customerEquipmentStatus,
  filterAndSortEquipment,
  type CustomerEquipmentStatus,
} from '../lib/equipment'

const rentalSchema = z.object({
  items: z.array(z.object({
    equipmentId: z.number().int(),
    quantity: z.number().int().min(1),
  })).min(1, 'Choose at least one available item.').max(20),
  durationDays: z.number().int().min(1).max(30),
})

type RentalValues = z.infer<typeof rentalSchema>

const categories = [
  { id: 'all', label: 'All gear' },
  { id: 'surfboard', label: 'Surfboards' },
  { id: 'skimboard', label: 'Skimboards' },
  { id: 'mask', label: 'Masks' },
  { id: 'snorkel', label: 'Snorkel sets' },
  { id: 'fins', label: 'Fins' },
  { id: 'life_jacket', label: 'Life jackets' },
  { id: 'other', label: 'Other' },
]

export function EquipmentPage() {
  const [checkoutError, setCheckoutError] = useState<string | null>(null)
  const [search, setSearch] = useState('')
  const [availableOnly, setAvailableOnly] = useState(false)
  const [draftQuantities, setDraftQuantities] = useState<Record<number, number>>({})
  const [paymentMethod, setPaymentMethod] = useState<OnlinePaymentMethod | 'counter'>('gcash')
  const [referenceNo, setReferenceNo] = useState('')
  const [proof, setProof] = useState<File | null>(null)
  const [proofError, setProofError] = useState<string | null>(null)
  const { user } = useAuth()
  const location = useLocation()
  const navigate = useNavigate()
  const toast = useToast()
  const queryClient = useQueryClient()
  const {
    formState: { errors, isSubmitting },
    handleSubmit,
    register,
    setValue,
    watch,
  } = useForm<RentalValues>({
    resolver: zodResolver(rentalSchema),
    defaultValues: { items: [], durationDays: 1 },
  })
  const equipmentQuery = useQuery({
    queryKey: ['equipment'],
    queryFn: () => getEquipment(),
  })
  const paymentConfigQuery = useQuery({
    queryKey: ['payment-config'],
    queryFn: getPaymentConfig,
  })
  const cartItems = watch('items')
  const selectedIds = cartItems.map((item) => item.equipmentId)
  const durationDays = watch('durationDays')
  const equipment = equipmentQuery.data?.items ?? []
  const visibleEquipment = filterAndSortEquipment(equipment, search, availableOnly)
  const selectedEquipment = equipment.filter((item) => selectedIds.includes(item.id))
  const total = selectedEquipment.reduce((sum, item) => (
    sum + Number(item.rental_price) * (cartItems.find((cartItem) => cartItem.equipmentId === item.id)?.quantity ?? 0)
  ), 0) * (Number(durationDays) || 1)
  const configuredPaymentMethods = (['gcash', 'maya', 'bank_transfer'] as const)
    .filter((method) => paymentConfigQuery.data?.methods[method]?.configured)
  const selectedInstructions = paymentMethod === 'counter' || paymentMethod === 'demo'
    ? undefined
    : paymentConfigQuery.data?.methods[paymentMethod]

  useEffect(() => {
    if (
      paymentMethod !== 'counter'
      && paymentMethod !== 'demo'
      && !selectedInstructions?.configured
      && configuredPaymentMethods.length > 0
    ) {
      setPaymentMethod(configuredPaymentMethods[0])
    } else if (
      configuredPaymentMethods.length === 0
      && !paymentConfigQuery.data?.allow_counter_payment
      && paymentConfigQuery.data?.demo_mode
      && paymentMethod !== 'demo'
    ) {
      setPaymentMethod('demo')
    }
  }, [
    configuredPaymentMethods,
    paymentConfigQuery.data?.allow_counter_payment,
    paymentConfigQuery.data?.demo_mode,
    paymentMethod,
    selectedInstructions?.configured,
  ])

  useEffect(() => {
    const rentalDraft = (location.state as {
      rentalDraft?: {
        items?: RentalValues['items']
        equipmentIds?: number[]
        durationDays?: number
      }
    } | null)?.rentalDraft
    if (!rentalDraft) return

    if (rentalDraft.items) {
      setValue('items', rentalDraft.items)
    } else if (rentalDraft.equipmentIds) {
      setValue('items', rentalDraft.equipmentIds.map((equipmentId) => ({ equipmentId, quantity: 1 })))
    }
    if (rentalDraft.durationDays) setValue('durationDays', rentalDraft.durationDays)
    navigate(location.pathname, { replace: true, state: null })
  }, [location.pathname, location.state, navigate, setValue])

  const rentalMutation = useMutation({
    mutationFn: createRental,
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['rentals'] }),
        queryClient.invalidateQueries({ queryKey: ['equipment'] }),
      ])
      toast.success('Your equipment request is in. You can follow it in My Bookings.')
      navigate('/bookings')
    },
    onError: (error: unknown) => {
      setCheckoutError(getApiErrorMessage(error, 'Some gear may no longer be available. Review your selection and try again.'))
      void queryClient.invalidateQueries({ queryKey: ['equipment'] })
    },
  })

  function toggleItem(item: Equipment) {
    if (!item.is_available && !selectedIds.includes(item.id)) return

    const next = selectedIds.includes(item.id)
      ? cartItems.filter((cartItem) => cartItem.equipmentId !== item.id)
      : [...cartItems, {
        equipmentId: item.id,
        quantity: clampEquipmentQuantity(draftQuantities[item.id] ?? 1, item.quantity_available),
      }]
    setValue('items', next, { shouldValidate: true })
    setCheckoutError(null)
  }

  function setItemQuantity(item: Equipment, quantity: number) {
    const nextQuantity = clampEquipmentQuantity(quantity, item.quantity_available)
    if (selectedIds.includes(item.id)) {
      setValue('items', cartItems.map((cartItem) => (
        cartItem.equipmentId === item.id ? { ...cartItem, quantity: nextQuantity } : cartItem
      )), { shouldValidate: true })
    } else {
      setDraftQuantities((current) => ({ ...current, [item.id]: nextQuantity }))
    }
  }

  async function submitRental(values: RentalValues) {
    setCheckoutError(null)
    if (!user) {
      navigate('/login', {
        state: {
          from: location,
          rentalDraft: { items: values.items, durationDays: values.durationDays },
        },
      })
      return
    }

    if (user.role !== 'customer') {
      setCheckoutError('Equipment rentals are available to customer accounts. Sign out and choose a customer account.')
      return
    }
    if (paymentMethod === 'demo' && !paymentConfigQuery.data?.demo_mode) {
      setCheckoutError('Demo payment is disabled for this environment.')
      return
    }
    if (paymentMethod !== 'counter' && paymentMethod !== 'demo' && !selectedInstructions?.configured) {
      setCheckoutError('Online payment is unavailable until the shop configures its payment account. Please contact the shop before sending money.')
      return
    }
    if (paymentMethod !== 'counter' && paymentMethod !== 'demo' && !referenceNo.trim()) {
      setCheckoutError('Enter the payment reference number.')
      return
    }

    rentalMutation.mutate({
      items: values.items.map((item) => ({
        equipment_id: item.equipmentId,
        quantity: item.quantity,
      })),
      due_at: new Date(Date.now() + values.durationDays * 86400000).toISOString(),
      payment_method: paymentMethod,
      reference_no: paymentMethod === 'counter' || paymentMethod === 'demo' ? undefined : referenceNo.trim(),
      proof: paymentMethod === 'counter' || paymentMethod === 'demo' ? null : proof,
    })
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

  function statusFor(item: Equipment): CustomerEquipmentStatus {
    return customerEquipmentStatus(item.quantity_available, item.low_stock_threshold)
  }

  function renderEquipment(items: Equipment[]) {
    if (equipmentQuery.isLoading) {
      return (
        <div aria-busy="true" className="equipment-grid">
          {Array.from({ length: 4 }, (_, index) => (
            <div className="equipment-card" key={index}>
              <div className="equipment-image equipment-image--card equipment-image--loading">
                <Skeleton height="100%" />
              </div>
              <Skeleton height="1rem" width="70%" />
              <Skeleton height="1rem" width="42%" />
            </div>
          ))}
        </div>
      )
    }

    if (equipmentQuery.isError) {
      return <QueryError error={equipmentQuery.error} onRetry={() => void equipmentQuery.refetch()} />
    }

    if (items.length === 0) {
      return <EmptyState description="Try another category or check back when more gear is added." title="No gear in this category" />
    }

    return (
      <div className="equipment-grid">
        {items.map((item) => {
          const selected = selectedIds.includes(item.id)
          const status = statusFor(item)
          const canSelect = item.quantity_available > 0
          const quantity = selected
            ? (cartItems.find((cartItem) => cartItem.equipmentId === item.id)?.quantity ?? 1)
            : (draftQuantities[item.id] ?? 1)
          const availabilityPercent = item.quantity_total > 0
            ? Math.round((item.quantity_available / item.quantity_total) * 100)
            : 0

          return (
            <article className={`equipment-card ${selected ? 'is-selected' : ''}`} key={item.id}>
              <EquipmentImage category={item.category} imageUrl={item.image_url} name={item.name} variant="card" />
              <div className="equipment-card-content">
                <div className="equipment-card-heading">
                  <h3>{item.name}</h3>
                  <StatusChip status={status} />
                </div>
                <p className="equipment-stock-count">{item.quantity_available} of {item.quantity_total} available</p>
                <div
                  aria-label={`${item.quantity_available} of ${item.quantity_total} ${item.name} available`}
                  aria-valuemax={item.quantity_total}
                  aria-valuemin={0}
                  aria-valuenow={item.quantity_available}
                  className={`equipment-stock-bar equipment-stock-bar--${status}`}
                  role="progressbar"
                >
                  <span style={{ width: `${availabilityPercent}%` }} />
                </div>
                <strong className="equipment-card-price">{formatCurrency(item.rental_price)} <small>/ day</small></strong>
                {canSelect ? (
                  <div aria-label={`Quantity of ${item.name}`} className="equipment-quantity-stepper">
                    <Button
                      aria-label={`Decrease quantity of ${item.name}`}
                      disabled={quantity <= 1}
                      onClick={() => setItemQuantity(item, quantity - 1)}
                      type="button"
                      variant="outline"
                    >
                      <Minus aria-hidden="true" size={16} />
                    </Button>
                    <span aria-live="polite">{quantity}</span>
                    <Button
                      aria-label={`Increase quantity of ${item.name}`}
                      disabled={quantity >= item.quantity_available}
                      onClick={() => setItemQuantity(item, quantity + 1)}
                      type="button"
                      variant="outline"
                    >
                      <Plus aria-hidden="true" size={16} />
                    </Button>
                  </div>
                ) : null}
                <Button
                  className="equipment-select-button"
                  disabled={!canSelect}
                  leadingIcon={selected ? <Check aria-hidden="true" size={16} /> : <ShoppingBag aria-hidden="true" size={16} />}
                  onClick={() => toggleItem(item)}
                  variant={selected ? 'secondary' : 'outline'}
                >
                  {selected ? 'Added to rental' : canSelect ? 'Add to rental' : 'Out of stock'}
                </Button>
              </div>
            </article>
          )
        })}
      </div>
    )
  }

  const tabItems: TabItem[] = categories.map((category) => ({
    id: `equipment-${category.id}`,
    label: `${category.label} (${category.id === 'all'
      ? visibleEquipment.length
      : visibleEquipment.filter((item) => item.category === category.id).length})`,
    content: renderEquipment(category.id === 'all'
      ? visibleEquipment
      : visibleEquipment.filter((item) => item.category === category.id)),
  }))

  return (
    <div className="page-section customer-page">
      <div className="page-title-block">
        <p className="eyebrow">Good gear, ready to go</p>
        <h1>Rent equipment</h1>
        <p>Choose your gear, pick a duration, and head out on the water. No activity booking required.</p>
      </div>
      <div className="equipment-filter-bar">
        <Input
          label="Search equipment"
          onChange={(event) => setSearch(event.target.value)}
          placeholder="Search gear"
          type="search"
          value={search}
        />
        <label className="equipment-available-toggle">
          <input
            checked={availableOnly}
            onChange={(event) => setAvailableOnly(event.target.checked)}
            type="checkbox"
          />
          <span>Available only</span>
        </label>
      </div>
      {equipmentQuery.isError && equipment.length === 0 ? (
        <QueryError error={equipmentQuery.error} onRetry={() => void equipmentQuery.refetch()} />
      ) : (
        <>
          <Tabs items={tabItems} label="Equipment categories" />
          <form className="rental-cart-layout" noValidate onSubmit={handleSubmit(submitRental)}>
            <section aria-labelledby="rental-cart-title" className="rental-cart-card">
              <div className="rental-cart-heading">
                <span aria-hidden="true" className="rental-cart-icon"><ShoppingBag size={21} /></span>
                <div>
                  <h2 id="rental-cart-title">Your rental</h2>
                  <p>Choose duration and review your gear.</p>
                </div>
              </div>
              <Select
                label="Rental duration"
                options={[1, 2, 3, 5, 7, 14, 30].map((days) => ({
                  label: `${days} ${days === 1 ? 'day' : 'days'}`,
                  value: String(days),
                }))}
                {...register('durationDays', { valueAsNumber: true })}
              />
              <Select
                label="Payment method"
                disabled={paymentConfigQuery.isLoading || paymentConfigQuery.isError}
                onChange={(event) => setPaymentMethod(event.target.value as OnlinePaymentMethod | 'counter')}
                options={[
                  ...configuredPaymentMethods.map((method) => ({
                    label: paymentConfigQuery.data?.methods[method].label ?? method,
                    value: method,
                  })),
                  ...(paymentConfigQuery.data?.allow_counter_payment
                    ? [{ label: 'Pay at the counter', value: 'counter' }]
                    : []),
                  ...(paymentConfigQuery.data?.demo_mode
                    ? [{ label: 'Demo payment (no real money sent)', value: 'demo' }]
                    : []),
                  ...(configuredPaymentMethods.length === 0
                    && !paymentConfigQuery.data?.allow_counter_payment
                    && !paymentConfigQuery.data?.demo_mode
                    ? [{ label: 'No payment methods configured', value: 'gcash', disabled: true }]
                    : []),
                ]}
                value={paymentMethod}
              />
              {paymentMethod === 'demo' && paymentConfigQuery.data?.demo_mode ? (
                <PaymentInstructionsPanel amount={formatCurrency(total)} demo />
              ) : paymentMethod !== 'counter' && selectedInstructions?.configured ? (
                <>
                  <PaymentInstructionsPanel amount={formatCurrency(total)} instruction={selectedInstructions} />
                  <Input
                    hint="Use 6–100 letters/numbers or hyphens from your payment receipt."
                    label="Transaction reference number"
                    maxLength={100}
                    onChange={(event) => setReferenceNo(event.target.value)}
                    placeholder="e.g. 123456789012"
                    required
                    value={referenceNo}
                  />
                  <div className="field">
                    <label className="field-label" htmlFor="rental-payment-proof">Proof of payment (optional)</label>
                    <input
                      accept="image/jpeg,image/png,image/webp"
                      aria-describedby="rental-payment-proof-hint"
                      aria-invalid={Boolean(proofError)}
                      className="field-control payment-proof-control"
                      id="rental-payment-proof"
                      onChange={(event) => selectPaymentProof(event.target.files?.[0])}
                      type="file"
                    />
                    <p className={proofError ? 'field-message field-error' : 'field-message'} id="rental-payment-proof-hint">
                      {proofError ?? (proof ? `Selected: ${proof.name}` : 'Upload a JPG, PNG, or WebP image up to 2 MB.')}
                    </p>
                  </div>
                </>
              ) : paymentMethod === 'counter' ? (
                <p className="form-alert" role="note">Pay at the counter before equipment is released.</p>
              ) : paymentConfigQuery.isLoading ? (
                <div className="payment-instructions" role="status">Loading payment options…</div>
              ) : paymentConfigQuery.isError ? (
                <p className="form-alert" role="alert">Payment options could not be loaded. Please try again.</p>
              ) : (
                <p className="form-alert" role="alert">Payment instructions are unavailable for this method.</p>
              )}
              {selectedEquipment.length === 0 ? (
                <EmptyState description="Add available gear to see your running total." title="Your rental is empty" />
              ) : (
                <ul className="rental-cart-items">
                  {selectedEquipment.map((item) => {
                    const quantity = cartItems.find((cartItem) => cartItem.equipmentId === item.id)?.quantity ?? 0

                    return (
                    <li key={item.id}>
                      <div className="rental-cart-item-main">
                        <EquipmentImage category={item.category} imageUrl={item.image_url} name={item.name} variant="cart" />
                        <span>{item.name} x{quantity}<small>{formatCurrency(item.rental_price)} per day</small></span>
                      </div>
                      <div className="equipment-quantity-stepper">
                        <Button aria-label={`Remove one ${item.name}`} disabled={quantity <= 1} onClick={() => setItemQuantity(item, quantity - 1)} type="button" variant="outline"><Minus aria-hidden="true" size={15} /></Button>
                        <span>{quantity}</span>
                        <Button aria-label={`Add one ${item.name}`} disabled={quantity >= item.quantity_available} onClick={() => setItemQuantity(item, quantity + 1)} type="button" variant="outline"><Plus aria-hidden="true" size={15} /></Button>
                      </div>
                      <button
                        aria-label={`Remove ${item.name}`}
                        className="icon-button"
                        onClick={() => toggleItem(item)}
                        type="button"
                      >
                        <Trash2 aria-hidden="true" size={17} />
                      </button>
                    </li>
                    )
                  })}
                </ul>
              )}
              {errors.items ? <p className="field-message field-error" role="alert">{errors.items.message}</p> : null}
              {checkoutError ? <p className="form-alert" role="alert">{checkoutError}</p> : null}
              <div className="rental-cart-total">
                <span>Estimated total</span>
                <strong>{formatCurrency(total)}</strong>
              </div>
              <p className="rental-cart-note">Per-day pricing is rounded up, with a one-day minimum. Final total is confirmed by the API.</p>
              <Button
                className="rental-checkout-button"
                disabled={
                  selectedEquipment.length === 0
                  || (paymentMethod !== 'counter' && paymentMethod !== 'demo' && (!selectedInstructions?.configured || paymentConfigQuery.isLoading || paymentConfigQuery.isError))
                  || (paymentMethod === 'demo' && !paymentConfigQuery.data?.demo_mode)
                }
                isLoading={isSubmitting || rentalMutation.isPending}
                type="submit"
              >
                Request rental <ShoppingBag aria-hidden="true" size={17} />
              </Button>
            </section>
          </form>
        </>
      )}
    </div>
  )
}
