import { Component, type ErrorInfo, type ReactNode } from 'react'

/** Last-resort UI so a rendering bug never leaves the customer with a blank screen. */
export class ErrorBoundary extends Component<{ children: ReactNode }, { error: Error | null }> {
  state = { error: null as Error | null }

  static getDerivedStateFromError(error: Error) {
    return { error }
  }

  componentDidCatch(error: Error, info: ErrorInfo) {
    console.error('Carvexa UI error', error, info.componentStack)
  }

  render() {
    if (!this.state.error) return this.props.children
    return (
      <div className="grid min-h-screen place-items-center bg-navy-900 px-6 text-center text-white">
        <div>
          <p className="text-sm font-semibold uppercase tracking-widest text-mint-400">Carvexa</p>
          <h1 className="mt-3 text-2xl font-bold">Something went wrong</h1>
          <p className="mt-2 max-w-md text-slate-400">An unexpected error occurred. Please reload the page — if it keeps happening, contact us.</p>
          <button onClick={() => window.location.assign('/')} className="mt-8 rounded-xl bg-mint-400 px-6 py-3 text-sm font-semibold text-navy-900">Back to home</button>
        </div>
      </div>
    )
  }
}
