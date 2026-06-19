import { api, setToken } from './api'
import type { ApiResource, LoginResponse, User } from './types'

export async function login(email: string, password: string): Promise<User> {
  const res = await api<ApiResource<LoginResponse>>('/auth/login', {
    method: 'POST',
    auth: false,
    body: { email, password, device_name: 'spa' },
  })
  setToken(res.data.token)
  return res.data.user
}

export async function me(): Promise<User> {
  const res = await api<ApiResource<User>>('/auth/me')
  return res.data
}

export async function logout(): Promise<void> {
  try {
    await api('/auth/logout', { method: 'POST' })
  } finally {
    setToken(null)
  }
}
