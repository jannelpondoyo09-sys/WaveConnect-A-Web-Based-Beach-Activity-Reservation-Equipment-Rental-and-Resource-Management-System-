export type CustomerEquipmentStatus = 'available' | 'low_stock' | 'out_of_stock'

export function customerEquipmentStatus(
  available: number,
  lowStockThreshold: number,
): CustomerEquipmentStatus {
  if (available <= 0) return 'out_of_stock'
  if (available <= lowStockThreshold) return 'low_stock'
  return 'available'
}

export function clampEquipmentQuantity(quantity: number, available: number): number {
  if (available <= 0) return 0
  return Math.max(1, Math.min(Math.trunc(quantity), available))
}

export const categoryRank: Record<string, number> = {
  surfboard: 1,
  skimboard: 2,
  mask: 3,
  snorkel: 4,
  fins: 5,
  life_jacket: 6,
  other: 7,
}

export function filterAndSortEquipment<T extends {
  name: string
  category: string
  quantity_available: number
}>(
  equipment: T[],
  search: string,
  availableOnly: boolean,
): T[] {
  const normalizedSearch = search.trim().toLowerCase()

  return equipment
    .filter((item) => (
      (!availableOnly || item.quantity_available > 0)
      && (!normalizedSearch || item.name.toLowerCase().includes(normalizedSearch))
    ))
    .sort((left, right) => (
      (categoryRank[left.category] ?? 99) - (categoryRank[right.category] ?? 99)
      || left.name.localeCompare(right.name)
    ))
}
