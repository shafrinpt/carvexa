import { ChevronDown, Mail, MapPin, MessageCircle, Phone } from 'lucide-react'
import { useSettings } from '@/api/queries'
import { PageHero } from '@/components/layout/SiteLayout'
import { Spinner } from '@/components/ui/Feedback'

type Faq = { q: string; a: string }

export default function Contact() {
  const { data: s, isPending } = useSettings()
  const v = (k: string) => (s?.[k] as string) ?? ''
  const faqs = (s?.['content.faqs'] as Faq[]) ?? []
  const about = s?.['content.about'] as { title?: string; body?: string } | undefined
  return (
    <>
      <PageHero eyebrow="Contact" title="We’re here to help" subtitle={about?.body} />
      {isPending ? <Spinner /> : (
        <section className="py-14"><div className="container-x grid gap-10 lg:grid-cols-[380px_1fr]">
          <div className="space-y-3">
            {[[Phone, 'Call us', v('business.phone'), `tel:${v('business.phone')}`], [MessageCircle, 'WhatsApp', v('business.whatsapp'), `https://wa.me/${v('business.whatsapp').replace(/\D/g, '')}`],
              [Mail, 'Email', v('business.email'), `mailto:${v('business.email')}`], [MapPin, 'Visit', v('business.address'), v('business.map_url') || undefined]].filter(([, , val]) => val).map(([Icon, label, val, href]) => {
              const I = Icon as typeof Phone
              return (
                <a key={label as string} href={href as string | undefined} target={String(href).startsWith('http') ? '_blank' : undefined} rel="noreferrer" className="flex gap-4 rounded-2xl border border-slate-100 bg-white p-5 shadow-soft transition hover:border-mint-400">
                  <span className="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-mint-50 text-mint-600"><I className="h-5 w-5" /></span>
                  <span><span className="block text-xs font-semibold uppercase tracking-wider text-slate-400">{label as string}</span><span className="font-semibold">{val as string}</span></span>
                </a>
              )
            })}
          </div>
          <div>
            <h2 className="text-2xl font-extrabold">Frequently asked questions</h2>
            <div className="mt-5 space-y-3">
              {faqs.map((f) => (
                <details key={f.q} className="group rounded-2xl border border-slate-100 bg-white p-5 shadow-soft open:shadow-md">
                  <summary className="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold">{f.q}<ChevronDown className="h-5 w-5 shrink-0 text-slate-400 transition group-open:rotate-180" /></summary>
                  <p className="mt-3 text-sm leading-relaxed text-slate-600">{f.a}</p>
                </details>
              ))}
            </div>
          </div>
        </div></section>
      )}
    </>
  )
}
