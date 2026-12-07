import { forwardRef, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes } from 'react'
import { cn } from '@/lib/cn'

const control = 'w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-navy-900 placeholder:text-slate-400 transition focus:outline-none focus:ring-4 disabled:bg-slate-50'
const ok = 'border-slate-200 focus:border-mint-400 focus:ring-mint-400/20'
const bad = 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/15'

export function Field({ label, error, hint, children, required, className }: { label?: string; error?: string; hint?: string; children: ReactNode; required?: boolean; className?: string }) {
  return (
    <label className={cn('block', className)}>
      {label && <span className="mb-1.5 block text-sm font-medium text-navy-800">{label}{required && <span className="text-rose-500"> *</span>}</span>}
      {children}
      {error ? <span role="alert" className="mt-1.5 block text-xs font-medium text-rose-600">{error}</span> : hint ? <span className="mt-1.5 block text-xs text-slate-500">{hint}</span> : null}
    </label>
  )
}

export const Input = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement> & { invalid?: boolean }>(function Input({ invalid, className, ...p }, ref) {
  return <input ref={ref} aria-invalid={invalid} className={cn(control, invalid ? bad : ok, className)} {...p} />
})

export const Select = forwardRef<HTMLSelectElement, SelectHTMLAttributes<HTMLSelectElement> & { invalid?: boolean }>(function Select({ invalid, className, children, ...p }, ref) {
  return <select ref={ref} aria-invalid={invalid} className={cn(control, 'appearance-none bg-[url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%2716%27 height=%2716%27 fill=%27none%27 stroke=%27%2364748b%27 stroke-width=%272%27%3E%3Cpath d=%27m4 6 4 4 4-4%27/%3E%3C/svg%3E")] bg-[right_0.75rem_center] bg-no-repeat pr-9', invalid ? bad : ok, className)} {...p}>{children}</select>
})

export const Textarea = forwardRef<HTMLTextAreaElement, TextareaHTMLAttributes<HTMLTextAreaElement> & { invalid?: boolean }>(function Textarea({ invalid, className, ...p }, ref) {
  return <textarea ref={ref} aria-invalid={invalid} className={cn(control, 'min-h-24', invalid ? bad : ok, className)} {...p} />
})

export function Checkbox({ label, ...p }: InputHTMLAttributes<HTMLInputElement> & { label: ReactNode }) {
  return (
    <label className="inline-flex cursor-pointer items-center gap-2.5 text-sm text-slate-600">
      <input type="checkbox" className="h-4 w-4 rounded border-slate-300 accent-mint-500" {...p} />
      {label}
    </label>
  )
}
