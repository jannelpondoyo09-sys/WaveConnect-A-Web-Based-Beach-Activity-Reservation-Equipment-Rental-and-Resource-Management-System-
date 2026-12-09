import { Check, Circle } from 'lucide-react'
import { getPasswordRequirements } from '../lib/validation'

export function PasswordStrengthChecklist({ password }: { password: string }) {
  return (
    <ul aria-label="Password requirements" className="password-requirements">
      {getPasswordRequirements(password).map(({ id, label, met }) => {
        const Icon = met ? Check : Circle

        return (
          <li className={met ? 'password-requirement is-met' : 'password-requirement'} key={id}>
            <Icon aria-hidden="true" size={14} />
            <span>{label}</span>
          </li>
        )
      })}
    </ul>
  )
}
