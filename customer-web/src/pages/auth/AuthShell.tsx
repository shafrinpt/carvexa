import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { Logo } from '@/components/layout/Logo'
import { photos } from '@/lib/imagery'

export function AuthShell({ title, subtitle, children, footer }: { title: string; subtitle?: string; children: ReactNode; footer?: ReactNode }) {
  return (
    <div className="grid min-h-screen lg:grid-cols-2">
      <div className="relative hidden overflow-hidden bg-navy-900 p-12 text-white lg:flex lg:flex-col lg:justify-between">
        <img src={photos.detailingSpray} alt="" aria-hidden className="absolute inset-0 h-full w-full animate-kenburns object-cover opacity-60" />
        <div className="absolute inset-0 bg-gradient-to-t from-navy-900 via-navy-900/60 to-navy-900/70" />
        <div className="absolute -bottom-32 -left-32 h-96 w-96 rounded-full bg-mint-400/20 blur-3xl" />
        <Link to="/" className="relative"><Logo light tagline /></Link>
        <div className="relative">
          <h2 className="text-4xl font-extrabold leading-tight">Your car’s<br /><span className="text-gradient">favourite place.</span></h2>
          <p className="mt-4 max-w-sm text-slate-300">Book services, track progress live, download invoices and manage insurance — all from one account.</p>
        </div>
        <p className="relative text-xs text-slate-400">Secured with industry-standard encryption.</p>
      </div>
      <div className="flex items-center justify-center bg-surface px-4 py-12 sm:px-8">
        <div className="w-full max-w-md">
          <Link to="/" className="mb-8 inline-block lg:hidden"><Logo /></Link>
          <div className="rounded-3xl bg-white p-7 shadow-xl sm:p-9">
            <h1 className="text-2xl font-extrabold">{title}</h1>
            {subtitle && <p className="mt-1 text-sm text-slate-500">{subtitle}</p>}
            <div className="mt-7">{children}</div>
          </div>
          {footer && <div className="mt-6 text-center text-sm text-slate-600">{footer}</div>}
        </div>
      </div>
    </div>
  )
}
