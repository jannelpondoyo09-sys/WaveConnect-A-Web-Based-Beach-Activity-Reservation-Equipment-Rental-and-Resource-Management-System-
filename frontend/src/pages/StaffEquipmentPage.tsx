import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, Minus, PackageCheck, PackagePlus, Pencil, Plus, UserRound, Wrench } from 'lucide-react'
import { useCallback, useEffect, useMemo, useState } from 'react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import type { Equipment } from '../api/customer'
import { addEquipmentStock, createAdminEquipment, updateAdminEquipment } from '../api/admin'
import { getApiErrorMessage, getDuplicateEquipmentId } from '../api/errors'
import {
  createStaffRental,
  getAllEquipment,
  getStaffCustomers,
  repairEquipment,
  type StaffCustomer,
} from '../api/staff'
import { Button } from '../components/Button'
import { EquipmentEditorForm } from '../components/EquipmentEditorForm'
import { EquipmentImage } from '../components/EquipmentImage'
import { EquipmentStockDialog } from '../components/EquipmentStockDialog'
import { Input, Select } from '../components/FormFields'
import { Modal } from '../components/Overlay'
import { QueryError } from '../components/QueryError'
import { RentalOperationsPanel } from '../components/RentalOperationsPanel'
import { StaffPageHeader } from '../components/StaffPageHeader'
import { StatusChip } from '../components/StatusChip'
import { Table, type TableColumn } from '../components/Table'
import { useToast } from '../components/Toast'
import { formatCurrency, formatType } from '../lib/format'

const checkoutSchema = z.object({
  due_at: z.string().min(1, 'Choose when this rental is due.').refine(
    (value) => !Number.isNaN(new Date(value).getTime()),
    'Choose a valid due date and time.',
  ),
  customer_name: z.string().trim(),
  phone: z.string().trim(),
})

type CheckoutValues = z.infer<typeof checkoutSchema>

function localDateTimeAfter(hours: number) {
  const date = new Date(Date.now() + hours * 60 * 60 * 1000)
  const pad = (value: number) => String(value).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

export function StaffEquipmentPage() {
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [selectedQuantities, setSelectedQuantities] = useState<Record<number, number>>({})
  const [checkoutOpen, setCheckoutOpen] = useState(false)
  const [editorOpen, setEditorOpen] = useState(false)
  const [editing, setEditing] = useState<Equipment | null>(null)
  const [stockTarget, setStockTarget] = useState<Equipment | null>(null)
  const [stockMode, setStockMode] = useState<'add' | 'duplicate'>('add')
  const [stockQuantity, setStockQuantity] = useState(1)
  const [repairTarget, setRepairTarget] = useState<Equipment | null>(null)
  const [repairSource, setRepairSource] = useState<'damaged' | 'under_maintenance'>('damaged')
  const [repairQuantity, setRepairQuantity] = useState('1')
  const [markAsPaid, setMarkAsPaid] = useState(false)
  const [paymentMethod, setPaymentMethod] = useState<'cash' | 'gcash' | 'maya' | 'bank_transfer' | 'other'>('cash')
  const [amountReceived, setAmountReceived] = useState('')
  const [referenceNo, setReferenceNo] = useState('')
  const [proof, setProof] = useState<File | null>(null)
  const [proofError, setProofError] = useState<string | null>(null)
  const [customerMode, setCustomerMode] = useState<'walk-in' | 'existing'>('walk-in')
  const [customerSearch, setCustomerSearch] = useState('')
  const [selectedCustomer, setSelectedCustomer] = useState<StaffCustomer | null>(null)
  const toast = useToast()
  const queryClient = useQueryClient()
  const selectedIds = Object.keys(selectedQuantities).map(Number)
  const selectedQuantityTotal = Object.values(selectedQuantities).reduce((total, quantity) => total + quantity, 0)
  const equipmentQuery = useQuery({
    queryKey: ['staff-equipment'],
    queryFn: getAllEquipment,
    refetchInterval: checkoutOpen || Boolean(repairTarget) ? false : 15000,
  })
  const customersQuery = useQuery({
    queryKey: ['staff-customers', customerSearch.trim()],
    queryFn: () => getStaffCustomers(customerSearch.trim()),
    enabled: customerMode === 'existing' && customerSearch.trim().length >= 2 && !selectedCustomer,
  })
  const checkoutForm = useForm<CheckoutValues>({
    resolver: zodResolver(checkoutSchema),
    defaultValues: { due_at: localDateTimeAfter(4), customer_name: '', phone: '' },
  })
  const refreshInventory = useCallback(async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['staff-equipment'] }),
      queryClient.invalidateQueries({ queryKey: ['admin-equipment'] }),
      queryClient.invalidateQueries({ queryKey: ['staff-rentals'] }),
      queryClient.invalidateQueries({ queryKey: ['staff-requested-rentals'] }),
      queryClient.invalidateQueries({ queryKey: ['rentals'] }),
      queryClient.invalidateQueries({ queryKey: ['staff-dashboard-stats'] }),
      queryClient.invalidateQueries({ queryKey: ['equipment'] }),
    ])
  }, [queryClient])

  const checkoutMutation = useMutation({
    mutationFn: (values: CheckoutValues) => createStaffRental({
      items: selectedIds.map((equipment_id) => ({
        equipment_id,
        quantity: selectedQuantities[equipment_id],
      })),
      due_at: new Date(values.due_at).toISOString(),
      ...(markAsPaid ? {
        mark_as_paid: true,
        payment_method: paymentMethod,
        amount_received: amountReceived,
        ...(paymentMethod !== 'cash' && paymentMethod !== 'other'
          ? { reference_no: referenceNo.trim(), proof }
          : {}),
      } : {}),
      ...(customerMode === 'existing' && selectedCustomer
        ? { customer_id: selectedCustomer.id }
        : { customer_name: values.customer_name, phone: values.phone }),
    }),
    onSuccess: async () => {
      await refreshInventory()
      setCheckoutOpen(false)
      setSelectedQuantities({})
      setSelectedCustomer(null)
      setCustomerSearch('')
      setMarkAsPaid(false)
      setAmountReceived('')
      setReferenceNo('')
      setProof(null)
      setProofError(null)
      checkoutForm.reset({ due_at: localDateTimeAfter(4), customer_name: '', phone: '' })
      toast.success(markAsPaid ? 'Equipment checked out and payment recorded.' : 'Equipment checked out.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not check out the selected equipment.')),
  })
  const repairMutation = useMutation({
    mutationFn: ({ equipmentId, source, quantity }: {
      equipmentId: number
      source: 'damaged' | 'under_maintenance'
      quantity: number
    }) => repairEquipment(equipmentId, { source, quantity }),
    onSuccess: async () => {
      await refreshInventory()
      setRepairTarget(null)
      setRepairQuantity('1')
      toast.success('Repaired equipment is available for rental.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not repair this equipment quantity.')),
  })
  const equipment = equipmentQuery.data ?? []
  const saveMutation = useMutation({
    mutationFn: (data: FormData) => editing
      ? updateAdminEquipment(editing.id, data)
      : createAdminEquipment(data),
    onSuccess: async () => {
      await refreshInventory()
      setEditorOpen(false)
      setEditing(null)
      toast.success(editing ? 'Equipment updated.' : 'Equipment added.')
    },
    onError: (error: unknown, data: FormData) => {
      const duplicateId = editing ? null : getDuplicateEquipmentId(error)
      const duplicate = duplicateId === null
        ? null
        : equipment.find((item) => item.id === duplicateId) ?? null
      if (duplicate) {
        setStockTarget(duplicate)
        setStockMode('duplicate')
        setStockQuantity(Number(data.get('quantity_total')) || 1)
        return
      }

      toast.error(getApiErrorMessage(error, 'Could not save this equipment.'))
    },
  })
  const stockMutation = useMutation({
    mutationFn: ({ equipmentId, quantity }: { equipmentId: number; quantity: number }) => (
      addEquipmentStock(equipmentId, quantity)
    ),
    onSuccess: async () => {
      await refreshInventory()
      setStockTarget(null)
      if (stockMode === 'duplicate') closeEditor()
      toast.success(stockMode === 'duplicate' ? 'Existing equipment quantity updated.' : 'Equipment stock added.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not add equipment stock.')),
  })
  const filteredEquipment = useMemo(() => equipment
    .filter((item) => item.name.toLowerCase().includes(search.trim().toLowerCase()))
    .sort((left, right) => left.name.localeCompare(right.name)), [equipment, search])
  const pageSize = 12
  const visibleEquipment = filteredEquipment.slice((page - 1) * pageSize, page * pageSize)
  const checkoutDueAt = checkoutForm.watch('due_at')
  const checkoutDueTimestamp = new Date(checkoutDueAt).getTime()
  const checkoutDays = Number.isFinite(checkoutDueTimestamp)
    ? Math.max(1, Math.ceil((checkoutDueTimestamp - Date.now()) / 86400000))
    : 1
  const checkoutTotal = selectedIds.reduce((total, id) => {
    const item = equipment.find((candidate) => candidate.id === id)
    return total + (item ? Number(item.rental_price) * selectedQuantities[id] * checkoutDays : 0)
  }, 0)
  const checkoutTotalText = checkoutTotal.toFixed(2)

  useEffect(() => setPage(1), [search])

  function closeCheckout() {
    setCheckoutOpen(false)
    setSelectedCustomer(null)
    setCustomerSearch('')
    setCustomerMode('walk-in')
  }

  function paymentAmountInvalid(total: string) {
    const received = Number(amountReceived)
    const required = Number(total)
    return !Number.isFinite(received)
      || received < required
      || (paymentMethod !== 'cash' && received !== required)
  }

  function cashChange(total: string) {
    return Math.max(0, Number(amountReceived || 0) - Number(total))
  }

  function openStaffCheckout() {
    const dueAt = localDateTimeAfter(4)
    const days = Math.max(1, Math.ceil((new Date(dueAt).getTime() - Date.now()) / 86400000))
    const total = selectedIds.reduce((sum, id) => {
      const item = equipment.find((candidate) => candidate.id === id)
      return sum + (item ? Number(item.rental_price) * selectedQuantities[id] * days : 0)
    }, 0)

    checkoutForm.reset({ due_at: dueAt, customer_name: '', phone: '' })
    setMarkAsPaid(false)
    setPaymentMethod('cash')
    setAmountReceived(total.toFixed(2))
    setCheckoutOpen(true)
  }

  function openEditor(item?: Equipment) {
    saveMutation.reset()
    setEditing(item ?? null)
    setEditorOpen(true)
  }

  function closeEditor() {
    setEditorOpen(false)
    setEditing(null)
  }

  function submitCheckout(values: CheckoutValues) {
    if (customerMode === 'walk-in') {
      if (!values.customer_name.trim()) {
        checkoutForm.setError('customer_name', { message: 'Enter the customer’s name.' })
        return
      }
      if (values.customer_name.trim().length < 2) {
        checkoutForm.setError('customer_name', { message: 'Enter the customer’s name.' })
        return
      }
      if (values.phone.trim().length < 7) {
        checkoutForm.setError('phone', { message: 'Enter a valid contact number.' })
        return
      }
    }

    if (markAsPaid && paymentAmountInvalid(checkoutTotalText)) {
      toast.error(paymentMethod === 'cash'
        ? 'The amount received must cover the rental total.'
        : 'Enter the exact rental total for GCash or other payment.')
      return
    }

    checkoutMutation.mutate(values)
  }

  function toggleEquipment(item: Equipment) {
    if (!item.is_available && !selectedQuantities[item.id]) return
    setSelectedQuantities((quantities) => {
      if (quantities[item.id]) {
        const next = { ...quantities }
        delete next[item.id]
        return next
      }
      return { ...quantities, [item.id]: 1 }
    })
  }

  function setEquipmentQuantity(item: Equipment, quantity: number) {
    setSelectedQuantities((quantities) => ({
      ...quantities,
      [item.id]: Math.max(1, Math.min(item.quantity_available, quantity)),
    }))
  }

  function submitRepair() {
    if (!repairTarget) return
    const quantity = Number(repairQuantity)
    const availableForRepair = repairSource === 'damaged'
      ? repairTarget.quantity_damaged
      : repairTarget.quantity_maintenance
    if (!Number.isInteger(quantity) || quantity < 1 || quantity > availableForRepair) {
      toast.error(`Enter a whole number from 1 to ${availableForRepair}.`)
      return
    }

    repairMutation.mutate({ equipmentId: repairTarget.id, source: repairSource, quantity })
  }

  const columns: TableColumn<Equipment>[] = [
    {
      header: 'Equipment',
      render: (item) => (
        <div className="equipment-table-item">
          <EquipmentImage category={item.category} imageUrl={item.image_url} name={item.name} variant="thumbnail" />
          <div className="staff-table-customer">
            <strong>{item.name}</strong>
            <small>{formatType(item.category)}</small>
          </div>
        </div>
      ),
    },
    { header: 'Total', render: (item) => item.quantity_total },
    { header: 'Available', render: (item) => item.quantity_available },
    { header: 'Rented', render: (item) => item.quantity_rented },
    { header: 'Damaged', render: (item) => item.quantity_damaged },
    { header: 'Maintenance', render: (item) => item.quantity_maintenance },
    { header: 'Stock status', render: (item) => <StatusChip status={item.stock_status} /> },
    {
      header: 'Action',
      render: (item) => (
        <div className="staff-equipment-actions">
          <Button
            aria-label={`Edit ${item.name}`}
            leadingIcon={<Pencil aria-hidden="true" size={15} />}
            onClick={() => openEditor(item)}
            variant="outline"
          >
            Edit
          </Button>
          <Button
            aria-label={`Add stock to ${item.name}`}
            leadingIcon={<PackagePlus aria-hidden="true" size={15} />}
            onClick={() => {
              setStockMode('add')
              setStockQuantity(1)
              setStockTarget(item)
            }}
            variant="outline"
          >
            Add stock
          </Button>
          <Button
            className="staff-row-action"
            disabled={!item.is_available}
            leadingIcon={selectedQuantities[item.id] ? <Check aria-hidden="true" size={15} /> : <PackageCheck aria-hidden="true" size={15} />}
            onClick={() => toggleEquipment(item)}
            variant={selectedQuantities[item.id] ? 'secondary' : 'outline'}
          >
            {selectedQuantities[item.id] ? `Selected x${selectedQuantities[item.id]}` : item.is_available ? 'Add' : 'Unavailable'}
          </Button>
          {selectedQuantities[item.id] ? (
            <div className="equipment-quantity-stepper">
              <Button aria-label={`Remove one ${item.name}`} disabled={selectedQuantities[item.id] <= 1} onClick={() => setEquipmentQuantity(item, selectedQuantities[item.id] - 1)} type="button" variant="outline"><Minus aria-hidden="true" size={15} /></Button>
              <span>{selectedQuantities[item.id]}</span>
              <Button aria-label={`Add one ${item.name}`} disabled={selectedQuantities[item.id] >= item.quantity_available} onClick={() => setEquipmentQuantity(item, selectedQuantities[item.id] + 1)} type="button" variant="outline"><Plus aria-hidden="true" size={15} /></Button>
            </div>
          ) : null}
          {item.quantity_damaged + item.quantity_maintenance > 0 ? (
            <Button
              aria-label={`Repair ${item.name}`}
              leadingIcon={<Wrench aria-hidden="true" size={15} />}
              onClick={() => {
                setRepairTarget(item)
                setRepairSource(item.quantity_damaged > 0 ? 'damaged' : 'under_maintenance')
                setRepairQuantity('1')
              }}
              variant="outline"
            >
              Repair
            </Button>
          ) : null}
        </div>
      ),
    },
  ]

  return (
    <div className="staff-page">
      <StaffPageHeader
        actions={(
          <div className="staff-equipment-header-actions">
            <Button leadingIcon={<Plus aria-hidden="true" size={17} />} onClick={() => openEditor()}>Add equipment</Button>
            {selectedIds.length ? (
              <Button
                leadingIcon={<PackageCheck aria-hidden="true" size={17} />}
                onClick={openStaffCheckout}
              >
                Check out {selectedQuantityTotal} {selectedQuantityTotal === 1 ? 'unit' : 'units'}
              </Button>
            ) : null}
          </div>
        )}
        description="Find equipment, record checkouts, and process returns."
        title="Equipment checkout & returns"
      />
      <section aria-label="Search equipment" className="staff-inventory-toolbar">
        <Input
          label="Search equipment"
          onChange={(event) => setSearch(event.target.value)}
          placeholder="Search equipment name"
          value={search}
        />
        <p>{filteredEquipment.length} items in inventory</p>
      </section>
      {equipmentQuery.isError ? (
        <QueryError error={equipmentQuery.error} onRetry={() => void equipmentQuery.refetch()} title="Equipment could not be loaded." />
      ) : (
        <div className="staff-table-card">
          <Table
            caption="Equipment inventory"
            columns={columns}
            emptyDescription="Try a different equipment name."
            emptyTitle="No equipment matches"
            isLoading={equipmentQuery.isLoading}
            rowKey={(item) => item.id}
            rows={visibleEquipment}
          />
        </div>
      )}
      {!equipmentQuery.isLoading && !equipmentQuery.isError && filteredEquipment.length > pageSize ? (
        <nav aria-label="Equipment pages" className="staff-pagination">
          <p>Showing {(page - 1) * pageSize + 1}–{Math.min(page * pageSize, filteredEquipment.length)} of {filteredEquipment.length}</p>
          <div>
            <Button disabled={page <= 1} onClick={() => setPage((current) => Math.max(1, current - 1))} variant="outline">Previous</Button>
            <span>Page {page} of {Math.ceil(filteredEquipment.length / pageSize)}</span>
            <Button disabled={page >= Math.ceil(filteredEquipment.length / pageSize)} onClick={() => setPage((current) => current + 1)} variant="outline">Next</Button>
          </div>
        </nav>
      ) : null}

      <RentalOperationsPanel pausePolling={checkoutOpen || editorOpen || Boolean(repairTarget)} />

      <Modal isOpen={editorOpen} onClose={closeEditor} title={editing ? 'Edit equipment' : 'Add equipment'}>
        <EquipmentEditorForm
          equipment={editing}
          errorMessage={saveMutation.isError
            ? getApiErrorMessage(saveMutation.error, 'Could not save this equipment.')
            : null}
          isPending={saveMutation.isPending}
          key={editing?.id ?? 'new'}
          onCancel={closeEditor}
          onSubmit={(data) => saveMutation.mutate(data)}
        />
      </Modal>
      <EquipmentStockDialog
        description={stockMode === 'duplicate'
          ? 'This equipment already exists. Add quantity to it?'
          : undefined}
        equipment={stockTarget}
        initialQuantity={stockQuantity}
        isPending={stockMutation.isPending}
        onCancel={() => setStockTarget(null)}
        onConfirm={(quantity) => {
          if (stockTarget) stockMutation.mutate({ equipmentId: stockTarget.id, quantity })
        }}
        submitLabel={stockMode === 'duplicate' ? 'Add quantity' : 'Add stock'}
        title={stockMode === 'duplicate' ? 'Equipment already exists' : 'Add stock'}
      />

      {checkoutOpen ? (
        <Modal isOpen onClose={closeCheckout} title="Check out equipment">
          <form className="staff-form" noValidate onSubmit={checkoutForm.handleSubmit(submitCheckout)}>
            <div className="staff-selected-equipment">
              <strong>Selected equipment</strong>
              <ul>
                {selectedIds.map((id) => equipment.find((item) => item.id === id)).filter((item): item is Equipment => item !== undefined).map((item) => (
                  <li className="staff-selected-equipment-item" key={item.id}>
                    <EquipmentImage category={item.category} imageUrl={item.image_url} name={item.name} variant="thumbnail" />
                    <span>{item.name} x{selectedQuantities[item.id]}</span>
                  </li>
                ))}
              </ul>
              <p className="staff-rental-total">Estimated total: {formatCurrency(checkoutTotalText)}</p>
            </div>
            <Select
              label="Customer type"
              onChange={(event) => {
                setCustomerMode(event.target.value as 'walk-in' | 'existing')
                setSelectedCustomer(null)
                setCustomerSearch('')
              }}
              options={[
                { label: 'Walk-in guest', value: 'walk-in' },
                { label: 'Existing customer', value: 'existing' },
              ]}
              value={customerMode}
            />
            {customerMode === 'walk-in' ? (
              <>
                <Input
                  autoComplete="name"
                  error={checkoutForm.formState.errors.customer_name?.message}
                  label="Customer name"
                  {...checkoutForm.register('customer_name', { required: true })}
                />
                <Input
                  autoComplete="tel"
                  error={checkoutForm.formState.errors.phone?.message}
                  label="Phone number"
                  {...checkoutForm.register('phone', { required: true })}
                />
              </>
            ) : (
              <div className="staff-customer-search">
                {selectedCustomer ? (
                  <div className="staff-selected-customer">
                    <div><strong>{selectedCustomer.name}</strong><small>{selectedCustomer.phone ?? selectedCustomer.email}</small></div>
                    <Button onClick={() => setSelectedCustomer(null)} type="button" variant="ghost">Change</Button>
                  </div>
                ) : (
                  <>
                    <Input
                      label="Find a customer"
                      onChange={(event) => setCustomerSearch(event.target.value)}
                      placeholder="Name, phone, or email (2+ characters)"
                      value={customerSearch}
                    />
                    {customersQuery.isError ? (
                      <QueryError error={customersQuery.error} onRetry={() => void customersQuery.refetch()} title="Customer search failed." />
                    ) : customersQuery.data?.length ? (
                      <ul className="staff-customer-results">
                        {customersQuery.data.map((customer) => (
                          <li key={customer.id}>
                            <button onClick={() => setSelectedCustomer(customer)} type="button">
                              <span><strong>{customer.name}</strong><small>{customer.phone ?? customer.email}</small></span>
                              <UserRound aria-hidden="true" size={17} />
                            </button>
                          </li>
                        ))}
                      </ul>
                    ) : customerSearch.trim().length >= 2 && !customersQuery.isLoading ? (
                      <p className="staff-inline-hint">No customer found. Try a different name or phone.</p>
                    ) : null}
                  </>
                )}
              </div>
            )}
            <Input
              error={checkoutForm.formState.errors.due_at?.message}
              label="Due date and time"
              min={localDateTimeAfter(0)}
              type="datetime-local"
              {...checkoutForm.register('due_at')}
            />
            <div className="staff-payment-section">
              <h3>Payment</h3>
              <label className="staff-payment-toggle">
                <input
                  checked={markAsPaid}
                  onChange={(event) => {
                    setMarkAsPaid(event.target.checked)
                    if (event.target.checked) setAmountReceived(checkoutTotalText)
                  }}
                  type="checkbox"
                />
                <span>Mark as paid at checkout</span>
              </label>
              {markAsPaid ? (
                <>
                  <Select
                    label="Payment method"
                    onChange={(event) => setPaymentMethod(event.target.value as typeof paymentMethod)}
                    options={[
                      { label: 'Cash', value: 'cash' },
                      { label: 'GCash', value: 'gcash' },
                      { label: 'Maya', value: 'maya' },
                      { label: 'Bank transfer', value: 'bank_transfer' },
                      { label: 'Other', value: 'other' },
                    ]}
                    value={paymentMethod}
                  />
                  <Input
                    error={paymentAmountInvalid(checkoutTotalText)
                      ? paymentMethod === 'cash'
                        ? 'Amount received must cover the rental total.'
                        : 'Enter the exact rental total for this payment method.'
                      : undefined}
                    label="Amount received"
                      inputMode="decimal"
                    onChange={(event) => setAmountReceived(event.target.value)}
                      type="text"
                    value={amountReceived}
                  />
                  {paymentMethod === 'cash' ? (
                    <p className="staff-payment-change">Change due: {formatCurrency(cashChange(checkoutTotalText))}</p>
                  ) : null}
                  {['gcash', 'maya', 'bank_transfer'].includes(paymentMethod) ? (
                    <>
                      <Input
                        error={referenceNo.trim() && !/^[A-Za-z0-9][A-Za-z0-9-]{5,99}$/.test(referenceNo.trim())
                          ? 'Use 6–100 letters/numbers or hyphens.'
                          : undefined}
                        label="Transaction reference number"
                        maxLength={100}
                        onChange={(event) => setReferenceNo(event.target.value)}
                        value={referenceNo}
                      />
                      <div className="field">
                        <label className="field-label" htmlFor="staff-checkout-proof">Proof of payment (optional)</label>
                        <input
                          accept="image/jpeg,image/png,image/webp"
                          className="field-control payment-proof-control"
                          id="staff-checkout-proof"
                          onChange={(event) => {
                            const file = event.target.files?.[0]
                            if (file && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                              setProofError('Choose a JPG, PNG, or WebP image.')
                              setProof(null)
                            } else if (file && file.size > 2 * 1024 * 1024) {
                              setProofError('The image must be 2 MB or smaller.')
                              setProof(null)
                            } else {
                              setProofError(null)
                              setProof(file ?? null)
                            }
                          }}
                          type="file"
                        />
                        <p className="field-message">{proofError ?? (proof ? `Selected: ${proof.name}` : 'Upload a JPG, PNG, or WebP image up to 2 MB.')}</p>
                      </div>
                    </>
                  ) : null}
                </>
              ) : null}
            </div>
            <div className="staff-form-actions">
              <Button onClick={closeCheckout} type="button" variant="ghost">Close</Button>
              <Button
                disabled={(customerMode === 'existing' && !selectedCustomer)
                  || (markAsPaid && paymentAmountInvalid(checkoutTotalText))
                  || (markAsPaid && ['gcash', 'maya', 'bank_transfer'].includes(paymentMethod)
                    && !/^[A-Za-z0-9][A-Za-z0-9-]{5,99}$/.test(referenceNo.trim()))
                  || Boolean(proofError)}
                isLoading={checkoutMutation.isPending}
                leadingIcon={<PackageCheck aria-hidden="true" size={16} />}
                type="submit"
              >
                {markAsPaid ? 'Check out & mark as paid' : 'Check out without payment'}
              </Button>
            </div>
          </form>
        </Modal>
      ) : null}
      {repairTarget ? (
        <Modal isOpen onClose={() => setRepairTarget(null)} title={`Repair ${repairTarget.name}`}>
          <form
            className="staff-form"
            noValidate
            onSubmit={(event) => {
              event.preventDefault()
              submitRepair()
            }}
          >
            <Select
              label="Units to repair"
              onChange={(event) => {
                setRepairSource(event.target.value as 'damaged' | 'under_maintenance')
                setRepairQuantity('1')
              }}
              options={[
                ...(repairTarget.quantity_damaged > 0
                  ? [{ label: `Damaged (${repairTarget.quantity_damaged})`, value: 'damaged' }]
                  : []),
                ...(repairTarget.quantity_maintenance > 0
                  ? [{ label: `Under maintenance (${repairTarget.quantity_maintenance})`, value: 'under_maintenance' }]
                  : []),
              ]}
              value={repairSource}
            />
            <Input
              label="Quantity to repair"
              max={repairSource === 'damaged' ? repairTarget.quantity_damaged : repairTarget.quantity_maintenance}
              min="1"
              onChange={(event) => setRepairQuantity(event.target.value)}
              type="number"
              value={repairQuantity}
            />
            <p className="staff-inline-hint">
              Available to repair: {repairSource === 'damaged' ? repairTarget.quantity_damaged : repairTarget.quantity_maintenance}
            </p>
            <div className="staff-form-actions">
              <Button onClick={() => setRepairTarget(null)} type="button" variant="ghost">Cancel</Button>
              <Button isLoading={repairMutation.isPending} leadingIcon={<Wrench aria-hidden="true" size={16} />} type="submit">
                Mark as repaired
              </Button>
            </div>
          </form>
        </Modal>
      ) : null}
    </div>
  )
}
