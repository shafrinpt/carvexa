import type { ReactNode } from 'react'
import { cn } from '@/lib/cn'
import { titleCase } from '@/lib/format'

type Tone = 'mint' | 'navy' | 'amber' | 'rose' | 'slate' | 'sky' | 'violet'
const tones: Record<Tone, string> = {
  mint: 'bg-mint-50 text-mint-600 ring-mint-400/30',
  navy: 'bg-navy-900 text-white ring-navy-900',
  amber: 'bg-amber-50 text-amber-700 ring-amber-500/25',
  rose: 'bg-rose-50 text-rose-700 ring-rose-500/25',
  slate: 'bg-slate-100 text-slate-600 ring-slate-400/25',
  sky: 'bg-sky-50 text-sky-700 ring-sky-500/25',
  violet: 'bg-violet-50 text-violet-700 ring-violet-500/25',
}

export function Badge({ tone = 'slate', children, className }: { tone?: Tone; children: ReactNode; className?: string }) {
  return <span className={cn('inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset', tones[tone], className)}>{children}</span>
}

const statusTone: Record<string, Tone> = {
  pending: 'amber', confirmed: 'sky', in_progress: 'violet', completed: 'mint', cancelled: 'rose', no_show: 'slate',
  unpaid: 'amber', paid: 'mint', partially_refunded: 'violet', refunded: 'slate', processed: 'mint', failed: 'rose',
  active: 'mint', expired: 'rose', new: 'sky', assigned: 'violet', quoted: 'amber', accepted: 'mint', converted: 'mint', closed: 'slate',
  sent: 'sky', rejected: 'rose', issued: 'mint', requested: 'sky', in_review: 'violet', renewed: 'mint',
  submitted: 'sky', under_review: 'violet', documents_required: 'amber', approved: 'mint', settled: 'mint', approved_review: 'mint',
}

export function StatusBadge({ status }: { status: string }) {
  return <Badge tone={statusTone[status] ?? 'slate'}>{titleCase(status)}</Badge>
}
