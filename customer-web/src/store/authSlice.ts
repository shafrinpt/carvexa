import { createSlice, type PayloadAction } from '@reduxjs/toolkit'
import { tokenStore } from '@/lib/api'
import type { User } from '@/types'

interface AuthState { user: User | null; token: string | null; status: 'idle' | 'loading' | 'ready' }

const initialState: AuthState = { user: null, token: tokenStore.get(), status: tokenStore.get() ? 'loading' : 'ready' }

const authSlice = createSlice({
  name: 'auth',
  initialState,
  reducers: {
    signedIn(state, action: PayloadAction<{ token: string; user: User }>) {
      tokenStore.set(action.payload.token)
      state.token = action.payload.token
      state.user = action.payload.user
      state.status = 'ready'
    },
    userLoaded(state, action: PayloadAction<User>) {
      state.user = action.payload
      state.status = 'ready'
    },
    signedOut(state) {
      tokenStore.clear()
      state.user = null
      state.token = null
      state.status = 'ready'
    },
  },
})

export const { signedIn, userLoaded, signedOut } = authSlice.actions
export default authSlice.reducer
