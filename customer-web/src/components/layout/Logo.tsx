import { cn } from '@/lib/cn'

/** Carvexa mark: an open "C" (wheel arc) with an emerald speed line — "everything your car needs" moving forward. */
export function LogoMark({ className }: { className?: string }) {
  return (
    <svg viewBox="0 0 64 64" className={cn('h-9 w-9', className)} aria-hidden>
      <rect width="64" height="64" rx="16" fill="#0B1628" />
      <path d="M44.5 21.5A16 16 0 1 0 44.5 42.5" fill="none" stroke="#fff" strokeWidth="6" strokeLinecap="round" />
      <path d="M30 32h20" stroke="#20D5AE" strokeWidth="6" strokeLinecap="round" />
      <circle cx="50" cy="32" r="3" fill="#20D5AE" />
    </svg>
  )
}

export function Logo({ light = false, tagline = false, className }: { light?: boolean; tagline?: boolean; className?: string }) {
  return (
    <span className={cn('inline-flex items-center gap-2.5', className)}>
      <LogoMark className={light ? 'ring-1 ring-white/15 rounded-[10px]' : undefined} />
      <span className="leading-none">
        <span className={cn('block text-xl font-extrabold tracking-tight', light ? 'text-white' : 'text-navy-900')}>Car<span className="text-mint-400">vexa</span></span>
        {tagline && <span className={cn('mt-1 block text-[10px] font-medium tracking-wide', light ? 'text-slate-400' : 'text-slate-500')}>Everything your car needs.</span>}
      </span>
    </span>
  )
}
