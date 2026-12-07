import type { FieldValues, Path, UseFormSetError } from 'react-hook-form'
import toast from 'react-hot-toast'
import { apiError } from './api'

/** Maps Laravel 422 errors onto react-hook-form fields; toasts everything else. */
export function handleFormError<T extends FieldValues>(err: unknown, setError?: UseFormSetError<T>) {
  const e = apiError(err)
  if (e.errors && setError) {
    Object.entries(e.errors).forEach(([field, msgs]) => setError(field as Path<T>, { type: 'server', message: msgs[0] }))
    toast.error('Please fix the highlighted fields.')
  } else {
    toast.error(e.message)
  }
}
