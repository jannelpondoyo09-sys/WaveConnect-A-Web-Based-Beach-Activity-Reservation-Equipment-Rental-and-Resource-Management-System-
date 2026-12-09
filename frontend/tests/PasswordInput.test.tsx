import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { PasswordInput } from '../src/components/PasswordInput'

describe('PasswordInput', () => {
  it('starts hidden and toggles visibility with the accessible button', async () => {
    render(<PasswordInput label="Password" />)
    const input = screen.getByLabelText('Password')
    const toggle = screen.getByRole('button', { name: 'Show password' })

    expect(input.getAttribute('type')).toBe('password')
    expect(toggle.getAttribute('aria-pressed')).toBe('false')

    const user = userEvent.setup()
    await user.click(toggle)
    expect(input.getAttribute('type')).toBe('text')
    const hideButton = screen.getByRole('button', { name: 'Hide password' })
    expect(hideButton.getAttribute('aria-pressed')).toBe('true')

    hideButton.focus()
    await user.keyboard('{Enter}')
    expect(input.getAttribute('type')).toBe('password')

    const showButton = screen.getByRole('button', { name: 'Show password' })
    showButton.focus()
    await user.keyboard(' ')
    expect(input.getAttribute('type')).toBe('text')

    await user.keyboard('{Enter}')
    expect(input.getAttribute('type')).toBe('password')
  })

  it('keeps input focus, value, and inline error when toggled', async () => {
    const user = userEvent.setup()
    render(<PasswordInput error="Use a stronger password." label="Password" value="Weak1!" readOnly />)
    const input = screen.getByLabelText('Password')
    input.focus()
    await user.click(screen.getByRole('button', { name: 'Show password' }))

    expect(document.activeElement).toBe(input)
    expect(input.getAttribute('value')).toBe('Weak1!')
    expect(screen.getByText('Use a stronger password.')).toBeTruthy()
  })
})
