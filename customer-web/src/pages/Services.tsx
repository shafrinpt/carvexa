import { Search } from 'lucide-react'
import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useCategories, useCategory, useServices } from '@/api/queries'
import { ServiceCard } from '@/components/Cards'
import { PageHero } from '@/components/layout/SiteLayout'
import { Input } from '@/components/ui/Form'
import { CardSkeleton, EmptyState, ErrorState } from '@/components/ui/Feedback'
import { cn } from '@/lib/cn'
import { photoFor, photos } from '@/lib/imagery'

/** /services and /services/category/:slug (Car wash, Maintenance, Detailing… are admin-managed categories). */
export default function Services() {
  const { slug } = useParams()
  const [search, setSearch] = useState('')
  const categories = useCategories()
  const category = useCategory(slug)
  const services = useServices({ category: slug, search: search.trim() || undefined })
  const icon = (catId: number) => categories.data?.find((c) => c.id === catId)?.icon

  return (
    <>
      <PageHero image={slug ? photoFor(slug) : photos.foamWash} eyebrow={slug ? 'Service category' : 'Our services'} title={slug ? (category.data?.name ?? '…') : 'Everything your car needs'}
        subtitle={slug ? (category.data?.description ?? category.data?.tagline) : 'Transparent, vehicle-based pricing. Pick a service and book a slot in seconds.'}>
        <div className="mt-8 max-w-md">
          <div className="relative"><Search className="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <Input aria-label="Search services" placeholder="Search services…" value={search} onChange={(e) => setSearch(e.target.value)} className="h-12 pl-10" /></div>
        </div>
      </PageHero>
      <section className="py-12">
        <div className="container-x">
          <div className="-mx-1 mb-8 flex gap-2 overflow-x-auto px-1 pb-1">
            <Link to="/services" className={cn('shrink-0 rounded-full px-4 py-2 text-sm font-semibold transition', !slug ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200')}>All</Link>
            {categories.data?.map((c) => (
              <Link key={c.id} to={`/services/category/${c.slug}`} className={cn('shrink-0 rounded-full px-4 py-2 text-sm font-semibold transition', slug === c.slug ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200')}>{c.name}</Link>
            ))}
          </div>
          {services.isError ? <ErrorState error={services.error} onRetry={() => services.refetch()} /> : (
            <div className={cn('grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 transition-opacity', services.isFetching && !services.isPending && 'opacity-60')}>
              {services.isPending ? <CardSkeleton count={8} /> : services.data?.length ? services.data.map((s) => <ServiceCard key={s.id} service={s} icon={icon(s.service_category_id)} />) : (
                <div className="col-span-full"><EmptyState title="No services found" text={search ? 'Try a different search term.' : 'Services in this category will appear here soon.'} /></div>
              )}
            </div>
          )}
        </div>
      </section>
    </>
  )
}
