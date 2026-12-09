import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Search, Trash2 } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import type { Activity } from '../api/customer'
import { createActivity, deleteActivity, getAdminActivityPage, updateActivity, type ActivityInput } from '../api/admin'
import { getApiErrorMessage } from '../api/errors'
import { AdminPagination, ConfirmDeleteModal } from '../components/AdminPageTools'
import { Button } from '../components/Button'
import { Input, Select, Textarea } from '../components/FormFields'
import { Modal } from '../components/Overlay'
import { QueryError } from '../components/QueryError'
import { StaffPageHeader } from '../components/StaffPageHeader'
import { StatusChip } from '../components/StatusChip'
import { Table, type TableColumn } from '../components/Table'
import { useToast } from '../components/Toast'
import { formatCurrency, formatType } from '../lib/format'

const activityCategories = ['surfing', 'skimboarding', 'snorkeling', 'other'] as const
const formSchema = z.object({
  name: z.string().trim().min(2, 'Enter an activity name.').max(255),
  type: z.enum(activityCategories),
  description: z.string().trim().min(1, 'Add a short description.'),
  price: z.coerce.number().finite().min(0, 'Price must be zero or more.'),
  duration_minutes: z.coerce.number().int().min(1).max(65535),
  max_participants: z.coerce.number().int().min(1).max(65535),
  image_url: z.union([z.string().url('Enter a valid URL.'), z.literal('')]),
  is_active: z.boolean(),
})

type ActivityFormInput = z.input<typeof formSchema>
type ActivityFormValues = z.output<typeof formSchema>

const blankValues: ActivityFormValues = {
  name: '',
  type: 'other',
  description: '',
  price: 0,
  duration_minutes: 60,
  max_participants: 1,
  image_url: '',
  is_active: true,
}

export function AdminActivitiesPage() {
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [editorOpen, setEditorOpen] = useState(false)
  const [editing, setEditing] = useState<Activity | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<Activity | null>(null)
  const queryClient = useQueryClient()
  const toast = useToast()
  const form = useForm<ActivityFormInput, undefined, ActivityFormValues>({
    resolver: zodResolver(formSchema),
    defaultValues: blankValues,
  })
  const resetForm = form.reset
  const activitiesQuery = useQuery({
    queryKey: ['admin-activities', page, search],
    queryFn: () => getAdminActivityPage(page, search),
    refetchInterval: 30000,
  })
  const closeEditor = useCallback(() => {
    setEditorOpen(false)
    setEditing(null)
    resetForm(blankValues)
  }, [resetForm])
  const refresh = useCallback(async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['admin-activities'] }),
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] }),
      queryClient.invalidateQueries({ queryKey: ['admin-schedule-options'] }),
      queryClient.invalidateQueries({ queryKey: ['activities'] }),
    ])
  }, [queryClient])
  const saveMutation = useMutation({
    mutationFn: (values: ActivityFormValues) => {
      const input: ActivityInput = { ...values, image_url: values.image_url || null }
      return editing ? updateActivity(editing.id, input) : createActivity(input)
    },
    onSuccess: async () => {
      await refresh()
      closeEditor()
      toast.success(editing ? 'Activity updated.' : 'Activity created.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not save this activity.')),
  })
  const deleteMutation = useMutation({
    mutationFn: deleteActivity,
    onSuccess: async () => {
      await refresh()
      setDeleteTarget(null)
      toast.success('Activity deleted.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not delete this activity.')),
  })
  const closeDelete = useCallback(() => setDeleteTarget(null), [])

  useEffect(() => setPage(1), [search])

  function openEditor(activity?: Activity) {
    setEditing(activity ?? null)
    form.reset(activity ? {
      name: activity.name,
      type: activityCategories.find((category) => category === activity.type) ?? 'other',
      description: activity.description,
      price: Number(activity.price),
      duration_minutes: activity.duration_minutes,
      max_participants: activity.max_participants,
      image_url: activity.image_url ?? '',
      is_active: activity.is_active,
    } : blankValues)
    setEditorOpen(true)
  }

  const columns: TableColumn<Activity>[] = [
    {
      header: 'Activity',
      render: (activity) => (
        <div className="staff-table-customer">
          <strong>{activity.name}</strong>
          <small>{formatType(activity.type)} · {activity.duration_minutes} min</small>
        </div>
      ),
    },
    { header: 'Price', render: (activity) => formatCurrency(activity.price) },
    { header: 'Booking limit', render: (activity) => `${activity.max_participants} people` },
    { header: 'Status', render: (activity) => <StatusChip status={activity.is_active ? 'active' : 'inactive'} /> },
    {
      header: 'Actions',
      align: 'right',
      render: (activity) => (
        <div className="admin-row-actions">
          <Button aria-label={`Edit ${activity.name}`} leadingIcon={<Pencil size={15} />} onClick={() => openEditor(activity)} variant="outline">Edit</Button>
          <Button aria-label={`Delete ${activity.name}`} leadingIcon={<Trash2 size={15} />} onClick={() => setDeleteTarget(activity)} variant="danger">Delete</Button>
        </div>
      ),
    },
  ]

  return (
    <div className="staff-page admin-page">
      <StaffPageHeader
        description="Create and maintain the activities customers can book."
        eyebrow="Admin workspace"
        title="Activities"
      />
      <div className="admin-list-toolbar">
        <label className="admin-search">
          <Search aria-hidden="true" size={17} />
          <span className="sr-only">Search activities</span>
          <input onChange={(event) => setSearch(event.target.value)} placeholder="Search activities" type="search" value={search} />
        </label>
        <Button leadingIcon={<Plus size={17} />} onClick={() => openEditor()}>Add activity</Button>
      </div>
      {activitiesQuery.isError ? (
        <QueryError error={activitiesQuery.error} onRetry={() => void activitiesQuery.refetch()} title="Activities could not be loaded." />
      ) : (
        <>
          <Table
            caption="Activity management"
            columns={columns}
            emptyDescription="Add an activity to make it available in the catalog."
            emptyTitle="No activities found"
            isLoading={activitiesQuery.isLoading}
            rowKey={(activity) => activity.id}
            rows={activitiesQuery.data?.items ?? []}
          />
          {!activitiesQuery.isLoading && activitiesQuery.data?.pagination ? (
            <AdminPagination
              lastPage={activitiesQuery.data.pagination.last_page}
              onChange={setPage}
              page={page}
            />
          ) : null}
        </>
      )}
      <Modal isOpen={editorOpen} onClose={closeEditor} title={editing ? 'Edit activity' : 'Add activity'}>
        <form className="admin-form" onSubmit={form.handleSubmit((values) => saveMutation.mutate(values))}>
          <div className="admin-form-grid">
            <Input autoComplete="off" error={form.formState.errors.name?.message} label="Name" required {...form.register('name')} />
            <Select
              label="Category"
              options={activityCategories.map((category) => ({ label: formatType(category), value: category }))}
              {...form.register('type')}
            />
            <Input error={form.formState.errors.price?.message} label="Price (PHP)" min="0" required step="0.01" type="number" {...form.register('price', { valueAsNumber: true })} />
            <Input error={form.formState.errors.duration_minutes?.message} label="Duration (minutes)" min="1" required type="number" {...form.register('duration_minutes', { valueAsNumber: true })} />
            <Input error={form.formState.errors.max_participants?.message} label="Max participants" min="1" required type="number" {...form.register('max_participants', { valueAsNumber: true })} />
            <Input error={form.formState.errors.image_url?.message} label="Image URL" type="url" {...form.register('image_url')} />
            <div className="admin-form-wide">
              <Textarea error={form.formState.errors.description?.message} label="Description" required rows={3} {...form.register('description')} />
            </div>
            <div className="admin-form-wide">
              <Select
                label="Visibility"
                options={[{ label: 'Active — visible to customers', value: 'true' }, { label: 'Inactive — hidden from customers', value: 'false' }]}
                {...form.register('is_active', { setValueAs: (value) => value === 'true' })}
              />
            </div>
          </div>
          <div className="admin-modal-actions">
            <Button onClick={closeEditor} type="button" variant="outline">Cancel</Button>
            <Button isLoading={saveMutation.isPending} type="submit">{editing ? 'Save changes' : 'Create activity'}</Button>
          </div>
        </form>
      </Modal>
      <ConfirmDeleteModal
        description={deleteTarget ? `Delete "${deleteTarget.name}"? Activities with scheduled sessions cannot be deleted.` : ''}
        isOpen={Boolean(deleteTarget)}
        isPending={deleteMutation.isPending}
        onClose={closeDelete}
        onConfirm={() => { if (deleteTarget) deleteMutation.mutate(deleteTarget.id) }}
        title="Delete activity?"
      />
    </div>
  )
}
