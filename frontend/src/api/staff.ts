import { api } from './client'
import type {
  Activity,
  Equipment,
  Pagination,
  Rental,
  Reservation,
  ReservationCustomer,
} from './customer'
import { getRentals, getReservations } from './customer'
import { beachDateString } from '../lib/format'

interface ApiEnvelope<T> {
  data: T
}

interface CollectionResponse<T> {
  items: T[]
  pagination: Pagination
}

export interface StaffSession {
  id: number
  date: string
  start_time: string
  end_time: string
  capacity: number
  activity: Activity
  instructor: { id: number; name: string } | null
  participants: Array<{
    reservation_id: number
    name: string
    participants: number
    status: string
  }>
}

export interface StaffCustomer extends ReservationCustomer {
  role: 'customer'
}

export interface CollectionPage<T> extends CollectionResponse<T> {}

export interface StaffPayment {
  id: number
  payable_type: string
  payable_id: number
  amount: string
  method: string
  reference_no: string | null
  proof_url: string | null
  status: 'pending' | 'confirmed' | 'rejected'
  customer: string | null
  received_by: string | null
  rejection_reason: string | null
  payable_summary: {
    kind: string
    reference: string
    details: string
  }
  paid_at: string | null
  created_at: string
}

export async function getPayments(status = 'all', method = 'all', page = 1, paymentId?: number) {
  const response = await api.get<ApiEnvelope<CollectionResponse<StaffPayment>>>('/payments', {
    params: {
      ...(status !== 'all' ? { status } : {}),
      ...(method !== 'all' ? { method } : {}),
      ...(paymentId ? { payment_id: paymentId } : {}),
      page,
      per_page: 20,
    },
  })
  return response.data.data
}

export async function confirmPayment(paymentId: number) {
  const response = await api.post<ApiEnvelope<{ payment: StaffPayment }>>(`/payments/${paymentId}/confirm`)
  return response.data.data.payment
}

export async function rejectPayment(paymentId: number, reason: string) {
  const response = await api.post<ApiEnvelope<{ payment: StaffPayment }>>(`/payments/${paymentId}/reject`, { reason })
  return response.data.data.payment
}

export async function getAllEquipment() {
  const firstPage = await getStaffEquipmentPage(1)
  const pages = await Promise.all(
    Array.from({ length: Math.max(0, firstPage.pagination.last_page - 1) }, (_, index) => (
      getStaffEquipmentPage(index + 2)
    )),
  )
  return [firstPage, ...pages].flatMap((page) => page.items)
}

async function getStaffEquipmentPage(page: number) {
  const response = await api.get<ApiEnvelope<CollectionResponse<Equipment>>>('/staff/equipment', {
    params: { page, per_page: 50 },
  })
  return response.data.data
}

export async function getAllCheckedOutRentals() {
  const firstPage = await getRentals({ status: 'checked_out', per_page: 50, page: 1 })
  const pages = await Promise.all(
    Array.from({ length: Math.max(0, firstPage.pagination.last_page - 1) }, (_, index) => (
      getRentals({ status: 'checked_out', per_page: 50, page: index + 2 })
    )),
  )
  return [firstPage, ...pages].flatMap((page) => page.items)
}

export async function getAllRequestedRentals() {
  const firstPage = await getRentals({ status: 'requested', per_page: 50, page: 1 })
  const pages = await Promise.all(
    Array.from({ length: Math.max(0, firstPage.pagination.last_page - 1) }, (_, index) => (
      getRentals({ status: 'requested', per_page: 50, page: index + 2 })
    )),
  )
  return [firstPage, ...pages].flatMap((page) => page.items)
}

export async function getStaffDashboardStats() {
  const today = beachDateString(new Date())
  const [pendingReservations, rentedEquipment] = await Promise.all([
    getReservations({ status: 'pending', date: today, per_page: 1 }),
    getAllEquipment(),
  ])
  return {
    pendingReservations: pendingReservations.pagination.total,
    equipmentOut: rentedEquipment.reduce((total, item) => total + item.quantity_rented, 0),
  }
}

export async function getStaffCustomers(search: string) {
  const response = await api.get<ApiEnvelope<CollectionResponse<StaffCustomer>>>('/staff/customers', {
    params: { search, per_page: 10 },
  })
  return response.data.data.items
}

export async function createStaffRental(input: {
  items: Array<{ equipment_id: number; quantity: number }>
  due_at: string
  customer_id?: number
  customer_name?: string
  phone?: string
  mark_as_paid?: boolean
  payment_method?: 'cash' | 'gcash' | 'maya' | 'bank_transfer' | 'other'
  amount_received?: string
  reference_no?: string
  proof?: File | null
}) {
  const form = new FormData()
  input.items.forEach((item, index) => {
    form.append(`items[${index}][equipment_id]`, String(item.equipment_id))
    form.append(`items[${index}][quantity]`, String(item.quantity))
  })
  form.append('due_at', input.due_at)
  if (input.customer_id) form.append('customer_id', String(input.customer_id))
  if (input.customer_name) form.append('customer_name', input.customer_name)
  if (input.phone) form.append('phone', input.phone)
  if (input.mark_as_paid) {
    form.append('mark_as_paid', '1')
    if (input.payment_method) form.append('payment_method', input.payment_method)
    if (input.amount_received) form.append('amount_received', input.amount_received)
    if (input.reference_no) form.append('reference_no', input.reference_no)
    if (input.proof) form.append('proof', input.proof)
  }
  const response = await api.post<ApiEnvelope<{ rental: Rental }>>('/staff/rentals', form)
  return response.data.data.rental
}

export async function checkoutRequestedRental(
  rentalId: number,
  payment?: {
    payment_method: 'cash' | 'gcash' | 'maya' | 'bank_transfer' | 'other'
    amount_received: string
    reference_no?: string
    proof?: File | null
  },
) {
  const form = new FormData()
  form.append('mark_as_paid', payment ? '1' : '0')
  if (payment) {
    form.append('payment_method', payment.payment_method)
    form.append('amount_received', payment.amount_received)
    if (payment.reference_no) form.append('reference_no', payment.reference_no)
    if (payment.proof) form.append('proof', payment.proof)
  }
  const response = await api.post<ApiEnvelope<{ rental: Rental }>>(`/rentals/${rentalId}/checkout`, form)
  return response.data.data.rental
}

export async function recordRentalPayment(
  rentalId: number,
  payment: {
    payment_method: 'cash' | 'gcash' | 'maya' | 'bank_transfer' | 'other'
    amount_received: string
    reference_no?: string
    proof?: File | null
  },
) {
  const form = new FormData()
  form.append('payment_method', payment.payment_method)
  form.append('amount_received', payment.amount_received)
  if (payment.reference_no) form.append('reference_no', payment.reference_no)
  if (payment.proof) form.append('proof', payment.proof)
  const response = await api.post<ApiEnvelope<{ rental: Rental }>>(`/rentals/${rentalId}/payment`, form)
  return response.data.data.rental
}

export async function recordRentalFeePayment(
  rentalId: number,
  payment: { fee_type: 'late_fee' | 'damage_fee'; payment_method: 'cash' | 'gcash' | 'other'; amount_received: string },
) {
  const response = await api.patch<ApiEnvelope<{ rental: Rental }>>(`/rentals/${rentalId}/fee-payment`, payment)
  return response.data.data.rental
}

export async function getAllReturnedRentals() {
  const firstPage = await getRentals({ status: 'returned', per_page: 50, page: 1 })
  const pages = await Promise.all(
    Array.from({ length: Math.max(0, firstPage.pagination.last_page - 1) }, (_, index) => (
      getRentals({ status: 'returned', per_page: 50, page: index + 2 })
    )),
  )
  return [firstPage, ...pages].flatMap((page) => page.items)
}

export async function transitionReservation(id: number, action: 'confirm' | 'reject' | 'complete') {
  const response = await api.post<ApiEnvelope<{ reservation: Reservation }>>(`/reservations/${id}/${action}`)
  return response.data.data.reservation
}

export async function recordReservationPayment(
  reservationId: number,
  payment: {
    payment_method: 'cash' | 'gcash' | 'maya' | 'bank_transfer' | 'other'
    amount_received: string
    reference_no?: string
    proof?: File | null
  },
) {
  const form = new FormData()
  form.append('payment_method', payment.payment_method)
  form.append('amount_received', payment.amount_received)
  if (payment.reference_no) form.append('reference_no', payment.reference_no)
  if (payment.proof) form.append('proof', payment.proof)
  const response = await api.post<ApiEnvelope<{ reservation: Reservation }>>(`/reservations/${reservationId}/payment`, form)
  return response.data.data.reservation
}

export async function getStaffSessions(page = 1) {
  const response = await api.get<ApiEnvelope<CollectionResponse<StaffSession>>>('/staff/sessions', {
    params: { page, per_page: 50 },
  })
  return response.data.data
}

export async function getAllStaffSessions() {
  const firstPage = await getStaffSessions()
  const pages = await Promise.all(
    Array.from({ length: Math.max(0, firstPage.pagination.last_page - 1) }, (_, index) => getStaffSessions(index + 2)),
  )
  return [firstPage, ...pages].flatMap((page) => page.items)
}

export async function updateEquipmentCondition(equipmentId: number, condition: string) {
  const response = await api.patch<ApiEnvelope<{ equipment: Equipment }>>(`/equipment/${equipmentId}/condition`, { condition })
  return response.data.data.equipment
}

export async function repairEquipment(
  equipmentId: number,
  input: { source: 'damaged' | 'under_maintenance'; quantity: number },
) {
  const response = await api.patch<ApiEnvelope<{ equipment: Equipment }>>(`/equipment/${equipmentId}/repair`, input)
  return response.data.data.equipment
}

export async function returnStaffRental(
  rentalId: number,
  input: {
    items: Array<{
      equipment_id: number
      returned_good_qty: number
      returned_damaged_qty: number
      returned_maintenance_qty: number
      damage_fee: string
      damage_notes: string
    }>
    late_fee?: string
    payment_method?: 'cash' | 'gcash' | 'maya' | 'bank_transfer' | 'other'
    amount_received?: string
    reference_no?: string
    proof?: File | null
  },
) {
  const form = new FormData()
  input.items.forEach((item, index) => {
    form.append(`items[${index}][equipment_id]`, String(item.equipment_id))
    form.append(`items[${index}][returned_good_qty]`, String(item.returned_good_qty))
    form.append(`items[${index}][returned_damaged_qty]`, String(item.returned_damaged_qty))
    form.append(`items[${index}][returned_maintenance_qty]`, String(item.returned_maintenance_qty))
    form.append(`items[${index}][damage_fee]`, item.damage_fee)
    form.append(`items[${index}][damage_notes]`, item.damage_notes)
  })
  if (input.late_fee !== undefined) form.append('late_fee', input.late_fee)
  if (input.payment_method) form.append('payment_method', input.payment_method)
  if (input.amount_received) form.append('amount_received', input.amount_received)
  if (input.reference_no) form.append('reference_no', input.reference_no)
  if (input.proof) form.append('proof', input.proof)
  const response = await api.post<ApiEnvelope<{ rental: Rental }>>(`/rentals/${rentalId}/return`, form)
  return response.data.data.rental
}
