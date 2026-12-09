import { QueryClient, QueryClientProvider, useQuery, useQueryClient } from '@tanstack/react-query'
import { act, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { Equipment, Rental } from '../src/api/customer'
import {
  getAllCheckedOutRentals,
  getAllRequestedRentals,
  getAllReturnedRentals,
} from '../src/api/staff'
import { RentalOperationsPanel } from '../src/components/RentalOperationsPanel'
import { Modal } from '../src/components/Overlay'
import { ToastProvider } from '../src/components/Toast'

vi.mock('../src/api/staff', () => ({
  checkoutRequestedRental: vi.fn(),
  getAllCheckedOutRentals: vi.fn(),
  getAllRequestedRentals: vi.fn(),
  getAllReturnedRentals: vi.fn(),
  recordRentalPayment: vi.fn(),
  returnStaffRental: vi.fn(),
}))

const equipment: Equipment = {
  id: 4,
  name: 'Life Jacket',
  category: 'life_jacket',
  rental_price: '100.00',
  status: 'available',
  stock_status: 'available',
  quantity_total: 4,
  quantity_available: 4,
  quantity_rented: 0,
  quantity_damaged: 0,
  quantity_maintenance: 0,
  low_stock_threshold: 2,
  is_available: true,
  is_active: true,
  image_url: null,
}

const checkedOutRental: Rental = {
  id: 14,
  status: 'checked_out',
  total_amount: '200.00',
  payment_status: 'unpaid',
  payment_method: null,
  paid_amount: '0.00',
  amount_paid_total: '0.00',
  paid_at: null,
  late_fee: '0.00',
  late_fee_estimate: '0.00',
  additional_charges_total: '0.00',
  balance_due: '200.00',
  late_fee_payment_status: 'paid',
  late_fee_paid_at: null,
  damage_fee: '0.00',
  damage_fee_payment_status: 'paid',
  damage_fee_paid_at: null,
  guest_name: 'Guest',
  guest_phone: '09170000000',
  checked_out_at: new Date().toISOString(),
  due_at: new Date(Date.now() + 86400000).toISOString(),
  is_overdue: false,
  returned_at: null,
  items: [{
    id: 51,
    equipment_id: equipment.id,
    price: '200.00',
    quantity: 2,
    returned_good_qty: 0,
    returned_damaged_qty: 0,
    returned_maintenance_qty: 0,
    return_condition: null,
    damage_fee: '0.00',
    damage_notes: null,
    equipment,
  }],
  created_at: new Date().toISOString(),
}

function TypingModalHarness() {
  const queryClient = useQueryClient()
  const refetchQuery = useQuery({
    queryKey: ['mocked-refetch'],
    queryFn: async () => Date.now(),
    refetchInterval: false,
  })

  return (
    <>
      <span>{refetchQuery.data}</span>
      <button onClick={() => void queryClient.invalidateQueries({ queryKey: ['mocked-refetch'] })} type="button">Refetch</button>
      <Modal isOpen onClose={() => undefined} title="Typing test">
        <label>
          Notes
          <input aria-label="Modal text input" />
        </label>
        <label>
          Details
          <textarea aria-label="Modal textarea" />
        </label>
      </Modal>
    </>
  )
}

function createQueryClient() {
  return new QueryClient({ defaultOptions: { queries: { retry: false } } })
}

describe('modal text input focus', () => {
  beforeEach(() => {
    vi.mocked(getAllRequestedRentals).mockResolvedValue([])
    vi.mocked(getAllCheckedOutRentals).mockResolvedValue([checkedOutRental])
    vi.mocked(getAllReturnedRentals).mockResolvedValue([])
  })

  it('keeps focus and long text in both shared modal fields during a refetch', async () => {
    const user = userEvent.setup()
    const queryClient = createQueryClient()
    render(
      <QueryClientProvider client={queryClient}>
        <TypingModalHarness />
      </QueryClientProvider>,
    )

    const input = screen.getByRole('textbox', { name: 'Modal text input' })
    await user.click(input)
    await user.keyboard('A long note that should remain in the field')
    await act(async () => {
      await queryClient.invalidateQueries({ queryKey: ['mocked-refetch'] })
    })
    await user.keyboard(' after the refetch')
    expect(input).toHaveProperty('value', 'A long note that should remain in the field after the refetch')

    const textarea = screen.getByRole('textbox', { name: 'Modal textarea' })
    await user.click(textarea)
    await user.keyboard('A long description')
    await act(async () => {
      await queryClient.invalidateQueries({ queryKey: ['mocked-refetch'] })
    })
    await user.keyboard(' after the refetch too')
    expect(textarea).toHaveProperty('value', 'A long description after the refetch too')
  })

  it('keeps late fee and damage notes editable in Return rental during refetch', async () => {
    const user = userEvent.setup()
    const queryClient = createQueryClient()
    render(
      <QueryClientProvider client={queryClient}>
        <ToastProvider>
          <RentalOperationsPanel />
        </ToastProvider>
      </QueryClientProvider>,
    )

    await screen.findByText('Guest')
    await user.click(screen.getByRole('button', { name: 'Return items' }))

    const lateFee = screen.getByRole('textbox', { name: 'Late fee' })
    await user.clear(lateFee)
    await user.keyboard('123456')
    await act(async () => {
      await queryClient.invalidateQueries({ queryKey: ['staff-rentals'] })
    })
    await user.keyboard('.78')
    expect(lateFee).toHaveProperty('value', '123456.78')

    const goodQuantity = screen.getByRole('textbox', { name: 'Good' })
    await user.clear(goodQuantity)
    await user.type(goodQuantity, '1')
    const damagedQuantity = screen.getByRole('textbox', { name: 'Damaged' })
    await user.clear(damagedQuantity)
    await user.type(damagedQuantity, '1')

    const notes = screen.getByRole('textbox', { name: 'Damage notes' })
    await user.click(notes)
    await user.keyboard('The buckle is broken')
    await act(async () => {
      await queryClient.invalidateQueries({ queryKey: ['staff-rentals'] })
    })
    await user.keyboard(' and needs repair')
    expect(notes).toHaveProperty('value', 'The buckle is broken and needs repair')
  })
})
