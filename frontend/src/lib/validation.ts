import { z } from 'zod'

export const EMAIL_PATTERN = /^[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}$/
export const PASSWORD_PATTERN = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9\s])\S{8,64}(?![\s\S])/u
export const NAME_PATTERN = /^[A-Za-z\u00C0-\u00FF]+([ '.\-][A-Za-z\u00C0-\u00FF]+)*\.?$/u
export const PHONE_PATTERN = /^(09|\+639)\d{9}$/

export const emailSchema = z.string()
  .trim()
  .toLowerCase()
  .regex(EMAIL_PATTERN, 'Enter a valid email address.')

export const passwordSchema = z.string()
  .regex(
    PASSWORD_PATTERN,
    'Use 8–64 characters with uppercase and lowercase letters, a number, and a special character. Do not use spaces.',
  )

export const nameSchema = z.string()
  .trim()
  .min(2, 'Enter at least 2 characters.')
  .max(50, 'Use 50 characters or fewer.')
  .regex(NAME_PATTERN, 'Use letters, spaces, hyphens, apostrophes, or periods only.')

export const optionalNameSchema = z.string()
  .trim()
  .refine((value) => value === '' || (value.length >= 2 && value.length <= 50 && NAME_PATTERN.test(value)), {
    message: 'Use 2–50 letters, spaces, hyphens, apostrophes, or periods.',
  })

export const phoneSchema = z.string()
  .trim()
  .regex(PHONE_PATTERN, 'Enter a Philippine mobile number, such as 09171234567 or +639171234567.')

export const optionalPhoneSchema = z.string()
  .trim()
  .refine((value) => value === '' || PHONE_PATTERN.test(value), {
    message: 'Enter a Philippine mobile number, such as 09171234567 or +639171234567.',
  })

export const suffixSchema = z.enum(['', 'Jr.', 'Sr.', 'II', 'III', 'IV', 'V'])
export type SuffixValue = z.infer<typeof suffixSchema>

export function confirmPassword(
  values: { password: string; password_confirmation: string },
  context: z.RefinementCtx,
): void {
  if (values.password !== values.password_confirmation) {
    context.addIssue({
      code: 'custom',
      path: ['password_confirmation'],
      message: 'Passwords do not match.',
    })
  }
}

export function passwordContainsIdentity(password: string, email: string, firstName: string, lastName: string): boolean {
  const identityParts = [email.split('@', 1)[0], firstName, lastName]
    .map((part) => part.trim().toLocaleLowerCase())
    .filter(Boolean)
  const normalizedPassword = password.toLocaleLowerCase()

  return identityParts.some((part) => normalizedPassword.includes(part))
}

export function getPasswordRequirements(password: string) {
  return [
    { id: 'length', label: '8–64 characters', met: password.length >= 8 && password.length <= 64 },
    { id: 'uppercase', label: 'At least one uppercase letter', met: /[A-Z]/.test(password) },
    { id: 'lowercase', label: 'At least one lowercase letter', met: /[a-z]/.test(password) },
    { id: 'number', label: 'At least one number', met: /\d/.test(password) },
    { id: 'special', label: 'At least one special character and no spaces', met: /[^A-Za-z0-9\s]/.test(password) && !/\s/.test(password) },
  ] as const
}
