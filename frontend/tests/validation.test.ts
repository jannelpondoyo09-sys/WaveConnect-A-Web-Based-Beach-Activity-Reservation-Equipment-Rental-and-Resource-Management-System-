import { describe, expect, it } from 'vitest'
import { z } from 'zod'
import {
  confirmPassword,
  emailSchema,
  nameSchema,
  passwordSchema,
  phoneSchema,
} from '../src/lib/validation'

describe('shared form validation', () => {
  it('normalizes valid emails and rejects malformed addresses', () => {
    expect(emailSchema.parse('  USER+tag@example.com  ')).toBe('user+tag@example.com')
    expect(emailSchema.safeParse('user@localhost').success).toBe(false)
  })

  it('requires strong passwords and valid Filipino mobile numbers', () => {
    expect(passwordSchema.safeParse('Demo@1234!').success).toBe(true)
    expect(passwordSchema.safeParse('weakpassword').success).toBe(false)
    expect(passwordSchema.safeParse('Demo@1234!\n').success).toBe(false)
    expect(phoneSchema.safeParse('09171234567').success).toBe(true)
    expect(phoneSchema.safeParse('08171234567').success).toBe(false)
  })

  it('accepts supported names and requires confirmation to match', () => {
    expect(nameSchema.safeParse('Maria Dela-Cruz').success).toBe(true)
    expect(nameSchema.safeParse('Maria2').success).toBe(false)

    const schema = z.object({
      password: z.string(),
      password_confirmation: z.string(),
    }).superRefine(confirmPassword)
    expect(schema.safeParse({ password: 'Demo@1234!', password_confirmation: 'Demo@1234!' }).success).toBe(true)
    expect(schema.safeParse({ password: 'Demo@1234!', password_confirmation: 'Other@1234!' }).success).toBe(false)
  })
})
