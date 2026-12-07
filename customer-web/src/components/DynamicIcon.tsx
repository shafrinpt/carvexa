import * as Icons from 'lucide-react'
import type { LucideProps } from 'lucide-react'

/** Renders a lucide icon by name (names are admin-editable, so fall back safely). */
export function DynamicIcon({ name, ...props }: { name?: string | null } & Omit<LucideProps, 'name'>) {
  const Cmp = (name && (Icons as unknown as Record<string, React.ComponentType<LucideProps>>)[name]) || Icons.Car
  return <Cmp {...props} />
}
