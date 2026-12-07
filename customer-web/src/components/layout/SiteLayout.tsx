import { useEffect } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import { Footer } from './Footer'
import { Navbar } from './Navbar'

export function SiteLayout() {
  const { pathname } = useLocation()
  useEffect(() => {
    window.scrollTo({ top: 0 })
  }, [pathname])
  return (
    <div className="flex min-h-screen flex-col">
      <Navbar />
      <main className="flex-1">
        <Outlet />
      </main>
      <Footer />
    </div>
  )
}

/** Navy page header used by inner pages (gives the fixed navbar contrast). */
export function PageHero({ eyebrow, title, subtitle, children }: { eyebrow?: string; title: string; subtitle?: string | null; children?: React.ReactNode }) {
  return (
    <section className="relative overflow-hidden bg-navy-900 pb-14 pt-32 text-white">
      <div className="grid-bg absolute inset-0" />
      <div className="pointer-events-none absolute -right-20 top-10 h-72 w-72 rounded-full bg-mint-400/20 blur-3xl" />
      <div className="container-x relative">
        {eyebrow && <p className="text-sm font-semibold uppercase tracking-widest text-mint-400">{eyebrow}</p>}
        <h1 className="mt-2 max-w-3xl text-3xl font-extrabold tracking-tight sm:text-5xl">{title}</h1>
        {subtitle && <p className="mt-4 max-w-2xl text-base text-slate-300 sm:text-lg">{subtitle}</p>}
        {children}
      </div>
    </section>
  )
}
