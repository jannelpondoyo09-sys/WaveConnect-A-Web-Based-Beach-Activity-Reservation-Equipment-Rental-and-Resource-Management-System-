import { zodResolver } from '@hookform/resolvers/zod'
import { ArrowRight, Waves } from 'lucide-react'
import axios from 'axios'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'
import { z } from 'zod'
import { getApiErrorMessage, getApiFieldErrors } from '../api/errors'
import { Button } from '../components/Button'
import { Input, Select } from '../components/FormFields'
import { PasswordInput } from '../components/PasswordInput'
import { PasswordStrengthChecklist } from '../components/PasswordStrengthChecklist'
import { useAuth } from '../hooks/useAuth'
import type { UserRole } from '../lib/AuthContext'
import { useToast } from '../components/Toast'
import {
  confirmPassword,
  emailSchema,
  nameSchema,
  optionalNameSchema,
  passwordContainsIdentity,
  passwordSchema,
  phoneSchema,
  suffixSchema,
} from '../lib/validation'

const loginSchema = z.object({
  email: emailSchema,
  password: z.string().min(1, 'Enter your password.'),
})

type LoginValues = z.infer<typeof loginSchema>

interface ApiError {
  message?: string
  errors?: Record<string, string[]>
}

function homeForRole(role: UserRole): string {
  return role === 'admin' ? '/admin' : role === 'staff' ? '/staff' : '/customer'
}

function getAuthReturn(locationState: unknown) {
  const state = locationState as {
    from?: { pathname?: string }
    rentalDraft?: unknown
    bookingDraft?: unknown
  } | null
  const destinationState = {
    ...(state?.rentalDraft ? { rentalDraft: state.rentalDraft } : {}),
    ...(state?.bookingDraft ? { bookingDraft: state.bookingDraft } : {}),
  }

  return {
    pathname: state?.from?.pathname,
    state: Object.keys(destinationState).length ? destinationState : undefined,
  }
}

export function LoginPage() {
  const { clearError, error: authError, isLoading, login, user } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [formError, setFormError] = useState<string | null>(null)
  const {
    formState: { errors, isSubmitting },
    handleSubmit,
    register,
  } = useForm<LoginValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: '', password: '' },
  })

  if (!isLoading && user) {
    const authReturn = getAuthReturn(location.state)
    const destination = user.role === 'customer' ? authReturn.pathname ?? homeForRole(user.role) : homeForRole(user.role)
    return <Navigate replace state={user.role === 'customer' ? authReturn.state : undefined} to={destination} />
  }

  async function onSubmit(values: LoginValues) {
    setFormError(null)

    try {
      const signedInUser = await login(values)
      const authReturn = getAuthReturn(location.state)
      const destination = signedInUser.role === 'customer' ? authReturn.pathname ?? homeForRole(signedInUser.role) : homeForRole(signedInUser.role)
      navigate(destination, {
        replace: true,
        ...(signedInUser.role === 'customer' && authReturn.state ? { state: authReturn.state } : {}),
      })
    } catch (error: unknown) {
      if (axios.isAxiosError<ApiError>(error)) {
        const status = error.response?.status
        const message = status === 401
          ? 'Invalid email or password.'
          : !error.response
            ? 'Cannot reach the server. Check that the WaveConnect backend is running and try again.'
            : status !== undefined && status >= 500
              ? 'The sign-in service is temporarily unavailable. Please try again.'
              : error.response.data.message
        setFormError(message ?? 'Unable to sign in. Please check your details and try again.')
      } else {
        setFormError(error instanceof Error ? error.message : 'An unexpected sign-in error occurred.')
      }
    }
  }

  return (
    <section className="login-shell">
      <div className="login-card">
        <div className="login-mark"><Waves aria-hidden="true" size={25} /></div>
        <p className="eyebrow">Good to see you</p>
        <h1>Welcome back</h1>
        <p className="login-intro">Sign in to pick up where your next ocean day begins.</p>
        {formError || authError ? <div className="form-alert" role="alert">{formError ?? authError}</div> : null}
        <form
          className="login-form"
          noValidate
          onSubmit={(event) => {
            setFormError(null)
            clearError()
            void handleSubmit(onSubmit)(event)
          }}
        >
          <Input
            autoComplete="email"
            error={errors.email?.message}
            label="Email address"
            placeholder="you@example.com"
            type="email"
            {...register('email')}
          />
          <PasswordInput
            autoComplete="current-password"
            error={errors.password?.message}
            label="Password"
            placeholder="Enter your password"
            {...register('password')}
          />
          <Button className="login-submit" isLoading={isSubmitting} type="submit">
            Sign in <ArrowRight aria-hidden="true" size={17} />
          </Button>
        </form>
        <p className="login-note">New to WaveConnect? <Link state={location.state} to="/register">Create a customer account</Link>.</p>
      </div>
    </section>
  )
}

const registerSchema = z.object({
  first_name: nameSchema,
  middle_name: optionalNameSchema,
  last_name: nameSchema,
  suffix: suffixSchema,
  email: emailSchema,
  phone: phoneSchema,
  password: passwordSchema,
  password_confirmation: z.string().min(1, 'Confirm your password.'),
}).superRefine((values, context) => {
  confirmPassword(values, context)

  if (passwordContainsIdentity(values.password, values.email, values.first_name, values.last_name)) {
    context.addIssue({
      code: 'custom',
      path: ['password'],
      message: 'Your password must not contain your email name or first or last name.',
    })
  }
})

type RegisterValues = z.infer<typeof registerSchema>

export function RegisterPage() {
  const { isLoading, register: createAccount, user } = useAuth()
  const toast = useToast()
  const navigate = useNavigate()
  const location = useLocation()
  const [formError, setFormError] = useState<string | null>(null)
  const {
    formState: { errors, isSubmitting },
    handleSubmit,
    register,
    watch,
    setError,
  } = useForm<RegisterValues>({
    resolver: zodResolver(registerSchema),
    defaultValues: {
      first_name: '',
      middle_name: '',
      last_name: '',
      suffix: '',
      email: '',
      phone: '',
      password: '',
      password_confirmation: '',
    },
  })
  const passwordValue = watch('password')

  if (!isLoading && user) {
    const authReturn = getAuthReturn(location.state)
    return <Navigate replace state={authReturn.state} to={authReturn.pathname ?? homeForRole(user.role)} />
  }

  async function onSubmit(values: RegisterValues) {
    setFormError(null)

    try {
      const createdUser = await createAccount(values)
      toast.success(`Welcome to WaveConnect, ${createdUser.first_name}!`)
      const authReturn = getAuthReturn(location.state)
      navigate(authReturn.pathname ?? '/activities', {
        replace: true,
        ...(authReturn.state ? { state: authReturn.state } : {}),
      })
    } catch (error: unknown) {
      const fieldErrors = getApiFieldErrors(error)
      if (fieldErrors.first_name) setError('first_name', { message: fieldErrors.first_name })
      if (fieldErrors.middle_name) setError('middle_name', { message: fieldErrors.middle_name })
      if (fieldErrors.last_name) setError('last_name', { message: fieldErrors.last_name })
      if (fieldErrors.suffix) setError('suffix', { message: fieldErrors.suffix })
      if (fieldErrors.email) setError('email', { message: fieldErrors.email })
      if (fieldErrors.phone) setError('phone', { message: fieldErrors.phone })
      if (fieldErrors.password) setError('password', { message: fieldErrors.password })
      if (fieldErrors.password_confirmation) setError('password_confirmation', { message: fieldErrors.password_confirmation })
      setFormError(getApiErrorMessage(error, 'Unable to create your account. Please try again.'))
    }
  }

  return (
    <section className="login-shell">
      <div className="login-card">
        <div className="login-mark"><Waves aria-hidden="true" size={25} /></div>
        <p className="eyebrow">Your next ocean day</p>
        <h1>Create an account</h1>
        <p className="login-intro">Join WaveConnect to reserve activities and rent equipment.</p>
        {formError ? <div className="form-alert" role="alert">{formError}</div> : null}
        <form className="login-form" noValidate onSubmit={handleSubmit(onSubmit)}>
          <div className="name-fields-grid">
            <Input autoComplete="given-name" error={errors.first_name?.message} label="First name" required {...register('first_name')} />
            <Input autoComplete="additional-name" error={errors.middle_name?.message} label="Middle name (optional)" {...register('middle_name')} />
            <Input autoComplete="family-name" error={errors.last_name?.message} label="Last name" required {...register('last_name')} />
            <Select
              error={errors.suffix?.message}
              label="Suffix (optional)"
              options={[
                { label: 'None', value: '' },
                { label: 'Jr.', value: 'Jr.' },
                { label: 'Sr.', value: 'Sr.' },
                { label: 'II', value: 'II' },
                { label: 'III', value: 'III' },
                { label: 'IV', value: 'IV' },
                { label: 'V', value: 'V' },
              ]}
              {...register('suffix')}
            />
          </div>
          <Input autoComplete="email" error={errors.email?.message} label="Email address" type="email" {...register('email')} />
          <Input autoComplete="tel" error={errors.phone?.message} label="Phone number" type="tel" {...register('phone')} />
          <PasswordInput autoComplete="new-password" error={errors.password?.message} label="Password" {...register('password')} />
          <PasswordStrengthChecklist password={passwordValue ?? ''} />
          <PasswordInput
            autoComplete="new-password"
            error={errors.password_confirmation?.message}
            label="Confirm password"
            {...register('password_confirmation')}
          />
          <Button className="login-submit" isLoading={isSubmitting} type="submit">
            Create customer account <ArrowRight aria-hidden="true" size={17} />
          </Button>
        </form>
        <p className="login-note">Already have an account? <Link state={location.state} to="/login">Sign in</Link>.</p>
      </div>
    </section>
  )
}

