// Shapes returned by the API (mirrors the V1 API Resources). The backend wraps
// single resources in a `data` envelope.

export interface ApiResource<T> {
  data: T
}

export interface User {
  id: number
  name: string
  email: string
  created_at: string | null
}

export interface LoginResponse {
  token: string
  token_type: string
  user: User
}

export interface Health {
  status: string
  app: string
  api_version: string
  time: string
}

export type JobState = 'queued' | 'processing' | 'completed' | 'failed'

export interface JobStatus {
  id: string
  type: string
  status: JobState
  progress: number
  result: unknown | null
  error: string | null
  started_at: string | null
  finished_at: string | null
}
