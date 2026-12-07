import { ButtonLink } from '@/components/ui/Button'

export default function NotFound() {
  return (
    <div className="grid min-h-[70vh] place-items-center bg-navy-900 px-6 pt-20 text-center text-white">
      <div><p className="text-8xl font-extrabold text-mint-400">404</p><h1 className="mt-4 text-2xl font-bold">This road doesn’t go anywhere</h1>
        <p className="mt-2 text-slate-400">The page you’re looking for has moved or doesn’t exist.</p><ButtonLink to="/" className="mt-8">Back to home</ButtonLink></div>
    </div>
  )
}
