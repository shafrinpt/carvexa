import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useAppSelector } from '@/store'
import { Spinner } from '../ui/Feedback'

export function RequireAuth() {
  const { user, status } = useAppSelector((s) => s.auth)
  const location = useLocation()
  if (status === 'loading') return <div className="pt-32"><Spinner label="Checking your session…" /></div>
  if (!user) return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />
  return <Outlet />
}
