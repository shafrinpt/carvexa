import { TicketPercent } from 'lucide-react'
import { useOffers } from '@/api/queries'
import { OfferCard } from '@/components/Cards'
import { PageHero } from '@/components/layout/SiteLayout'
import { ButtonLink } from '@/components/ui/Button'
import { EmptyState, QueryState, Skeleton } from '@/components/ui/Feedback'
import { photos } from '@/lib/imagery'

export default function Offers() {
  const q = useOffers()
  return (
    <>
      <PageHero image={photos.blueSplash} eyebrow="Offers" title="Save on your next visit" subtitle="Apply a code at checkout — discounts are validated and applied automatically." />
      <section className="py-14"><div className="container-x">
        <QueryState query={q} skeleton={<div className="grid gap-5 md:grid-cols-2">{[0, 1, 2, 3].map((i) => <Skeleton key={i} className="h-40" />)}</div>}
          empty={(d) => d.length ? null : <EmptyState icon={<TicketPercent className="h-6 w-6" />} title="No active offers right now" text="Check back soon — we run seasonal deals regularly." action={<ButtonLink to="/services">Browse services</ButtonLink>} />}>
          {(d) => <div className="grid gap-5 md:grid-cols-2">{d.map((o) => <OfferCard key={o.id} offer={o} />)}</div>}
        </QueryState>
      </div></section>
    </>
  )
}
