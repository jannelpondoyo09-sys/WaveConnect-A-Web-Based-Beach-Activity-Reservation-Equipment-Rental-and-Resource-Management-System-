import { api } from './client'

interface ApiEnvelope<T> {
  data: T
}

export interface Pagination {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

interface CollectionResponse<T> {
  items: T[]
  pagination: Pagination
}

export interface Activity {
  id: number
  name: string
  type: string
  description: string
  price: string
  duration_minutes: number
  max_participants: number
  image_url: string | null
  is_active: boolean
}

export interface ActivitySchedule {
  id: number
  activity_id: number
  instructor_id: number | null
  date: string
  start_time: string
  end_time: string
  capacity: number
  booked_count: number
  remaining_capacity: number
  instructor?: { id: number; name: string } | null
}

export interface Equipment {
  id: number
  name: string
  category: string
  rental_price: string
  status: string
  stock_status: 'available' | 'low_stock' | 'out_of_stock' | 'under_maintenance'
  quantity_total: number
  quantity_available: number
  quantity_rented: number
  quantity_damaged: number
  quantity_maintenance: number
  low_stock_threshold: number
  is_available: boolean
  is_active: boolean
  image_url: string | null
}

export interface ReservationSchedule extends ActivitySchedule {
  activity: Activity
  instructor?: { id: number; name: string } | null
}

export interface ReservationCustomer {
  id: number
  name: string
  email: string
  phone: string | null
}

export interface PaymentSummary {
  id: number
  amount: string
  method: string
  reference_no: string | null
  proof_url: string | null
  status: 'pending' | 'confirmed' | 'rejected'
  rejection_reason: string | null
  created_at: string
}

export type OnlinePaymentMethod = 'gcash' | 'maya' | 'bank_transfer' | 'demo'

export interface PaymentInstruction {
  label: string
  account_name: string
  account_number: string
  bank_name: string
  configured: boolean
  qr_image_url: string | null
}

export interface Reservation {
  id: number
  participants: number
  status: string
  notes: string | null
  unit_price: string
  total_amount: string
  payment_status: string
  payment_method: string | null
  payment_reference: string | null
  has_payment_record: boolean
  latest_payment: PaymentSummary | null
  paid_amount: string
  paid_at: string | null
  walk_in_name: string | null
  walk_in_phone: string | null
  user?: ReservationCustomer | null
  schedule: ReservationSchedule
  created_at: string
}

export interface RentalItem {
  id: number
  equipment_id: number
  price: string
  quantity: number
  returned_good_qty: number
  returned_damaged_qty: number
  returned_maintenance_qty: number
  return_condition?: string | null
  damage_fee: string
  damage_notes: string | null
  equipment: Equipment
}

export interface Rental {
  id: number
  status: string
  total_amount: string
  payment_status: string
  payment_method: string | null
  payment_reference: string | null
  has_payment_record: boolean
  latest_payment: PaymentSummary | null
  paid_amount: string
  amount_paid_total: string
  paid_at: string | null
  late_fee: string
  late_fee_estimate: string
  additional_charges_total: string
  balance_due: string
  late_fee_payment_status: string
  late_fee_paid_at: string | null
  damage_fee: string
  damage_fee_payment_status: string
  damage_fee_paid_at: string | null
  guest_name: string | null
  guest_phone: string | null
  user?: ReservationCustomer | null
  checked_out_at: string | null
  due_at: string | null
  is_overdue: boolean
  returned_at: string | null
  items: RentalItem[]
  created_at: string
}

export interface ActivityFilters {
  type?: string
  max_price?: number
  per_page?: number
  page?: number
  search?: string
}

export interface ScheduleDate {
  date: string
  open_spots: number
  session_count: number
}

export interface EquipmentFilters {
  status?: string
  category?: string
  available_only?: boolean
  per_page?: number
  page?: number
}

export interface ReservationFilters {
  status?: string
  date?: string
  activity_id?: number
  search?: string
  per_page?: number
  page?: number
}

export interface RentalFilters {
  status?: string
  user_id?: number
  per_page?: number
  page?: number
}

async function getCollection<T>(path: string, params?: Record<string, string | number | boolean>) {
  const response = await api.get<ApiEnvelope<CollectionResponse<T>>>(path, { params })
  return response.data.data
}

export async function getActivities(filters: ActivityFilters = {}) {
  return getCollection<Activity>('/activities', { per_page: 50, ...filters })
}

export async function getActivity(activityId: number) {
  const response = await api.get<ApiEnvelope<{ activity: Activity }>>(`/activities/${activityId}`)
  return response.data.data.activity
}

export async function getActivitySchedules(activityId: number, date: string) {
  return getCollection<ActivitySchedule>(`/activities/${activityId}/schedules`, { date, per_page: 50 })
}

export async function getActivityScheduleDates(activityId: number, month: string) {
  const response = await api.get<ApiEnvelope<{ items: ScheduleDate[]; next_date: string | null }>>(
    `/activities/${activityId}/schedule-dates`,
    { params: { month } },
  )
  return response.data.data
}

export async function getPaymentConfig() {
  const response = await api.get<ApiEnvelope<{
    methods: Record<'gcash' | 'maya' | 'bank_transfer', PaymentInstruction>
    allow_counter_payment: boolean
    demo_mode: boolean
  }>>('/payments/config')
  return response.data.data
}

export async function getEquipment(filters: EquipmentFilters = {}) {
  return getCollection<Equipment>('/equipment', { per_page: 50, ...filters })
}

export async function createReservation(input: {
  activity_schedule_id: number
  participants: number
  notes: string
  payment_method: OnlinePaymentMethod
  reference_no?: string
  proof?: File | null
}) {
  const form = new FormData()
  form.append('activity_schedule_id', String(input.activity_schedule_id))
  form.append('participants', String(input.participants))
  form.append('notes', input.notes)
  form.append('payment_method', input.payment_method)
  if (input.reference_no) form.append('reference_no', input.reference_no)
  if (input.proof) form.append('proof', input.proof)
  const response = await api.post<ApiEnvelope<{ reservation: Reservation }>>('/reservations', form)
  return response.data.data.reservation
}

export async function getReservations(filters: ReservationFilters = {}) {
  return getCollection<Reservation>('/reservations', { per_page: 50, ...filters })
}

export async function cancelReservation(reservationId: number) {
  const response = await api.post<ApiEnvelope<{ reservation: Reservation }>>(`/reservations/${reservationId}/cancel`)
  return response.data.data.reservation
}

export async function resubmitReservationPayment(
  reservationId: number,
  input: { payment_method: OnlinePaymentMethod; reference_no?: string; proof?: File | null },
) {
  const form = new FormData()
  form.append('payment_method', input.payment_method)
  if (input.reference_no) form.append('reference_no', input.reference_no)
  if (input.proof) form.append('proof', input.proof)
  const response = await api.post<ApiEnvelope<{ payment: PaymentSummary }>>(
    `/reservations/${reservationId}/payments`,
    form,
  )
  return response.data.data.payment
}

export async function createRental(input: {
  items: Array<{ equipment_id: number; quantity: number }>
  due_at: string
  payment_method: OnlinePaymentMethod | 'counter'
  reference_no?: string
  proof?: File | null
}) {
  const form = new FormData()
  input.items.forEach((item, index) => {
    form.append(`items[${index}][equipment_id]`, String(item.equipment_id))
    form.append(`items[${index}][quantity]`, String(item.quantity))
  })
  form.append('due_at', input.due_at)
  form.append('payment_method', input.payment_method)
  if (input.reference_no) form.append('reference_no', input.reference_no)
  if (input.proof) form.append('proof', input.proof)
  const response = await api.post<ApiEnvelope<{ rental: Rental }>>('/rentals', form)
  return response.data.data.rental
}

export async function getRentals(filters: RentalFilters = {}) {
  return getCollection<Rental>('/rentals', { per_page: 50, ...filters })
}

export async function cancelRental(rentalId: number) {
  const response = await api.post<ApiEnvelope<{ rental: Rental }>>(`/rentals/${rentalId}/cancel`)
  return response.data.data.rental
}

export async function resubmitRentalPayment(
  rentalId: number,
  input: { payment_method: OnlinePaymentMethod; reference_no?: string; proof?: File | null },
) {
  const form = new FormData()
  form.append('payment_method', input.payment_method)
  if (input.reference_no) form.append('reference_no', input.reference_no)
  if (input.proof) form.append('proof', input.proof)
  const response = await api.post<ApiEnvelope<{ payment: PaymentSummary }>>(
    `/rentals/${rentalId}/payments`,
    form,
  )
  return response.data.data.payment
}
