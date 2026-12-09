import { Check } from 'lucide-react'

export function Stepper({ steps, currentStep }: { steps: string[]; currentStep: number }) {
  return (
    <ol aria-label="Progress" className="stepper">
      {steps.map((step, index) => {
        const complete = index < currentStep
        const current = index === currentStep

        return (
          <li
            aria-current={current ? 'step' : undefined}
            className={`stepper-item ${complete ? 'is-complete' : ''} ${current ? 'is-current' : ''}`}
            key={step}
          >
            <span className="stepper-marker">
              {complete ? <Check aria-hidden="true" size={15} /> : index + 1}
            </span>
            <span>{step}</span>
          </li>
        )
      })}
    </ol>
  )
}
