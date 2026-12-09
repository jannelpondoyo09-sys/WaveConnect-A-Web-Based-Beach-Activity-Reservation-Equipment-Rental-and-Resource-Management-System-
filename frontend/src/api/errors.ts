import axios from 'axios'

interface ApiErrorBody {
  message?: string
  errors?: Record<string, string[] | string>
}

export function getApiErrorMessage(error: unknown, fallback: string): string {
  if (axios.isAxiosError<ApiErrorBody>(error)) {
    const errors = error.response?.data.errors
    const firstFieldError = errors
      ? Object.values(errors).flatMap((messages) => typeof messages === 'string' ? [messages] : messages)[0]
      : undefined

    return firstFieldError ?? error.response?.data.message ?? fallback
  }

  return error instanceof Error ? error.message : fallback
}

export function getApiFieldErrors(error: unknown): Record<string, string> {
  if (!axios.isAxiosError<ApiErrorBody>(error) || !error.response?.data.errors) return {}

  return Object.fromEntries(
    Object.entries(error.response.data.errors).flatMap(([field, messages]) => {
      const message = typeof messages === 'string' ? messages : messages[0]
      return message ? [[field, message]] : []
    }),
  )
}

export function getDuplicateEquipmentId(error: unknown): number | null {
  if (!axios.isAxiosError<ApiErrorBody>(error)) return null

  const message = error.response?.data.errors?.equipment
  const duplicateId = error.response?.data.errors?.equipment_id
  if (
    error.response?.status !== 409
    || !Array.isArray(message)
    || !message[0]?.includes('This equipment already exists.')
    || !Array.isArray(duplicateId)
  ) {
    return null
  }

  const id = Number(duplicateId[0])
  return Number.isInteger(id) && id > 0 ? id : null
}
