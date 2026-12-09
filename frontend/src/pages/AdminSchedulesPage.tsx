import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarPlus, Pencil, Trash2 } from 'lucide-react'
import { useCallback, useState } from 'react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import {
  createAdminSchedule,
  deleteAdminSchedule,
  getAdminScheduleOptions,
  getAdminSchedulePage,
  updateAdminSchedule,
  type AdminSchedule,
  type ScheduleInput,
} from '../api/admin'
import { getApiErrorMessage } from '../api/errors'
import { AdminPagination, ConfirmDeleteModal } from '../components/AdminPageTools'
import { Button } from '../components/Button'
import { DatePicker, Input, Select } from '../components/FormFields'
import { Modal } from '../components/Overlay'
import { QueryError } from '../components/QueryError'
import { StaffPageHeader } from '../components/StaffPageHeader'
import { Table, type TableColumn } from '../components/Table'
import { useToast } from '../components/Toast'
import { beachDateString, formatScheduleRange } from '../lib/format'

const formSchema = z.object({
  activity_id: z.string().min(1, 'Choose an activity.'),
  instructor_id: z.string(),
  date: z.string().min(1, 'Choose a session date.').refine(
    (value) => value >= beachDateString(new Date()),
    'Schedule dates must be today or later.',
  ),
  start_time: z.string().regex(/^\d{2}:\d{2}$/, 'Choose a start time.'),
  end_time: z.string().regex(/^\d{2}:\d{2}$/, 'Choose an end time.'),
  capacity: z.coerce.number().int().min(1, 'Capacity must be at least one.').max(65535),
}).superRefine((values, context) => {
  if (values.end_time <= values.start_time) {
    context.addIssue({ code: 'custom', message: 'End time must be after start time.', path: ['end_time'] })
  }
})

type ScheduleFormInput = z.input<typeof formSchema>
type ScheduleFormValues = z.output<typeof formSchema>

const today = () => beachDateString(new Date())
const initialFormValues = (): ScheduleFormValues => ({
  activity_id: '',
  instructor_id: '',
  date: today(),
  start_time: '10:00',
  end_time: '11:00',
  capacity: 1,
})

function daysAhead(days: number) {
  return beachDateString(new Date(), days)
}

export function AdminSchedulesPage() {
  const [page, setPage] = useState(1)
  const [from, setFrom] = useState(today)
  const [to, setTo] = useState(() => daysAhead(30))
  const [editorOpen, setEditorOpen] = useState(false)
  const [editing, setEditing] = useState<AdminSchedule | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<AdminSchedule | null>(null)
  const queryClient = useQueryClient()
  const toast = useToast()
  const form = useForm<ScheduleFormInput, undefined, ScheduleFormValues>({
    resolver: zodResolver(formSchema),
    defaultValues: initialFormValues(),
  })
  const resetForm = form.reset
  const validRange = Boolean(from && to && from <= to && Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`) <= 30 * 24 * 60 * 60 * 1000)
  const schedulesQuery = useQuery({
    queryKey: ['admin-schedules', from, to, page],
    queryFn: () => getAdminSchedulePage(from, to, page),
    enabled: validRange,
  })
  const optionsQuery = useQuery({
    queryKey: ['admin-schedule-options'],
    queryFn: getAdminScheduleOptions,
    staleTime: 30000,
  })
  const closeEditor = useCallback(() => {
    setEditorOpen(false)
    setEditing(null)
    resetForm(initialFormValues())
  }, [resetForm])
  const refresh = useCallback(async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['admin-schedules'] }),
      queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] }),
      queryClient.invalidateQueries({ queryKey: ['admin-schedule-options'] }),
      queryClient.invalidateQueries({ queryKey: ['staff-sessions'] }),
    ])
  }, [queryClient])
  const saveMutation = useMutation({
    mutationFn: (values: ScheduleFormValues) => {
      const input: ScheduleInput = {
        activity_id: Number(values.activity_id),
        instructor_id: values.instructor_id ? Number(values.instructor_id) : null,
        date: values.date,
        start_time: values.start_time,
        end_time: values.end_time,
        capacity: values.capacity,
      }
      return editing ? updateAdminSchedule(editing.id, input) : createAdminSchedule(input)
    },
    onSuccess: async () => {
      await refresh()
      closeEditor()
      toast.success(editing ? 'Schedule updated.' : 'Schedule created.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not save this schedule.')),
  })
  const deleteMutation = useMutation({
    mutationFn: deleteAdminSchedule,
    onSuccess: async () => {
      await refresh()
      setDeleteTarget(null)
      toast.success('Schedule deleted.')
    },
    onError: (error: unknown) => toast.error(getApiErrorMessage(error, 'Could not delete this schedule.')),
  })
  const closeDelete = useCallback(() => setDeleteTarget(null), [])

  function openEditor(schedule?: AdminSchedule) {
    setEditing(schedule ?? null)
    form.reset(schedule ? {
      activity_id: String(schedule.activity_id),
      instructor_id: schedule.instructor_id === null ? '' : String(schedule.instructor_id),
      date: schedule.date,
      start_time: schedule.start_time.slice(0, 5),
      end_time: schedule.end_time.slice(0, 5),
      capacity: schedule.capacity,
    } : initialFormValues())
    setEditorOpen(true)
  }

  const columns: TableColumn<AdminSchedule>[] = [
    {
      header: 'Activity',
      render: (schedule) => (
        <div className="staff-table-customer">
          <strong>{schedule.activity?.name ?? 'Activity unavailable'}</strong>
          <small>{schedule.instructor?.name ?? 'Instructor unassigned'}</small>
        </div>
      ),
    },
    {
      header: 'Date and time',
      render: (schedule) => (
        <div className="staff-table-customer">
          <strong>{formatScheduleRange(schedule.date, schedule.start_time, schedule.end_time)}</strong>
          <small>Until {schedule.end_time.slice(0, 5)}</small>
        </div>
      ),
    },
    {
      header: 'Participants',
      render: (schedule) => {
        const participants = (schedule.participants ?? []).reduce((total, item) => total + item.participants, 0)
        return `${participants} / ${schedule.capacity}`
      },
    },
    {
      header: 'Actions',
      align: 'right',
      render: (schedule) => (
        <div className="admin-row-actions">
          <Button aria-label={`Edit ${schedule.activity?.name ?? 'schedule'} schedule`} leadingIcon={<Pencil size={15} />} onClick={() => openEditor(schedule)} variant="outline">Edit</Button>
          <Button aria-label={`Delete ${schedule.activity?.name ?? 'schedule'} schedule`} leadingIcon={<Trash2 size={15} />} onClick={() => setDeleteTarget(schedule)} variant="danger">Delete</Button>
        </div>
      ),
    },
  ]

  const activityOptions = optionsQuery.data?.activities.map((activity) => ({
    label: activity.name,
    value: String(activity.id),
  })) ?? []
  if (editing?.activity && !activityOptions.some((option) => option.value === String(editing.activity_id))) {
    activityOptions.push({ label: `${editing.activity.name} (inactive)`, value: String(editing.activity_id) })
  }
  const instructorOptions = [
    { label: 'No instructor assigned', value: '' },
    ...(optionsQuery.data?.instructors.map((instructor) => ({
      label: `${instructor.name}${instructor.is_available ? '' : ' (unavailable)'}`,
      value: String(instructor.id),
      disabled: !instructor.is_available,
    })) ?? []),
  ]

  return (
    <div className="staff-page admin-page">
      <StaffPageHeader description="Create sessions, set capacity, and assign available instructors." eyebrow="Admin workspace" title="Schedules" />
      <div className="admin-list-toolbar">
        <div className="admin-date-range">
          <DatePicker label="From" min={today()} onChange={(event) => { setFrom(event.target.value); setPage(1) }} value={from} />
          <DatePicker label="To" min={from || today()} onChange={(event) => { setTo(event.target.value); setPage(1) }} value={to} />
        </div>
        <Button leadingIcon={<CalendarPlus size={17} />} onClick={() => openEditor()}>Add schedule</Button>
      </div>
      {!validRange ? (
        <p className="field-message field-error">Choose a date range no longer than 31 days.</p>
      ) : schedulesQuery.isError ? (
        <QueryError error={schedulesQuery.error} onRetry={() => void schedulesQuery.refetch()} title="Schedules could not be loaded." />
      ) : (
        <>
          <Table
            caption="Activity schedule management"
            columns={columns}
            emptyDescription="Add a session to schedule an activity for customers."
            emptyTitle="No schedules in this date range"
            isLoading={schedulesQuery.isLoading}
            rowKey={(schedule) => schedule.id}
            rows={schedulesQuery.data?.items ?? []}
          />
          {!schedulesQuery.isLoading && schedulesQuery.data?.pagination ? (
            <AdminPagination lastPage={schedulesQuery.data.pagination.last_page} onChange={setPage} page={page} />
          ) : null}
        </>
      )}
      <Modal isOpen={editorOpen} onClose={closeEditor} title={editing ? 'Edit schedule' : 'Add schedule'}>
        {optionsQuery.isError ? (
          <QueryError error={optionsQuery.error} onRetry={() => void optionsQuery.refetch()} title="Schedule options could not be loaded." />
        ) : (
          <form className="admin-form" onSubmit={form.handleSubmit((values) => saveMutation.mutate(values))}>
            <p className="admin-form-note">Sessions with reservations have schedule details locked. Capacity cannot be reduced below confirmed bookings.</p>
            <div className="admin-form-grid">
              <div className="admin-form-wide">
                <Select
                  error={form.formState.errors.activity_id?.message}
                  label="Activity"
                  options={[{ label: 'Choose an activity', value: '' }, ...activityOptions]}
                  required
                  {...form.register('activity_id')}
                />
              </div>
              <div className="admin-form-wide">
                <Select
                  error={form.formState.errors.instructor_id?.message}
                  label="Instructor"
                  options={instructorOptions}
                  {...form.register('instructor_id')}
                />
              </div>
              <DatePicker error={form.formState.errors.date?.message} label="Date" min={today()} required {...form.register('date')} />
              <Input error={form.formState.errors.capacity?.message} label="Capacity" min="1" required type="number" {...form.register('capacity', { valueAsNumber: true })} />
              <Input error={form.formState.errors.start_time?.message} label="Start time" required type="time" {...form.register('start_time')} />
              <Input error={form.formState.errors.end_time?.message} label="End time" required type="time" {...form.register('end_time')} />
            </div>
            <div className="admin-modal-actions">
              <Button onClick={closeEditor} type="button" variant="outline">Cancel</Button>
              <Button isLoading={saveMutation.isPending || optionsQuery.isLoading} type="submit">{editing ? 'Save changes' : 'Create schedule'}</Button>
            </div>
          </form>
        )}
      </Modal>
      <ConfirmDeleteModal
        description={deleteTarget ? `Delete the ${deleteTarget.activity?.name ?? 'activity'} session on ${deleteTarget.date}? Schedules with reservations cannot be deleted.` : ''}
        isOpen={Boolean(deleteTarget)}
        isPending={deleteMutation.isPending}
        onClose={closeDelete}
        onConfirm={() => { if (deleteTarget) deleteMutation.mutate(deleteTarget.id) }}
        title="Delete schedule?"
      />
    </div>
  )
}
