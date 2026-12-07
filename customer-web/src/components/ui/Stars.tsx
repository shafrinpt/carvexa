import { Star } from 'lucide-react'
import { cn } from '@/lib/cn'

export function Stars({ value, size = 16, onChange }: { value: number; size?: number; onChange?: (v: number) => void }) {
  return (
    <div className="flex items-center gap-0.5" role={onChange ? 'radiogroup' : undefined} aria-label={`${value} out of 5`}>
      {[1, 2, 3, 4, 5].map((i) => (
        <button key={i} type="button" disabled={!onChange} onClick={() => onChange?.(i)} aria-label={`${i} star`} className={cn(!onChange && 'cursor-default')}>
          <Star style={{ width: size, height: size }} className={cn(i <= value ? 'fill-amber-400 text-amber-400' : 'text-slate-300', onChange && 'transition hover:scale-110')} />
        </button>
      ))}
    </div>
  )
}
