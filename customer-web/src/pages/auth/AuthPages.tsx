import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import toast from 'react-hot-toast'
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { z } from 'zod'
import { Button } from '@/components/ui/Button'
import { Checkbox, Field, Input } from '@/components/ui/Form'
import { api } from '@/lib/api'
import { handleFormError } from '@/lib/forms'
import { signedIn } from '@/store/authSlice'
import { useAppDispatch } from '@/store'
import { AuthShell } from './AuthShell'

const password = z.string().min(8, 'At least 8 characters').regex(/[A-Za-z]/, 'Include a letter').regex(/\d/, 'Include a number')

const loginSchema = z.object({ email: z.email('Enter a valid email'), password: z.string().min(1, 'Password is required') })
type LoginForm = z.infer<typeof loginSchema>

export function LoginPage() {
  const dispatch = useAppDispatch()
  const navigate = useNavigate()
  const from = (useLocation().state as { from?: string } | null)?.from ?? '/account'
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<LoginForm>({ resolver: zodResolver(loginSchema) })

  const submit = handleSubmit(async (values) => {
    try {
      const { data } = await api.post('/auth/login', { ...values, portal: 'customer' })
      dispatch(signedIn(data.data))
      toast.success(`Welcome back, ${data.data.user.name.split(' ')[0]}!`)
      navigate(from, { replace: true })
    } catch (e) { handleFormError(e, setError) }
  })

  return (
    <AuthShell title="Welcome back" subtitle="Sign in to manage your bookings and vehicles." footer={<>New to Carvexa? <Link to="/register" className="font-semibold text-mint-600">Create an account</Link></>}>
      <form onSubmit={submit} className="space-y-4" noValidate>
        <Field label="Email" error={errors.email?.message}><Input type="email" autoComplete="email" invalid={!!errors.email} {...register('email')} /></Field>
        <Field label="Password" error={errors.password?.message}><Input type="password" autoComplete="current-password" invalid={!!errors.password} {...register('password')} /></Field>
        <div className="text-right"><Link to="/forgot-password" className="text-sm font-medium text-mint-600">Forgot password?</Link></div>
        <Button type="submit" size="lg" className="w-full" loading={isSubmitting}>Sign in</Button>
      </form>
    </AuthShell>
  )
}

const registerSchema = z.object({
  name: z.string().min(2, 'Enter your full name').max(120),
  email: z.email('Enter a valid email'),
  phone: z.string().regex(/^\+?[0-9]{10,15}$/, 'Enter a valid mobile number'),
  password,
  password_confirmation: z.string(),
  marketing_opt_in: z.boolean().optional(),
}).refine((d) => d.password === d.password_confirmation, { path: ['password_confirmation'], message: 'Passwords do not match' })
type RegisterForm = z.infer<typeof registerSchema>

export function RegisterPage() {
  const dispatch = useAppDispatch()
  const navigate = useNavigate()
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<RegisterForm>({ resolver: zodResolver(registerSchema) })
  const submit = handleSubmit(async (values) => {
    try {
      const { data } = await api.post('/auth/register', values)
      dispatch(signedIn(data.data))
      toast.success('Account created! Add your first vehicle to get started.')
      navigate('/account/vehicles?new=1', { replace: true })
    } catch (e) { handleFormError(e, setError) }
  })
  return (
    <AuthShell title="Create your account" subtitle="Takes less than a minute." footer={<>Already have an account? <Link to="/login" className="font-semibold text-mint-600">Sign in</Link></>}>
      <form onSubmit={submit} className="space-y-4" noValidate>
        <Field label="Full name" error={errors.name?.message}><Input autoComplete="name" invalid={!!errors.name} {...register('name')} /></Field>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Email" error={errors.email?.message}><Input type="email" autoComplete="email" invalid={!!errors.email} {...register('email')} /></Field>
          <Field label="Mobile" error={errors.phone?.message}><Input type="tel" autoComplete="tel" placeholder="9876543210" invalid={!!errors.phone} {...register('phone')} /></Field>
        </div>
        <Field label="Password" error={errors.password?.message} hint="8+ characters with a letter and a number"><Input type="password" autoComplete="new-password" invalid={!!errors.password} {...register('password')} /></Field>
        <Field label="Confirm password" error={errors.password_confirmation?.message}><Input type="password" autoComplete="new-password" invalid={!!errors.password_confirmation} {...register('password_confirmation')} /></Field>
        <Checkbox label="Send me offers and service reminders" {...register('marketing_opt_in')} />
        <Button type="submit" size="lg" className="w-full" loading={isSubmitting}>Create account</Button>
        <p className="text-center text-xs text-slate-500">By continuing you agree to our <Link to="/policies" className="underline">terms & policies</Link>.</p>
      </form>
    </AuthShell>
  )
}

export function ForgotPasswordPage() {
  const [sent, setSent] = useState(false)
  const { register, handleSubmit, formState: { errors, isSubmitting } } = useForm<{ email: string }>({ resolver: zodResolver(z.object({ email: z.email('Enter a valid email') })) })
  const submit = handleSubmit(async (v) => {
    try { await api.post('/auth/forgot-password', v); setSent(true) } catch (e) { handleFormError(e) }
  })
  return (
    <AuthShell title="Reset your password" subtitle="We’ll email you a secure reset link." footer={<Link to="/login" className="font-semibold text-mint-600">Back to sign in</Link>}>
      {sent ? <p className="rounded-xl bg-mint-50 p-4 text-sm text-mint-600">If an account exists for that email, a reset link is on its way. Check your inbox.</p> : (
        <form onSubmit={submit} className="space-y-4" noValidate>
          <Field label="Email" error={errors.email?.message}><Input type="email" invalid={!!errors.email} {...register('email')} /></Field>
          <Button type="submit" size="lg" className="w-full" loading={isSubmitting}>Send reset link</Button>
        </form>
      )}
    </AuthShell>
  )
}

const resetSchema = z.object({ password, password_confirmation: z.string() }).refine((d) => d.password === d.password_confirmation, { path: ['password_confirmation'], message: 'Passwords do not match' })

export function ResetPasswordPage() {
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<z.infer<typeof resetSchema>>({ resolver: zodResolver(resetSchema) })
  const submit = handleSubmit(async (v) => {
    try {
      await api.post('/auth/reset-password', { ...v, token: params.get('token'), email: params.get('email') })
      toast.success('Password updated. Please sign in.')
      navigate('/login')
    } catch (e) { handleFormError(e, setError) }
  })
  return (
    <AuthShell title="Choose a new password">
      <form onSubmit={submit} className="space-y-4" noValidate>
        <Field label="New password" error={errors.password?.message}><Input type="password" autoComplete="new-password" invalid={!!errors.password} {...register('password')} /></Field>
        <Field label="Confirm password" error={errors.password_confirmation?.message}><Input type="password" autoComplete="new-password" invalid={!!errors.password_confirmation} {...register('password_confirmation')} /></Field>
        <Button type="submit" size="lg" className="w-full" loading={isSubmitting}>Update password</Button>
      </form>
    </AuthShell>
  )
}
