import { FileText, Loader2, Lock, UploadCloud } from 'lucide-react'
import { useRef, useState } from 'react'
import toast from 'react-hot-toast'
import { api, apiError, downloadFile } from '@/lib/api'
import type { Media } from '@/types'

const kb = (b: number) => (b > 1024 * 1024 ? `${(b / 1024 / 1024).toFixed(1)} MB` : `${Math.round(b / 1024)} KB`)

/**
 * Uploads a confidential document to the backend (which stores it privately on Cloudinary).
 * Files are listed with download buttons that stream through the authenticated API.
 */
export function DocumentUpload({ collection, ownerType, ownerId, documents, onUploaded, accept = '.pdf,.jpg,.jpeg,.png', maxMb = 10 }: {
  collection: string; ownerType: string; ownerId: number; documents?: Media[]; onUploaded?: (m: Media) => void; accept?: string; maxMb?: number
}) {
  const input = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)

  const upload = async (file: File) => {
    if (file.size > maxMb * 1024 * 1024) return toast.error(`File must be under ${maxMb} MB.`)
    const fd = new FormData()
    fd.append('file', file); fd.append('collection', collection); fd.append('owner_type', ownerType); fd.append('owner_id', String(ownerId))
    setBusy(true)
    try {
      const { data } = await api.post('/media', fd)
      toast.success('Document uploaded securely.')
      onUploaded?.(data.data)
    } catch (e) {
      toast.error(apiError(e).message)
    } finally {
      setBusy(false)
      if (input.current) input.current.value = ''
    }
  }

  return (
    <div className="space-y-2">
      {documents?.map((d) => (
        <div key={d.id} className="flex items-center gap-3 rounded-xl border border-slate-100 bg-slate-50 px-3 py-2">
          <FileText className="h-4 w-4 text-slate-500" />
          <span className="min-w-0 flex-1 truncate text-sm">{d.original_filename}</span>
          <span className="text-xs text-slate-400">{kb(d.bytes)}</span>
          <button type="button" className="text-xs font-semibold text-mint-600 hover:underline" onClick={() => downloadFile(d.download_url, d.original_filename).catch((e) => toast.error(apiError(e).message))}>Download</button>
        </div>
      ))}
      <button type="button" disabled={busy} onClick={() => input.current?.click()} className="flex w-full items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-200 px-4 py-4 text-sm font-medium text-slate-500 transition hover:border-mint-400 hover:text-mint-600 disabled:opacity-60">
        {busy ? <Loader2 className="h-4 w-4 animate-spin" /> : <UploadCloud className="h-4 w-4" />}
        {busy ? 'Uploading…' : `Upload document (PDF/JPG/PNG, max ${maxMb} MB)`}
      </button>
      <p className="flex items-center gap-1.5 text-[11px] text-slate-400"><Lock className="h-3 w-3" />Stored privately. Only you and authorised Carvexa staff can access it.</p>
      <input ref={input} type="file" accept={accept} hidden onChange={(e) => e.target.files?.[0] && upload(e.target.files[0])} />
    </div>
  )
}
