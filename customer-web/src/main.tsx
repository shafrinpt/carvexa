import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Toaster } from 'react-hot-toast'
import { Provider } from 'react-redux'
import { BrowserRouter } from 'react-router-dom'
import App from './App'
import { ErrorBoundary } from './components/ErrorBoundary'
import { store } from './store'
import './index.css'

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30_000,
      refetchOnWindowFocus: false,
      retry: (count, err: unknown) => {
        const status = (err as { response?: { status?: number } })?.response?.status
        return !!(count < 2 && (!status || status >= 500))
      },
    },
  },
})

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <Provider store={store}>
      <QueryClientProvider client={queryClient}>
        <BrowserRouter>
          <ErrorBoundary>
            <App />
          </ErrorBoundary>
          <Toaster position="top-center" toastOptions={{ className: '!rounded-xl !text-sm !font-medium', success: { iconTheme: { primary: '#20D5AE', secondary: '#0B1628' } } }} />
        </BrowserRouter>
      </QueryClientProvider>
    </Provider>
  </StrictMode>,
)
