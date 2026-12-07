import { useEffect } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import { Footer } from './Footer'
import { Navbar } from './Navbar'
import { photos } from '@/lib/imagery'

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
export function PageHero({ eyebrow, title, subtitle, children, image = photos.washTunnel }: { eyebrow?: string; title: string; subtitle?: string | null; children?: React.ReactNode; image?: string | null }) {
  return (
    <section className="relative overflow-hidden bg-navy-900 pb-16 pt-36 text-white sm:pb-20 sm:pt-40">
      {image && (
        <img src={image} alt="" aria-hidden className="absolute inset-0 h-full w-full animate-kenburns object-cover opacity-45" />
      )}
      <div className="absolute inset-0 bg-gradient-to-r from-navy-900 via-navy-900/85 to-navy-900/30" />
      <div className="absolute inset-x-0 bottom-0 h-24 bg-gradient-to-t from-navy-900/80 to-transparent" />
      <div className="grid-bg absolute inset-0 opacity-60" />
      <div className="pointer-events-none absolute -right-20 top-10 h-72 w-72 rounded-full bg-mint-400/20 blur-3xl" />
      <div className="container-x relative">
        {eyebrow && <p className="inline-flex items-center gap-2 text-sm font-semibold uppercase tracking-widest text-mint-400"><span className="h-px w-8 bg-mint-400" />{eyebrow}</p>}
        <h1 className="mt-3 max-w-3xl text-3xl font-extrabold tracking-tight sm:text-5xl">{title}</h1>
        {subtitle && <p className="mt-4 max-w-2xl text-base text-slate-300 sm:text-lg">{subtitle}</p>}
        {children}
      </div>
    </section>
  )
}
