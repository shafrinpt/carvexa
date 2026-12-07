import { useState } from 'react'
import { usePublicReviews } from '@/api/queries'
import { ReviewCard } from '@/components/Cards'
import { PageHero } from '@/components/layout/SiteLayout'
import { Button } from '@/components/ui/Button'
import { CardSkeleton, EmptyState, ErrorState } from '@/components/ui/Feedback'
import { photos } from '@/lib/imagery'

export default function Reviews() {
  const [page, setPage] = useState(1)
  const q = usePublicReviews(page)
  return (
    <>
      <PageHero image={photos.detailingWipe} eyebrow="Reviews" title="What our customers say" subtitle="Every review comes from a completed booking." />
      <section className="py-14"><div className="container-x">
        {q.isError ? <ErrorState error={q.error} onRetry={() => q.refetch()} /> : q.isPending ? <div className="grid gap-5 md:grid-cols-3"><CardSkeleton count={6} /></div> : !q.data.data.length ? <EmptyState title="No reviews yet" /> : (
          <>
            <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">{q.data.data.map((r) => <ReviewCard key={r.id} review={r} />)}</div>
            {q.data.last_page > 1 && (
              <div className="mt-10 flex items-center justify-center gap-3">
                <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>Previous</Button>
                <span className="text-sm text-slate-500">Page {q.data.current_page} of {q.data.last_page}</span>
                <Button variant="outline" size="sm" disabled={page >= q.data.last_page} onClick={() => setPage((p) => p + 1)}>Next</Button>
              </div>
            )}
          </>
        )}
      </div></section>
    </>
  )
}
