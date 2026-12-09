import { useRef, useState, type KeyboardEvent } from 'react'

export interface TabItem {
  id: string
  label: string
  content: React.ReactNode
}

export function Tabs({
  items,
  label = 'Content sections',
  onChange,
}: {
  items: TabItem[]
  label?: string
  onChange?: (id: string) => void
}) {
  const [activeId, setActiveId] = useState(items[0]?.id ?? '')
  const tabRefs = useRef<Array<HTMLButtonElement | null>>([])
  const activeTab = items.find((item) => item.id === activeId) ?? items[0]

  function handleKeyDown(event: KeyboardEvent<HTMLButtonElement>, index: number) {
    const direction = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0

    if (event.key === 'Home') {
      event.preventDefault()
      tabRefs.current[0]?.focus()
      setActiveId(items[0]?.id ?? '')
      if (items[0]) onChange?.(items[0].id)
    } else if (event.key === 'End') {
      event.preventDefault()
      tabRefs.current[items.length - 1]?.focus()
      setActiveId(items[items.length - 1]?.id ?? '')
      const lastItem = items[items.length - 1]
      if (lastItem) onChange?.(lastItem.id)
    } else if (direction !== 0 && items.length > 0) {
      event.preventDefault()
      const nextIndex = (index + direction + items.length) % items.length
      tabRefs.current[nextIndex]?.focus()
      setActiveId(items[nextIndex].id)
      onChange?.(items[nextIndex].id)
    }
  }

  if (!activeTab) return null

  return (
    <div className="tabs">
      <div aria-label={label} className="tabs-list" role="tablist">
        {items.map((item, index) => (
          <button
            aria-controls={`${item.id}-panel`}
            aria-selected={item.id === activeTab.id}
            className="tab-button"
            id={`${item.id}-tab`}
            key={item.id}
            onClick={() => {
              setActiveId(item.id)
              onChange?.(item.id)
            }}
            onKeyDown={(event) => handleKeyDown(event, index)}
            ref={(element) => { tabRefs.current[index] = element }}
            role="tab"
            tabIndex={item.id === activeTab.id ? 0 : -1}
            type="button"
          >
            {item.label}
          </button>
        ))}
      </div>
      <section
        aria-labelledby={`${activeTab.id}-tab`}
        className="tabs-panel"
        id={`${activeTab.id}-panel`}
        role="tabpanel"
        tabIndex={0}
      >
        {activeTab.content}
      </section>
    </div>
  )
}
