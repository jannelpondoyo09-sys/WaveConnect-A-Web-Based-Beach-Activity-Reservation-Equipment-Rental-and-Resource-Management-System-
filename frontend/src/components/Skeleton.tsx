interface SkeletonProps {
  width?: string
  height?: string
  rounded?: boolean
  className?: string
}

export function Skeleton({ className = '', height = '1rem', rounded = false, width = '100%' }: SkeletonProps) {
  return (
    <span
      aria-hidden="true"
      className={`skeleton ${rounded ? 'skeleton-rounded' : ''} ${className}`}
      style={{ width, height }}
    />
  )
}
