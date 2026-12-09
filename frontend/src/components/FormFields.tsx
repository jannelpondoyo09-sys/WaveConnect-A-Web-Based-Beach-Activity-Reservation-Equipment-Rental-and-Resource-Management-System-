import {
  forwardRef,
  useId,
  type InputHTMLAttributes,
  type SelectHTMLAttributes,
  type TextareaHTMLAttributes,
} from 'react'

interface FieldLabels {
  label: string
  hint?: string
  error?: string
  id?: string
}

type InputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'id'> & FieldLabels

export const Input = forwardRef<HTMLInputElement, InputProps>(function Input(
  { label, hint, error, id, className = '', ...props },
  ref,
) {
  const generatedId = useId()
  const fieldId = id ?? generatedId
  const descriptionId = `${fieldId}-description`

  return (
    <div className="field">
      <label className="field-label" htmlFor={fieldId}>{label}</label>
      <input
        {...props}
        aria-describedby={error || hint ? descriptionId : undefined}
        aria-invalid={Boolean(error)}
        className={`field-control ${className}`}
        id={fieldId}
        ref={ref}
      />
      {error || hint ? (
        <p className={error ? 'field-message field-error' : 'field-message'} id={descriptionId}>
          {error ?? hint}
        </p>
      ) : null}
    </div>
  )
})

interface SelectOption {
  label: string
  value: string
  disabled?: boolean
}

type SelectProps = Omit<SelectHTMLAttributes<HTMLSelectElement>, 'id'> & FieldLabels & {
  options: SelectOption[]
}

export const Select = forwardRef<HTMLSelectElement, SelectProps>(function Select(
  { label, hint, error, id, options, className = '', ...props },
  ref,
) {
  const generatedId = useId()
  const fieldId = id ?? generatedId
  const descriptionId = `${fieldId}-description`

  return (
    <div className="field">
      <label className="field-label" htmlFor={fieldId}>{label}</label>
      <select
        {...props}
        aria-describedby={error || hint ? descriptionId : undefined}
        aria-invalid={Boolean(error)}
        className={`field-control ${className}`}
        id={fieldId}
        ref={ref}
      >
        {options.map((option) => (
          <option disabled={option.disabled} key={option.value} value={option.value}>
            {option.label}
          </option>
        ))}
      </select>
      {error || hint ? (
        <p className={error ? 'field-message field-error' : 'field-message'} id={descriptionId}>
          {error ?? hint}
        </p>
      ) : null}
    </div>
  )
})

type DatePickerProps = Omit<InputProps, 'type'>

export function DatePicker(props: DatePickerProps) {
  return <Input {...props} type="date" />
}

type TextareaProps = Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, 'id'> & FieldLabels

export const Textarea = forwardRef<HTMLTextAreaElement, TextareaProps>(function Textarea(
  { label, hint, error, id, className = '', ...props },
  ref,
) {
  const generatedId = useId()
  const fieldId = id ?? generatedId
  const descriptionId = `${fieldId}-description`

  return (
    <div className="field">
      <label className="field-label" htmlFor={fieldId}>{label}</label>
      <textarea
        {...props}
        aria-describedby={error || hint ? descriptionId : undefined}
        aria-invalid={Boolean(error)}
        className={`field-control field-textarea ${className}`}
        id={fieldId}
        ref={ref}
      />
      {error || hint ? (
        <p className={error ? 'field-message field-error' : 'field-message'} id={descriptionId}>
          {error ?? hint}
        </p>
      ) : null}
    </div>
  )
})
