import { Eye, LifeBuoy, PackageCheck, Waves } from 'lucide-react'
import { useEffect, useState } from 'react'
import { formatType } from '../lib/format'

interface EquipmentImageProps {
  imageUrl: string | null
  name: string
  category: string
  variant?: 'card' | 'thumbnail' | 'cart'
}

function iconForCategory(category: string) {
  if (category === 'surfboard' || category === 'skimboard' || category === 'fins') return Waves
  if (category === 'mask' || category === 'snorkel') return Eye
  if (category === 'life_jacket') return LifeBuoy

  return PackageCheck
}

export function EquipmentImage({
  category,
  imageUrl,
  name,
  variant = 'card',
}: EquipmentImageProps) {
  const [failed, setFailed] = useState(false)
  const CategoryIcon = iconForCategory(category)

  useEffect(() => setFailed(false), [imageUrl])

  return (
    <div className={`equipment-image equipment-image--${variant}`}>
      {imageUrl && !failed ? (
        <img alt={name} decoding="async" loading="lazy" onError={() => setFailed(true)} src={imageUrl} />
      ) : (
        <div
          aria-label={`${name}, ${formatType(category)} image placeholder`}
          className="equipment-image-placeholder"
          role="img"
        >
          <CategoryIcon aria-hidden="true" size={variant === 'card' ? 42 : 22} />
          {variant === 'card' ? <span>{formatType(category)}</span> : null}
        </div>
      )}
    </div>
  )
}
