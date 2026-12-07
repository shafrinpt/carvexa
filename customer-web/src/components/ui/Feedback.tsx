import { AlertTriangle, Inbox, Loader2, RefreshCw } from 'lucide-react'
import type { ReactNode } from 'react'
import { cn } from '@/lib/cn'
import { apiError } from '@/lib/api'
import { Button } from './Button'

export function Skeleton({ className }: { className?: string }) {
  return <div className={cn('relative overflow-hidden rounded-xl bg-slate-200/70', className)}><div className="absolute inset-0 -translate-x-full animate-shimmer bg-gradient-to-r from-transparent via-white/60 to-transparent" /></div>
}

export function CardSkeleton({ count = 3 }: { count?: number }) {
  return (
    <>
      {Array.from({ length: count }).map((_, i) => (
        <div key={i} className="rounded-2xl border border-slate-100 bg-white p-4 shadow-soft">
          <Skeleton className="h-40 w-full" />
          <Skeleton className="mt-4 h-5 w-2/3" />
          <Skeleton className="mt-2 h-4 w-full" />
          <Skeleton className="mt-6 h-10 w-full" />
        </div>
      ))}
    </>
  )
}

export function Spinner({ label = 'Loading…' }: { label?: string }) {
  return <div className="flex items-center justify-center gap-2 py-16 text-sm text-slate-500"><Loader2 className="h-5 w-5 animate-spin text-mint-500" />{label}</div>
}

export function EmptyState({ icon, title, text, action }: { icon?: ReactNode; title: string; text?: string; action?: ReactNode }) {
  return (
    <div className="flex flex-col items-center rounded-2xl border border-dashed border-slate-200 bg-white px-6 py-14 text-center">
      <div className="mb-4 grid h-14 w-14 place-items-center rounded-2xl bg-mint-50 text-mint-600">{icon ?? <Inbox className="h-6 w-6" />}</div>
      <h3 className="text-base font-semibold text-navy-900">{title}</h3>
      {text && <p className="mt-1 max-w-sm text-sm text-slate-500">{text}</p>}
      {action && <div className="mt-5">{action}</div>}
    </div>
  )
}

export function ErrorState({ error, onRetry, title = 'We couldn’t load this' }: { error?: unknown; onRetry?: () => void; title?: string }) {
  return (
    <div className="flex flex-col items-center rounded-2xl border border-rose-100 bg-rose-50/60 px-6 py-12 text-center">
      <div className="mb-3 grid h-12 w-12 place-items-center rounded-2xl bg-rose-100 text-rose-600"><AlertTriangle className="h-5 w-5" /></div>
      <h3 className="font-semibold text-navy-900">{title}</h3>
      <p className="mt-1 max-w-md text-sm text-slate-600">{apiError(error).message}</p>
      {onRetry && <Button variant="outline" size="sm" className="mt-4" onClick={onRetry} icon={<RefreshCw className="h-4 w-4" />}>Try again</Button>}
    </div>
  )
}

/** Renders loading / error / empty / content consistently for TanStack queries. */
export function QueryState<T>({ query, skeleton, empty, children }: {
  query: { isPending: boolean; isError: boolean; error: unknown; data: T | undefined; refetch: () => unknown }
  skeleton?: ReactNode; empty?: (d: T) => ReactNode | null; children: (d: T) => ReactNode
}) {
  if (query.isPending) return <>{skeleton ?? <Spinner />}</>
  if (query.isError || query.data === undefined) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  const e = empty?.(query.data)
  return <>{e ?? children(query.data)}</>
}
