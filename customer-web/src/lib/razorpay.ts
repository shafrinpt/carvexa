export interface RazorpayOrder {
  key: string; order_id: string; amount: number; currency: string; name: string; description: string
  prefill: { name?: string; email?: string; contact?: string | null }
}
export interface RazorpaySuccess { razorpay_order_id: string; razorpay_payment_id: string; razorpay_signature: string }

declare global {
  interface Window { Razorpay?: new (opts: Record<string, unknown>) => { open: () => void; on: (e: string, cb: (r: unknown) => void) => void } }
}

function loadScript(): Promise<void> {
  if (window.Razorpay) return Promise.resolve()
  return new Promise((resolve, reject) => {
    const s = document.createElement('script')
    s.src = 'https://checkout.razorpay.com/v1/checkout.js'
    s.onload = () => resolve()
    s.onerror = () => reject(new Error('Could not load the payment window. Check your connection.'))
    document.body.appendChild(s)
  })
}

/** Opens Razorpay Checkout; resolves with the signed response which MUST be verified by the backend. */
export async function openCheckout(order: RazorpayOrder): Promise<RazorpaySuccess> {
  await loadScript()
  return new Promise((resolve, reject) => {
    const rzp = new window.Razorpay!({
      key: order.key, order_id: order.order_id, amount: order.amount, currency: order.currency,
      name: order.name, description: order.description, prefill: order.prefill,
      theme: { color: '#20D5AE' },
      handler: (r: RazorpaySuccess) => resolve(r),
      modal: { ondismiss: () => reject(new Error('Payment cancelled.')) },
    })
    rzp.on('payment.failed', (r) => reject(new Error((r as { error?: { description?: string } }).error?.description ?? 'Payment failed.')))
    rzp.open()
  })
}
