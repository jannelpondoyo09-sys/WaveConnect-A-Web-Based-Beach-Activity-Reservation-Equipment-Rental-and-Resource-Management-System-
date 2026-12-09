import { zodResolver } from '@hookform/resolvers/zod'
import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import type { Equipment } from '../api/customer'
import { Button } from './Button'
import { EquipmentImage } from './EquipmentImage'
import { Input, Select } from './FormFields'

const categories = ['surfboard', 'skimboard', 'mask', 'snorkel', 'fins', 'life_jacket', 'other'] as const
const formSchema = z.object({
  name: z.string().trim().min(1, 'Enter an equipment name.').max(255),
  category: z.enum(categories),
  rental_price: z.coerce.number().finite().min(0, 'Price must be zero or more.'),
  quantity_total: z.coerce.number().int().min(1, 'Add at least one unit.').max(1000000),
  low_stock_threshold: z.coerce.number().int().min(0).max(1000000),
  is_active: z.boolean(),
})

type EquipmentFormInput = z.input<typeof formSchema>
type EquipmentFormValues = z.output<typeof formSchema>

const blankValues: EquipmentFormValues = {
  name: '',
  category: 'other',
  rental_price: 0,
  quantity_total: 1,
  low_stock_threshold: 2,
  is_active: true,
}

const supportedImageTypes = new Set(['image/jpeg', 'image/png', 'image/webp'])

interface EquipmentEditorFormProps {
  equipment: Equipment | null
  isPending: boolean
  errorMessage?: string | null
  onCancel: () => void
  onSubmit: (data: FormData) => void
}

export function EquipmentEditorForm({
  equipment,
  errorMessage,
  isPending,
  onCancel,
  onSubmit,
}: EquipmentEditorFormProps) {
  const [imageFile, setImageFile] = useState<File | null>(null)
  const [previewUrl, setPreviewUrl] = useState<string | null>(null)
  const [removeImage, setRemoveImage] = useState(false)
  const [imageError, setImageError] = useState<string | null>(null)
  const form = useForm<EquipmentFormInput, undefined, EquipmentFormValues>({
    resolver: zodResolver(formSchema),
    defaultValues: equipment ? {
      name: equipment.name,
      category: categories.find((category) => category === equipment.category) ?? 'other',
      rental_price: Number(equipment.rental_price),
      quantity_total: equipment.quantity_total,
      low_stock_threshold: equipment.low_stock_threshold,
      is_active: equipment.is_active,
    } : blankValues,
  })

  useEffect(() => {
    if (!imageFile) {
      setPreviewUrl(null)
      return
    }

    const url = URL.createObjectURL(imageFile)
    setPreviewUrl(url)

    return () => URL.revokeObjectURL(url)
  }, [imageFile])

  const currentImage = previewUrl ?? (removeImage ? null : equipment?.image_url ?? null)

  function chooseImage(file: File | undefined, input: HTMLInputElement) {
    setImageError(null)
    if (!file) return

    if (!supportedImageTypes.has(file.type)) {
      setImageFile(null)
      setImageError('Choose a JPG, PNG, or WebP image.')
      input.value = ''
      return
    }

    if (file.size > 2 * 1024 * 1024) {
      setImageFile(null)
      setImageError('The image must be 2 MB or smaller.')
      input.value = ''
      return
    }

    setImageFile(file)
    setRemoveImage(false)
  }

  function submit(values: EquipmentFormValues) {
    const data = new FormData()
    Object.entries(values).forEach(([key, value]) => {
      data.set(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value))
    })

    if (equipment) data.set('_method', 'PUT')
    if (imageFile) data.set('image', imageFile)
    if (removeImage) data.set('remove_image', '1')

    onSubmit(data)
  }

  return (
    <form className="admin-form equipment-editor-form" noValidate onSubmit={form.handleSubmit(submit)}>
      <div className="admin-form-grid">
        <Input autoComplete="off" error={form.formState.errors.name?.message} label="Name" required {...form.register('name')} />
        <Select
          label="Category"
          options={categories.map((category) => ({
            label: category.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase()),
            value: category,
          }))}
          {...form.register('category')}
        />
        <Input error={form.formState.errors.rental_price?.message} label="Daily rental price (PHP)" min="0" required step="0.01" type="number" {...form.register('rental_price', { valueAsNumber: true })} />
        <Input error={form.formState.errors.quantity_total?.message} label="Total quantity" min="1" required type="number" {...form.register('quantity_total', { valueAsNumber: true })} />
        <Input error={form.formState.errors.low_stock_threshold?.message} label="Low stock threshold" min="0" required type="number" {...form.register('low_stock_threshold', { valueAsNumber: true })} />
        <label className="equipment-active-toggle">
          <input type="checkbox" {...form.register('is_active')} />
          <span>Available for rental</span>
        </label>
      </div>
      <Input
        accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
        error={imageError ?? undefined}
        hint="JPG, PNG, or WebP · maximum 2 MB."
        label="Equipment image"
        onChange={(event) => chooseImage(event.currentTarget.files?.[0], event.currentTarget)}
        type="file"
      />
      <div className="equipment-editor-preview">
        <EquipmentImage
          category={form.watch('category')}
          imageUrl={currentImage}
          name={form.watch('name') || 'Equipment preview'}
          variant="thumbnail"
        />
        <span className="equipment-editor-preview-label">{currentImage ? 'Image preview' : 'Category placeholder preview'}</span>
        {imageFile || (equipment?.image_url && !removeImage) ? (
          <Button
            disabled={isPending}
            onClick={() => {
              if (imageFile) {
                setImageFile(null)
                setRemoveImage(false)
              } else {
                setRemoveImage(true)
              }
            }}
            type="button"
            variant="outline"
          >
            Remove image
          </Button>
        ) : null}
      </div>
      {!currentImage && equipment?.image_url && removeImage ? (
        <Button onClick={() => setRemoveImage(false)} type="button" variant="ghost">Keep current image</Button>
      ) : null}
      {errorMessage ? <p className="form-alert" role="alert">{errorMessage}</p> : null}
      <div className="admin-modal-actions">
        <Button disabled={isPending} onClick={onCancel} type="button" variant="outline">Cancel</Button>
        <Button isLoading={isPending} type="submit">{equipment ? 'Save changes' : 'Add equipment'}</Button>
      </div>
    </form>
  )
}
