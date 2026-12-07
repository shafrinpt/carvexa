import { useSettings } from '@/api/queries'
import { PageHero } from '@/components/layout/SiteLayout'
import { Spinner } from '@/components/ui/Feedback'

export default function Policies() {
  const { data: s, isPending } = useSettings()
  const sections = [['Cancellation & refunds', 'content.cancellation_policy'], ['Terms of service', 'content.terms'], ['Privacy policy', 'content.privacy']] as const
  return (
    <>
      <PageHero eyebrow="Policies" title="Terms & policies" />
      <section className="py-14"><div className="container-x max-w-3xl space-y-10">
        {isPending ? <Spinner /> : sections.map(([title, key]) => (
          <article key={key}><h2 className="text-xl font-extrabold">{title}</h2>
            <p className="mt-3 whitespace-pre-line text-slate-600">{(s?.[key] as string) || 'This policy will be published soon.'}</p></article>
        ))}
      </div></section>
    </>
  )
}
