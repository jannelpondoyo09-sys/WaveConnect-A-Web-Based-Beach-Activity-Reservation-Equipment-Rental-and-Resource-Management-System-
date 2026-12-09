import { api } from './client'
import type { Activity, Equipment, Pagination } from './customer'
import { getActivities, getEquipment } from './customer'
import { getStaffDashboardStats, type StaffSession } from './staff'
import { beachDateString } from '../lib/format'
import type { SuffixValue } from '../lib/validation'

interface ApiEnvelope<T> {
  data: T
}

interface CollectionResponse<T> {
  items: T[]
  pagination: Pagination
}

export interface RevenueReport {
  period: { from: string; to: string; group_by: 'day' | 'week' | 'month' }
  totals: {
    total_revenue: string
    rental_revenue: string
    activity_reservation_revenue: string
    late_fees: string
    damage_fees: string
    net_revenue: string
  }
  time_series: Array<{
    period: string
    rentals: string
    activity_reservations: string
    late_fees: string
    damage_fees: string
    total_revenue: string
    net_revenue: string
  }>
  kpis: Record<'today' | 'this_week' | 'this_month', {
    net_revenue: string
    change_percent: number | null
  }>
}

export async function getRevenueReport(filters: { from: string; to: string; group_by: 'day' | 'week' | 'month' }) {
  const response = await api.get<ApiEnvelope<RevenueReport>>('/analytics/revenue', { params: filters })
  return response.data.data
}

export async function downloadRevenueCsv(filters: { from: string; to: string; group_by: 'day' | 'week' | 'month' }) {
  const response = await api.get<Blob>('/analytics/revenue/export', {
    params: filters,
    responseType: 'blob',
  })
  const url = URL.createObjectURL(response.data)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = 'waveconnect-revenue.csv'
  document.body.append(anchor)
  anchor.click()
  anchor.remove()
  window.setTimeout(() => URL.revokeObjectURL(url), 1000)
}

export interface AdminInstructor {
  id: number
  name: string
  full_name: string
  first_name: string
  middle_name: string | null
  last_name: string
  suffix: SuffixValue | null
  phone: string | null
  qualifications: string | null
  specialties: string[]
  is_available: boolean
}

export interface AdminSchedule {
  id: number
  activity_id: number
  instructor_id: number | null
  date: string
  start_time: string
  end_time: string
  capacity: number
  booked_count?: number
  remaining_capacity?: number
  activity?: Activity
  instructor?: AdminInstructor | null
  participants?: StaffSession['participants']
}

export interface ActivityInput {
  name: string
  type: string
  description: string
  price: number
  duration_minutes: number
  max_participants: number
  image_url: string | null
  is_active: boolean
}

export interface InstructorInput {
  first_name: string
  middle_name: string | null
  last_name: string
  suffix: string | null
  phone: string | null
  qualifications: string | null
  specialties: string[]
  is_available: boolean
}

export interface ScheduleInput {
  activity_id: number
  instructor_id: number | null
  date: string
  start_time: string
  end_time: string
  capacity: number
}

export async function getAdminActivityPage(page = 1, search = '') {
  const response = await api.get<ApiEnvelope<CollectionResponse<Activity>>>('/admin/activities', {
    params: { page, per_page: 20, ...(search.trim() ? { search: search.trim() } : {}) },
  })
  return response.data.data
}

export async function getAdminInstructorPage(page = 1, search = '', perPage = 20) {
  const response = await api.get<ApiEnvelope<CollectionResponse<AdminInstructor>>>('/instructors', {
    params: { page, per_page: perPage, ...(search.trim() ? { search: search.trim() } : {}) },
  })
  return response.data.data
}

export async function getAdminScheduleOptions() {
  const [activityFirstPage, instructorFirstPage] = await Promise.all([
    getActivities({ per_page: 50, page: 1 }),
    getAdminInstructorPage(1, '', 50),
  ])
  const [activityPages, instructorPages] = await Promise.all([
    Promise.all(Array.from({ length: Math.max(0, activityFirstPage.pagination.last_page - 1) }, (_, index) => (
      getActivities({ per_page: 50, page: index + 2 })
    ))),
    Promise.all(Array.from({ length: Math.max(0, instructorFirstPage.pagination.last_page - 1) }, (_, index) => (
      getAdminInstructorPage(index + 2, '', 50)
    ))),
  ])

  return {
    activities: [activityFirstPage, ...activityPages].flatMap((page) => page.items),
    instructors: [instructorFirstPage, ...instructorPages].flatMap((page) => page.items),
  }
}

export async function getAdminEquipmentPage(page = 1) {
  const response = await api.get<ApiEnvelope<CollectionResponse<Equipment>>>('/staff/equipment', {
    params: { page, per_page: 20, include_inactive: true },
  })
  return response.data.data
}

export async function getAdminSchedulePage(from: string, to: string, page = 1) {
  const response = await api.get<ApiEnvelope<CollectionResponse<AdminSchedule>>>('/staff/sessions', {
    params: { from, to, page, per_page: 20 },
  })
  return response.data.data
}

export async function getAdminDashboardStats() {
  const today = beachDateString(new Date())
  const weekAhead = beachDateString(new Date(), 7)
  const [staff, activeActivities, allActivities, instructors, equipment, availableEquipment, schedules] = await Promise.all([
    getStaffDashboardStats(),
    getActivities({ per_page: 1 }),
    getAdminActivityPage(1),
    getAdminInstructorPage(1),
    getEquipment({ per_page: 1 }),
    getEquipment({ per_page: 1, available_only: true }),
    getAdminSchedulePage(today, weekAhead, 1),
  ])

  return {
    ...staff,
    activeActivities: activeActivities.pagination.total,
    totalActivities: allActivities.pagination.total,
    instructors: instructors.pagination.total,
    equipment: equipment.pagination.total,
    availableEquipment: availableEquipment.pagination.total,
    upcomingSessions: schedules.pagination.total,
  }
}

export async function createActivity(input: ActivityInput) {
  const response = await api.post<ApiEnvelope<{ activity: Activity }>>('/activities', input)
  return response.data.data.activity
}

export async function updateActivity(id: number, input: ActivityInput) {
  const response = await api.put<ApiEnvelope<{ activity: Activity }>>(`/activities/${id}`, input)
  return response.data.data.activity
}

export async function deleteActivity(id: number) {
  await api.delete(`/activities/${id}`)
}

export async function createInstructor(input: InstructorInput) {
  const response = await api.post<ApiEnvelope<{ instructor: AdminInstructor }>>('/instructors', input)
  return response.data.data.instructor
}

export async function updateInstructor(id: number, input: InstructorInput) {
  const response = await api.put<ApiEnvelope<{ instructor: AdminInstructor }>>(`/instructors/${id}`, input)
  return response.data.data.instructor
}

export async function deleteInstructor(id: number) {
  await api.delete(`/instructors/${id}`)
}

export async function createAdminEquipment(input: FormData) {
  const response = await api.post<ApiEnvelope<{ equipment: Equipment }>>('/equipment', input)
  return response.data.data.equipment
}

export async function addEquipmentStock(id: number, quantity: number) {
  const response = await api.post<ApiEnvelope<{ equipment: Equipment }>>(`/equipment/${id}/stock`, { quantity })
  return response.data.data.equipment
}

export async function updateAdminEquipment(id: number, input: FormData) {
  const response = await api.post<ApiEnvelope<{ equipment: Equipment }>>(`/equipment/${id}`, input)
  return response.data.data.equipment
}

export async function deleteAdminEquipment(id: number) {
  await api.delete(`/equipment/${id}`)
}

export async function createAdminSchedule(input: ScheduleInput) {
  const response = await api.post<ApiEnvelope<{ schedule: AdminSchedule }>>('/schedules', input)
  return response.data.data.schedule
}

export async function updateAdminSchedule(id: number, input: ScheduleInput) {
  const response = await api.put<ApiEnvelope<{ schedule: AdminSchedule }>>(`/schedules/${id}`, input)
  return response.data.data.schedule
}

export async function deleteAdminSchedule(id: number) {
  await api.delete(`/schedules/${id}`)
}
