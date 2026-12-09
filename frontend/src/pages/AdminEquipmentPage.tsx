import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { PackagePlus, Pencil, Plus, Trash2, Wrench } from 'lucide-react'
import { useCallback, useState } from 'react'
import type { Equipment } from '../api/customer'
import { addEquipmentStock, createAdminEquipment, deleteAdminEquipment, getAdminEquipmentPage, updateAdminEquipment } from '../api/admin'
import { repairEquipment } from '../api/staff'
import { getApiErrorMessage, getDuplicateEquipmentId } from '../api/errors'
import { AdminPagination, ConfirmDeleteModal } from '../components/AdminPageTools'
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

export function AdminEquipmentPage() {
  const [page, setPage] = useState(1)
  const [editorOpen, setEditorOpen] = useState(false)
  const [editing, setEditing] = useState<Equipment | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<Equipment | null>(null)
  const [repairTarget, setRepairTarget] = useState<Equipment | null>(null)
  const [stockTarget, setStockTarget] = useState<Equipment | null>(null)
  const [stockMode, setStockMode] = useState<'add' | 'duplicate'>('add')
  const [stockQuantity, setStockQuantity] = useState(1)
  const [repairSource, setRepairSource] = useState<'damaged' | 'under_maintenance'>('damaged')
  const [repairQuantity, setRepairQuantity] = useState('1')
  const queryClient = useQueryClient()
  const toast = useToast()
  const equipmentQuery = useQuery({
    queryKey: ['admin-equipment', page],
    queryFn: () => getAdminEquipmentPage(page),
    refetchInterval: editorOpen || Boolean(deleteTarget) || Boolean(repairTarget) || Boolean(stockTarget) ? false : 30000,
  })
  const closeEditor = useCallback(() => {
    setEditorOpen(false)
    setEditing(null)
  }, [])
  const refresh = useCallback(async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['admin-equipment'] }),
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] }),
      queryClient.invalidateQueries({ queryKey: ['staff-equipment'] }),
      queryClient.invalidateQueries({ queryKey: ['equipment'] }),
    ])
  }, [queryClient])
  const saveMutation = useMutation({
    mutationFn: (data: FormData) => editing
      ? updateAdminEquipment(editing.id, data)
      : createAdminEquipment(data),
    onSuccess: async () => {
      await refresh()
      closeEditor()
      toast.success(editing ? 'Equipment updated.' : 'Equipment added.')
    },
    onError: (error: unknown, data: FormData) => {
      const duplicateId = editing ? null : getDuplicateEquipmentId(error)
      const duplicate = duplicateId === null
        ? null
        : equipmentQuery.data?.items.find((item) => item.id === duplicateId) ?? null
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
      await refresh()
      setStockTarget(null)
      if (stockMode === 'duplicate') closeEditor()
      toast.success(stockMode === 'duplicate' ? 'Existing equipment quantity updated.' : 'Equipment stock added.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not add equipment stock.')),
  })
  const deleteMutation = useMutation({
    mutationFn: deleteAdminEquipment,
    onSuccess: async () => {
      await refresh()
      setDeleteTarget(null)
      toast.success('Equipment deleted.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not delete this equipment.')),
  })
  const closeDelete = useCallback(() => setDeleteTarget(null), [])
  const repairMutation = useMutation({
    mutationFn: ({ equipmentId, source, quantity }: {
      equipmentId: number
      source: 'damaged' | 'under_maintenance'
      quantity: number
    }) => repairEquipment(equipmentId, { source, quantity }),
    onSuccess: async () => {
      await refresh()
      setRepairTarget(null)
      setRepairQuantity('1')
      toast.success('Repaired equipment is available for rental.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not repair this equipment quantity.')),
  })

  function openEditor(item?: Equipment) {
    saveMutation.reset()
    setEditing(item ?? null)
    setEditorOpen(true)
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
            {!item.is_active ? <span className="equipment-inactive-label">Inactive</span> : null}
          </div>
        </div>
      ),
    },
    { header: 'Daily rental', render: (item) => `${formatCurrency(item.rental_price)} / day` },
    { header: 'Total', render: (item) => item.quantity_total },
    { header: 'Available', render: (item) => item.quantity_available },
    { header: 'Rented', render: (item) => item.quantity_rented },
    { header: 'Damaged', render: (item) => item.quantity_damaged },
    { header: 'Maintenance', render: (item) => item.quantity_maintenance },
    { header: 'Stock status', render: (item) => <StatusChip status={item.stock_status} /> },
    {
      header: 'Actions',
      align: 'right',
      render: (item) => (
        <div className="admin-row-actions">
          <Button aria-label={`Edit ${item.name}`} leadingIcon={<Pencil size={15} />} onClick={() => openEditor(item)} variant="outline">Edit</Button>
          <Button
            aria-label={`Add stock to ${item.name}`}
            leadingIcon={<PackagePlus size={15} />}
            onClick={() => {
              setStockMode('add')
              setStockQuantity(1)
              setStockTarget(item)
            }}
            variant="outline"
          >
            Add stock
          </Button>
          {item.quantity_damaged + item.quantity_maintenance > 0 ? (
            <Button
              aria-label={`Repair ${item.name}`}
              leadingIcon={<Wrench size={15} />}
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
          <Button aria-label={`Delete ${item.name}`} leadingIcon={<Trash2 size={15} />} onClick={() => setDeleteTarget(item)} variant="danger">Delete</Button>
        </div>
      ),
    },
  ]

  return (
    <div className="staff-page admin-page">
      <StaffPageHeader description="Maintain inventory, rental pricing, and equipment condition." eyebrow="Admin workspace" title="Equipment" />
      <div className="admin-list-toolbar admin-list-toolbar-end">
        <Button leadingIcon={<Plus size={17} />} onClick={() => openEditor()}>Add equipment</Button>
      </div>
      {equipmentQuery.isError ? (
        <QueryError error={equipmentQuery.error} onRetry={() => void equipmentQuery.refetch()} title="Equipment could not be loaded." />
      ) : (
        <>
          <Table
            caption="Equipment management"
            columns={columns}
            emptyDescription="Add inventory to make it available for rental."
            emptyTitle="No equipment found"
            isLoading={equipmentQuery.isLoading}
            rowKey={(item) => item.id}
            rows={equipmentQuery.data?.items ?? []}
          />
          {!equipmentQuery.isLoading && equipmentQuery.data?.pagination ? (
            <AdminPagination lastPage={equipmentQuery.data.pagination.last_page} onChange={setPage} page={page} />
          ) : null}
        </>
      )}
      <RentalOperationsPanel pausePolling={editorOpen || Boolean(deleteTarget) || Boolean(repairTarget)} />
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
      {repairTarget ? (
        <Modal isOpen onClose={() => setRepairTarget(null)} title={`Repair ${repairTarget.name}`}>
          <form
            className="admin-form"
            noValidate
            onSubmit={(event) => {
              event.preventDefault()
              const quantity = Number(repairQuantity)
              const availableForRepair = repairSource === 'damaged'
                ? repairTarget.quantity_damaged
                : repairTarget.quantity_maintenance
              if (!Number.isInteger(quantity) || quantity < 1 || quantity > availableForRepair) {
                toast.error(`Enter a whole number from 1 to ${availableForRepair}.`)
                return
              }
              repairMutation.mutate({ equipmentId: repairTarget.id, source: repairSource, quantity })
            }}
          >
            <Select
              label="Units to repair"
              onChange={(event) => {
                setRepairSource(event.target.value as 'damaged' | 'under_maintenance')
                setRepairQuantity('1')
              }}
              options={[
                ...(repairTarget.quantity_damaged > 0 ? [{ label: `Damaged (${repairTarget.quantity_damaged})`, value: 'damaged' }] : []),
                ...(repairTarget.quantity_maintenance > 0 ? [{ label: `Under maintenance (${repairTarget.quantity_maintenance})`, value: 'under_maintenance' }] : []),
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
            <div className="admin-modal-actions">
              <Button onClick={() => setRepairTarget(null)} type="button" variant="outline">Cancel</Button>
              <Button isLoading={repairMutation.isPending} leadingIcon={<Wrench size={15} />} type="submit">Mark as repaired</Button>
            </div>
          </form>
        </Modal>
      ) : null}
      <ConfirmDeleteModal
        description={deleteTarget ? `Delete "${deleteTarget.name}"? Equipment with rental history cannot be deleted.` : ''}
        isOpen={Boolean(deleteTarget)}
        isPending={deleteMutation.isPending}
        onClose={closeDelete}
        onConfirm={() => { if (deleteTarget) deleteMutation.mutate(deleteTarget.id) }}
        title="Delete equipment?"
      />
    </div>
  )
}
