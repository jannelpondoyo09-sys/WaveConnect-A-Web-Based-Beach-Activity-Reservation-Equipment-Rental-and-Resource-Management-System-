import { api } from './client'
import type { Rental, Reservation } from './customer'

interface ApiEnvelope<T> {
  data: T
}

export interface WalkInReceiptItem {
  type: 'activity' | 'equipment'
  description: string
  date?: string
  start_time?: string
  end_time?: string
  instructor?: string | null
  quantity: number
  duration_hours?: number
  billable_days?: number
  unit_price: string
  total: string
}

export interface WalkInReceipt {
  created_at: string
  customer: { name: string; phone: string }
  items: WalkInReceiptItem[]
  total: string
  payment: {
    method: 'cash' | 'gcash'
    reference_no: string | null
    amount_received: string
    change_due: string
  }
}

export interface WalkInResult {
  reservation: Reservation | null
  rental: Rental | null
  receipt: WalkInReceipt
}

export interface CreateWalkInInput {
  name: string
  phone: string
  activity_schedule_id?: number
  participants?: number
  items?: Array<{ equipment_id: number; quantity: number }>
  duration_hours?: number
  payment_method: 'cash' | 'gcash'
  amount_received?: string
  reference_no?: string
}

export async function createWalkIn(input: CreateWalkInInput) {
  const response = await api.post<ApiEnvelope<WalkInResult>>('/walk-ins', input)
  return response.data.data
}
