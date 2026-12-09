import { useEffect, useState } from 'react'
import type { Equipment } from '../api/customer'
import { Button } from './Button'
import { Input } from './FormFields'
import { Modal } from './Overlay'

interface EquipmentStockDialogProps {
  equipment: Equipment | null
  description?: string
  initialQuantity?: number
  isPending: boolean
  onCancel: () => void
  onConfirm: (quantity: number) => void
  submitLabel?: string
  title?: string
}

export function EquipmentStockDialog({
  equipment,
  description,
  initialQuantity = 1,
  isPending,
  onCancel,
  onConfirm,
  submitLabel = 'Add stock',
  title = 'Add stock',
}: EquipmentStockDialogProps) {
  const [quantity, setQuantity] = useState(String(initialQuantity))

  useEffect(() => {
    setQuantity(String(initialQuantity))
  }, [equipment?.id, initialQuantity])

  return (
    <Modal isOpen={equipment !== null} onClose={onCancel} title={title}>
      {equipment ? (
        <form
          className="admin-form"
          noValidate
          onSubmit={(event) => {
            event.preventDefault()
            const parsedQuantity = Number(quantity)
            if (Number.isInteger(parsedQuantity) && parsedQuantity > 0) onConfirm(parsedQuantity)
          }}
        >
          <p>{description ?? `Add stock to ${equipment.name}.`}</p>
          <Input
            autoFocus
            label={`Quantity to add for ${equipment.name}`}
            min="1"
            onChange={(event) => setQuantity(event.target.value)}
            required
            type="number"
            value={quantity}
          />
          <div className="admin-modal-actions">
            <Button disabled={isPending} onClick={onCancel} type="button" variant="outline">Cancel</Button>
            <Button disabled={!Number.isInteger(Number(quantity)) || Number(quantity) < 1} isLoading={isPending} type="submit">{submitLabel}</Button>
          </div>
        </form>
      ) : null}
    </Modal>
  )
}
