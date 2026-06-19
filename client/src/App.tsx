import { useEffect, useState } from 'react'
import { api, getToken, ApiError } from './lib/api'
import { login, logout, me } from './lib/auth'
import type { ApiResource, Health, User } from './lib/types'
import './App.css'

export default function App() {
  const [health, setHealth] = useState<Health | null>(null)
  const [user, setUser] = useState<User | null>(null)
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState<string | null>(null)

  // Ping the public health endpoint on load to confirm API connectivity.
  useEffect(() => {
    api<ApiResource<Health>>('/health', { auth: false })
      .then((res) => setHealth(res.data))
      .catch(() => setHealth(null))
  }, [])

  // If a token is already stored, restore the session.
  useEffect(() => {
    if (getToken()) me().then(setUser).catch(() => setUser(null))
  }, [])

  async function handleLogin(e: React.FormEvent) {
    e.preventDefault()
    setError(null)
    try {
      setUser(await login(email, password))
      setPassword('')
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Login failed')
    }
  }

  async function handleLogout() {
    await logout()
    setUser(null)
  }

  return (
    <main style={{ maxWidth: 480, margin: '4rem auto', fontFamily: 'system-ui' }}>
      <h1>Church FMS</h1>
      <p style={{ color: '#666' }}>
        API:{' '}
        {health ? (
          <strong style={{ color: 'green' }}>
            {health.status} · {health.api_version}
          </strong>
        ) : (
          <strong style={{ color: 'crimson' }}>unreachable</strong>
        )}
      </p>

      {user ? (
        <section>
          <p>
            Signed in as <strong>{user.name}</strong> ({user.email})
          </p>
          <button onClick={handleLogout}>Log out</button>
        </section>
      ) : (
        <form onSubmit={handleLogin} style={{ display: 'grid', gap: 8 }}>
          <input
            type="email"
            placeholder="Email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            required
          />
          <input
            type="password"
            placeholder="Password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
          />
          <button type="submit">Sign in</button>
          {error && <p style={{ color: 'crimson' }}>{error}</p>}
        </form>
      )}
    </main>
  )
}
