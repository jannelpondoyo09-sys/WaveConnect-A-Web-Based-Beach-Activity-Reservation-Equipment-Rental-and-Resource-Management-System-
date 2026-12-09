import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Search, Trash2 } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { createInstructor, deleteInstructor, getAdminInstructorPage, updateInstructor, type AdminInstructor, type InstructorInput } from '../api/admin'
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
import { nameSchema, optionalNameSchema, optionalPhoneSchema, suffixSchema } from '../lib/validation'

const formSchema = z.object({
  first_name: nameSchema,
  middle_name: optionalNameSchema,
  last_name: nameSchema,
  suffix: suffixSchema,
  phone: optionalPhoneSchema,
  qualifications: z.string(),
  specialties: z.string(),
  is_available: z.boolean(),
})

type InstructorFormValues = z.infer<typeof formSchema>

const blankValues: InstructorFormValues = {
  first_name: '',
  middle_name: '',
  last_name: '',
  suffix: '',
  phone: '',
  qualifications: '',
  specialties: '',
  is_available: true,
}

export function AdminInstructorsPage() {
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [editorOpen, setEditorOpen] = useState(false)
  const [editing, setEditing] = useState<AdminInstructor | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<AdminInstructor | null>(null)
  const queryClient = useQueryClient()
  const toast = useToast()
  const form = useForm<InstructorFormValues>({
    resolver: zodResolver(formSchema),
    defaultValues: blankValues,
  })
  const resetForm = form.reset
  const instructorsQuery = useQuery({
    queryKey: ['admin-instructors', page, search],
    queryFn: () => getAdminInstructorPage(page, search),
    refetchInterval: 30000,
  })
  const closeEditor = useCallback(() => {
    setEditorOpen(false)
    setEditing(null)
    resetForm(blankValues)
  }, [resetForm])
  const refresh = useCallback(async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['admin-instructors'] }),
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] }),
      queryClient.invalidateQueries({ queryKey: ['admin-schedule-options'] }),
    ])
  }, [queryClient])
  const saveMutation = useMutation({
    mutationFn: (values: InstructorFormValues) => {
      const input: InstructorInput = {
        first_name: values.first_name,
        middle_name: values.middle_name || null,
        last_name: values.last_name,
        suffix: values.suffix || null,
        phone: values.phone.trim() || null,
        qualifications: values.qualifications.trim() || null,
        specialties: values.specialties.split(',').map((value) => value.trim()).filter(Boolean),
        is_available: values.is_available,
      }
      return editing ? updateInstructor(editing.id, input) : createInstructor(input)
    },
    onSuccess: async () => {
      await refresh()
      closeEditor()
      toast.success(editing ? 'Instructor updated.' : 'Instructor created.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not save this instructor.')),
  })
  const deleteMutation = useMutation({
    mutationFn: deleteInstructor,
    onSuccess: async () => {
      await refresh()
      setDeleteTarget(null)
      toast.success('Instructor deleted.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not delete this instructor.')),
  })
  const closeDelete = useCallback(() => setDeleteTarget(null), [])

  useEffect(() => setPage(1), [search])

  function openEditor(instructor?: AdminInstructor) {
    setEditing(instructor ?? null)
    form.reset(instructor ? {
      first_name: instructor.first_name,
      middle_name: instructor.middle_name ?? '',
      last_name: instructor.last_name,
      suffix: instructor.suffix ?? '',
      phone: instructor.phone ?? '',
      qualifications: instructor.qualifications ?? '',
      specialties: instructor.specialties.join(', '),
      is_available: instructor.is_available,
    } : blankValues)
    setEditorOpen(true)
  }

  const columns: TableColumn<AdminInstructor>[] = [
    {
      header: 'Instructor',
      render: (instructor) => (
        <div className="staff-table-customer">
          <strong>{instructor.name}</strong>
          <small>{instructor.phone || 'No phone number'}</small>
        </div>
      ),
    },
    {
      header: 'Specialties',
      render: (instructor) => instructor.specialties.length ? instructor.specialties.join(', ') : '—',
    },
    { header: 'Status', render: (instructor) => <StatusChip status={instructor.is_available ? 'available' : 'unavailable'} /> },
    {
      header: 'Actions',
      align: 'right',
      render: (instructor) => (
        <div className="admin-row-actions">
          <Button aria-label={`Edit ${instructor.name}`} leadingIcon={<Pencil size={15} />} onClick={() => openEditor(instructor)} variant="outline">Edit</Button>
          <Button aria-label={`Delete ${instructor.name}`} leadingIcon={<Trash2 size={15} />} onClick={() => setDeleteTarget(instructor)} variant="danger">Delete</Button>
        </div>
      ),
    },
  ]

  return (
    <div className="staff-page admin-page">
      <StaffPageHeader description="Manage instructor contact details, qualifications, and availability." eyebrow="Admin workspace" title="Instructors" />
      <div className="admin-list-toolbar">
        <label className="admin-search">
          <Search aria-hidden="true" size={17} />
          <span className="sr-only">Search instructors</span>
          <input onChange={(event) => setSearch(event.target.value)} placeholder="Search instructors" type="search" value={search} />
        </label>
        <Button leadingIcon={<Plus size={17} />} onClick={() => openEditor()}>Add instructor</Button>
      </div>
      {instructorsQuery.isError ? (
        <QueryError error={instructorsQuery.error} onRetry={() => void instructorsQuery.refetch()} title="Instructors could not be loaded." />
      ) : (
        <>
          <Table
            caption="Instructor management"
            columns={columns}
            emptyDescription="Add an instructor to assign them to activity sessions."
            emptyTitle="No instructors found"
            isLoading={instructorsQuery.isLoading}
            rowKey={(instructor) => instructor.id}
            rows={instructorsQuery.data?.items ?? []}
          />
          {!instructorsQuery.isLoading && instructorsQuery.data?.pagination ? (
            <AdminPagination lastPage={instructorsQuery.data.pagination.last_page} onChange={setPage} page={page} />
          ) : null}
        </>
      )}
      <Modal isOpen={editorOpen} onClose={closeEditor} title={editing ? 'Edit instructor' : 'Add instructor'}>
        <form className="admin-form" onSubmit={form.handleSubmit((values) => saveMutation.mutate(values))}>
          <div className="admin-form-grid">
            <Input autoComplete="given-name" error={form.formState.errors.first_name?.message} label="First name" required {...form.register('first_name')} />
            <Input autoComplete="additional-name" error={form.formState.errors.middle_name?.message} label="Middle name (optional)" {...form.register('middle_name')} />
            <Input autoComplete="family-name" error={form.formState.errors.last_name?.message} label="Last name" required {...form.register('last_name')} />
            <Select
              error={form.formState.errors.suffix?.message}
              label="Suffix (optional)"
              options={[
                { label: 'None', value: '' },
                { label: 'Jr.', value: 'Jr.' },
                { label: 'Sr.', value: 'Sr.' },
                { label: 'II', value: 'II' },
                { label: 'III', value: 'III' },
                { label: 'IV', value: 'IV' },
                { label: 'V', value: 'V' },
              ]}
              {...form.register('suffix')}
            />
            <Input autoComplete="tel" error={form.formState.errors.phone?.message} label="Phone (optional)" type="tel" {...form.register('phone')} />
            <div className="admin-form-wide">
              <Input error={form.formState.errors.specialties?.message} hint="Separate multiple specialties with commas." label="Specialties" {...form.register('specialties')} />
            </div>
            <div className="admin-form-wide">
              <Textarea error={form.formState.errors.qualifications?.message} label="Qualifications" rows={3} {...form.register('qualifications')} />
            </div>
            <div className="admin-form-wide">
              <Select
                label="Availability"
                options={[{ label: 'Available for assignment', value: 'true' }, { label: 'Unavailable', value: 'false' }]}
                {...form.register('is_available', { setValueAs: (value) => value === 'true' })}
              />
            </div>
          </div>
          <div className="admin-modal-actions">
            <Button onClick={closeEditor} type="button" variant="outline">Cancel</Button>
            <Button isLoading={saveMutation.isPending} type="submit">{editing ? 'Save changes' : 'Create instructor'}</Button>
          </div>
        </form>
      </Modal>
      <ConfirmDeleteModal
        description={deleteTarget ? `Delete "${deleteTarget.name}"? An instructor with scheduled sessions cannot be deleted.` : ''}
        isOpen={Boolean(deleteTarget)}
        isPending={deleteMutation.isPending}
        onClose={closeDelete}
        onConfirm={() => { if (deleteTarget) deleteMutation.mutate(deleteTarget.id) }}
        title="Delete instructor?"
      />
    </div>
  )
}
