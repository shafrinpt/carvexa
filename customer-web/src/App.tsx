import { useQueryClient } from '@tanstack/react-query'
import { lazy, Suspense, useEffect } from 'react'
import { Route, Routes, useNavigate } from 'react-router-dom'
import { AccountLayout } from '@/components/layout/AccountLayout'
import { RequireAuth } from '@/components/layout/RequireAuth'
import { SiteLayout } from '@/components/layout/SiteLayout'
import { Spinner } from '@/components/ui/Feedback'
import { api, setUnauthorizedHandler } from '@/lib/api'
import { disconnectEcho, getEcho } from '@/lib/realtime'
import { signedOut, userLoaded } from '@/store/authSlice'
import { useAppDispatch, useAppSelector } from '@/store'
import Home from '@/pages/Home'

const Services = lazy(() => import('@/pages/Services'))
const ServiceDetail = lazy(() => import('@/pages/ServiceDetail'))
const Packages = lazy(() => import('@/pages/Packages').then((m) => ({ default: m.PackagesPage })))
const PackageDetail = lazy(() => import('@/pages/Packages').then((m) => ({ default: m.PackageDetailPage })))
const Offers = lazy(() => import('@/pages/Offers'))
const Reviews = lazy(() => import('@/pages/Reviews'))
const Insurance = lazy(() => import('@/pages/Insurance'))
const Contact = lazy(() => import('@/pages/Contact'))
const Policies = lazy(() => import('@/pages/Policies'))
const NotFound = lazy(() => import('@/pages/NotFound'))
const Book = lazy(() => import('@/pages/Book'))
const Auth = { Login: lazy(() => import('@/pages/auth/AuthPages').then((m) => ({ default: m.LoginPage }))), Register: lazy(() => import('@/pages/auth/AuthPages').then((m) => ({ default: m.RegisterPage }))), Forgot: lazy(() => import('@/pages/auth/AuthPages').then((m) => ({ default: m.ForgotPasswordPage }))), Reset: lazy(() => import('@/pages/auth/AuthPages').then((m) => ({ default: m.ResetPasswordPage }))) }
const Overview = lazy(() => import('@/pages/account/Overview'))
const Bookings = lazy(() => import('@/pages/account/Bookings'))
const BookingDetail = lazy(() => import('@/pages/account/BookingDetail'))
const Vehicles = lazy(() => import('@/pages/account/Vehicles'))
const InsuranceAccount = lazy(() => import('@/pages/account/Insurance'))
const Misc = { Notifications: lazy(() => import('@/pages/account/Misc').then((m) => ({ default: m.NotificationsPage }))), Reviews: lazy(() => import('@/pages/account/Misc').then((m) => ({ default: m.MyReviewsPage }))), Profile: lazy(() => import('@/pages/account/Misc').then((m) => ({ default: m.ProfilePage }))) }

function useSession() {
  const dispatch = useAppDispatch()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const { token, user } = useAppSelector((s) => s.auth)

  useEffect(() => {
    setUnauthorizedHandler(() => { dispatch(signedOut()); qc.clear(); navigate('/login') })
  }, [dispatch, navigate, qc])

  useEffect(() => {
    if (token && !user) {
      api.get('/auth/me').then((r) => dispatch(userLoaded(r.data.data))).catch(() => dispatch(signedOut()))
    }
  }, [token, user, dispatch])

  // Real-time booking/notification updates when Pusher is configured.
  useEffect(() => {
    if (!user) return
    const echo = getEcho()
    if (!echo) return
    const ch = echo.private(`users.${user.id}`)
    ch.listen('.booking.changed', (e: { id: number }) => { qc.invalidateQueries({ queryKey: ['booking', String(e.id)] }); qc.invalidateQueries({ queryKey: ['bookings'] }) })
    ch.notification(() => qc.invalidateQueries({ queryKey: ['notifications'] }))
    return () => { echo.leave(`users.${user.id}`); disconnectEcho() }
  }, [user, qc])
}

export default function App() {
  useSession()
  return (
    <Suspense fallback={<div className="pt-32"><Spinner /></div>}>
      <Routes>
        <Route path="/login" element={<Auth.Login />} />
        <Route path="/register" element={<Auth.Register />} />
        <Route path="/forgot-password" element={<Auth.Forgot />} />
        <Route path="/reset-password" element={<Auth.Reset />} />
        <Route element={<SiteLayout />}>
          <Route index element={<Home />} />
          <Route path="services" element={<Services />} />
          <Route path="services/category/:slug" element={<Services />} />
          <Route path="services/:slug" element={<ServiceDetail />} />
          <Route path="packages" element={<Packages />} />
          <Route path="packages/:slug" element={<PackageDetail />} />
          <Route path="offers" element={<Offers />} />
          <Route path="reviews" element={<Reviews />} />
          <Route path="insurance" element={<Insurance />} />
          <Route path="contact" element={<Contact />} />
          <Route path="policies" element={<Policies />} />
          <Route element={<RequireAuth />}>
            <Route path="book" element={<Book />} />
            <Route path="account" element={<AccountLayout />}>
              <Route index element={<Overview />} />
              <Route path="bookings" element={<Bookings />} />
              <Route path="bookings/:id" element={<BookingDetail />} />
              <Route path="vehicles" element={<Vehicles />} />
              <Route path="insurance" element={<InsuranceAccount />} />
              <Route path="reviews" element={<Misc.Reviews />} />
              <Route path="notifications" element={<Misc.Notifications />} />
              <Route path="profile" element={<Misc.Profile />} />
            </Route>
          </Route>
          <Route path="*" element={<NotFound />} />
        </Route>
      </Routes>
    </Suspense>
  )
}
