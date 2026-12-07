import { BellRing, FileLock2, HandHelping, ShieldCheck } from 'lucide-react'
import { useHome } from '@/api/queries'
import { PageHero } from '@/components/layout/SiteLayout'
import { ButtonLink } from '@/components/ui/Button'
import { useAppSelector } from '@/store'
import { photos } from '@/lib/imagery'

export default function InsurancePage() {
  const user = useAppSelector((s) => s.auth.user)
  const home = useHome()
  const partners = home.data?.insurance_partners ?? []
  const to = user ? '/account/insurance' : '/login'
  return (
    <>
      <PageHero image={photos.blueSplash} eyebrow="Car insurance" title="Insurance, minus the hassle" subtitle="Compare quotes from licensed partners, keep every policy in one secure vault and get reminded before anything lapses.">
        <div className="mt-8 flex flex-wrap gap-3"><ButtonLink to={to} size="lg">Get a quote</ButtonLink><ButtonLink to={to} size="lg" variant="light">Add an existing policy</ButtonLink></div>
      </PageHero>
      <section className="py-16"><div className="container-x grid gap-5 md:grid-cols-2 lg:grid-cols-4">
        {[
          [ShieldCheck, 'Licensed partners only', 'Quotations and policies are issued exclusively by authorised, IRDAI-licensed insurance partners.'],
          [BellRing, 'Automatic reminders', 'We notify you 30, 15, 7 and 1 day before your policy expires.'],
          [FileLock2, 'Private document vault', 'Policies and RCs are stored privately and only shared with authorised staff.'],
          [HandHelping, 'Claim assistance', 'Raise a claim request and our team will guide you through surveys and paperwork.'],
        ].map(([Icon, t, d]) => {
          const I = Icon as typeof ShieldCheck
          return <div key={t as string} className="rounded-2xl border border-slate-100 p-6 shadow-soft"><I className="h-8 w-8 text-mint-500" /><h3 className="mt-4 font-bold">{t as string}</h3><p className="mt-1 text-sm text-slate-500">{d as string}</p></div>
        })}
      </div></section>
      {!!partners.length && (
        <section className="bg-surface py-14"><div className="container-x text-center">
          <p className="text-sm font-semibold uppercase tracking-widest text-slate-500">Our authorised partners</p>
          <div className="mt-6 flex flex-wrap justify-center gap-3">{partners.map((p) => <span key={p.id} className="rounded-xl bg-white px-5 py-3 text-sm font-bold shadow-soft">{p.name}</span>)}</div>
          <p className="mx-auto mt-6 max-w-2xl text-xs text-slate-500">Carvexa is a facilitator and does not underwrite insurance. Insurance is the subject matter of solicitation; please read policy documents carefully.</p>
        </div></section>
      )}
    </>
  )
}
