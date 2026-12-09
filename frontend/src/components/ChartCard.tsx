import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { Card } from './Card'
import { EmptyState } from './EmptyState'
import { Skeleton } from './Skeleton'

interface ChartCardProps {
  title: string
  description?: string
  data: Array<Record<string, string | number>>
  dataKey: string
  labelKey: string
  color?: string
  isLoading?: boolean
  error?: string
}

export function ChartCard({
  color = '#12A4A4',
  data,
  dataKey,
  description,
  error,
  isLoading = false,
  labelKey,
  title,
}: ChartCardProps) {
  return (
    <Card description={description} title={title}>
      {isLoading ? (
        <Skeleton className="chart-state-skeleton" height="14rem" />
      ) : error ? (
        <EmptyState description={error} title="Chart unavailable" />
      ) : data.length === 0 ? (
        <EmptyState description="Try another date range to see activity." title="No chart data yet" />
      ) : (
        <div aria-label={`${title} chart`} className="chart-container" role="img">
          <ResponsiveContainer height="100%" minHeight={220} width="100%">
            <BarChart data={data} margin={{ top: 10, right: 12, left: -18, bottom: 0 }}>
              <CartesianGrid stroke="#e8ecee" strokeDasharray="4 5" vertical={false} />
              <XAxis axisLine={false} dataKey={labelKey} tickLine={false} tick={{ fill: '#617481', fontSize: 12 }} />
              <YAxis axisLine={false} tickLine={false} tick={{ fill: '#617481', fontSize: 12 }} />
              <Tooltip
                contentStyle={{ border: '1px solid #e6ecef', borderRadius: 12, boxShadow: '0 12px 30px #0b3c5d12' }}
                cursor={{ fill: '#0b3c5d08' }}
              />
              <Bar dataKey={dataKey} fill={color} maxBarSize={38} radius={[7, 7, 0, 0]} />
            </BarChart>
          </ResponsiveContainer>
        </div>
      )}
    </Card>
  )
}
