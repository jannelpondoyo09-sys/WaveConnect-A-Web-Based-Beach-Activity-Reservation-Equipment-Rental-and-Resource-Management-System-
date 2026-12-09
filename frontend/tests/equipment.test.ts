import { describe, expect, it } from 'vitest'
import {
  clampEquipmentQuantity,
  customerEquipmentStatus,
  filterAndSortEquipment,
} from '../src/lib/equipment'

describe('customer equipment inventory', () => {
  it('derives Available, Low stock, and Out of stock from counts only', () => {
    expect(customerEquipmentStatus(5, 2)).toBe('available')
    expect(customerEquipmentStatus(2, 2)).toBe('low_stock')
    expect(customerEquipmentStatus(1, 2)).toBe('low_stock')
    expect(customerEquipmentStatus(0, 2)).toBe('out_of_stock')
  })

  it('caps the card stepper at the available quantity', () => {
    expect(clampEquipmentQuantity(0, 4)).toBe(1)
    expect(clampEquipmentQuantity(3, 4)).toBe(3)
    expect(clampEquipmentQuantity(99, 4)).toBe(4)
    expect(clampEquipmentQuantity(1, 0)).toBe(0)
  })

  it('filters available gear and sorts category then name', () => {
    const gear = [
      { name: 'Swim Fins', category: 'fins', quantity_available: 4 },
      { name: 'Longboard', category: 'surfboard', quantity_available: 3 },
      { name: 'Longboard', category: 'surfboard', quantity_available: 0 },
      { name: 'Snorkeling Mask', category: 'mask', quantity_available: 2 },
    ]

    expect(filterAndSortEquipment(gear, '', true).map((item) => item.name)).toEqual([
      'Longboard',
      'Snorkeling Mask',
      'Swim Fins',
    ])
  })

  it('does not include a damaged or maintenance condition in customer badge data', () => {
    expect(customerEquipmentStatus(3, 2)).not.toContain('damaged')
    expect(customerEquipmentStatus(3, 2)).not.toContain('maintenance')
  })
})
