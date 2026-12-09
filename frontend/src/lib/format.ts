const pesoFormatter = new Intl.NumberFormat('en-PH', {
  style: 'currency',
  currency: 'PHP',
  maximumFractionDigits: 0,
})

export function formatCurrency(amount: string | number): string {
  return pesoFormatter.format(Number(amount))
}

export function formatType(value: string): string {
  return value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase())
}

export function localDateString(date: Date): string {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

export function beachDateString(date: Date, daysFromToday = 0): string {
  const dateParts = new Intl.DateTimeFormat('en', {
    day: '2-digit',
    month: '2-digit',
    timeZone: 'Asia/Manila',
    year: 'numeric',
  }).formatToParts(date)
  const values = Object.fromEntries(dateParts.map(({ type, value }) => [type, value]))
  const beachDate = new Date(Date.UTC(Number(values.year), Number(values.month) - 1, Number(values.day)))
  beachDate.setUTCDate(beachDate.getUTCDate() + daysFromToday)
  return beachDate.toISOString().slice(0, 10)
}

export function dateAfterDays(days: number): string {
  const date = new Date()
  date.setDate(date.getDate() + days)
  return localDateString(date)
}

export function formatScheduleTime(date: string, time: string): string {
  return new Intl.DateTimeFormat('en-PH', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(`${date}T${time}`))
}

export function formatScheduleRange(date: string, startTime: string, endTime: string): string {
  const format = new Intl.DateTimeFormat('en-PH', {
    dateStyle: 'medium',
  })
  const timeFormat = new Intl.DateTimeFormat('en-PH', {
    hour: 'numeric',
    minute: '2-digit',
  })
  const start = new Date(`${date}T${startTime}`)
  const end = new Date(`${date}T${endTime}`)
  return `${format.format(start)}, ${timeFormat.format(start)} to ${timeFormat.format(end)}`
}
