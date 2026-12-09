import { useQuery } from '@tanstack/react-query'
import { CalendarDays, Download, TrendingDown, TrendingUp } from 'lucide-react'
import { useState } from 'react'
import {
  CartesianGrid,
  Cell,
  Line,
  LineChart,
  Pie,
  PieChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts'
import { downloadRevenueCsv, getRevenueReport } from '../api/admin'
import { formatCurrency, localDateString } from '../lib/format'
import { Button } from './Button'
import { Card } from './Card'
import { DatePicker, Select } from './FormFields'
import { QueryError } from './QueryError'
import { Skeleton } from './Skeleton'
import { useToast } from './Toast'

const sourceColors = ['#12A4A4', '#ef8b67', '#4986a8', '#e3b94f']
const groupOptions = [
  { label: 'Daily', value: 'day' },
  { label: 'Weekly', value: 'week' },
  { label: 'Monthly', value: 'month' },
]

function percentageLabel(change: number | null): string {
  if (change === null) return 'New this period'
  if (change === 0) return 'No change vs previous period'
  return `${change > 0 ? '↑' : '↓'} ${Math.abs(change)}% vs previous period`
}

export function AdminRevenueReport() {
  const toast = useToast()
  const today = localDateString(new Date())
  const [from, setFrom] = useState(() => `${today.slice(0, 7)}-01`)
  const [to, setTo] = useState(today)
  const [groupBy, setGroupBy] = useState<'day' | 'week' | 'month'>('day')
  const reportQuery = useQuery({
    queryKey: ['admin-revenue-report', from, to, groupBy],
    queryFn: () => getRevenueReport({ from, to, group_by: groupBy }),
    enabled: Boolean(from && to && from <= to),
  })

  const report = reportQuery.data
  const trendCards = [
    { key: 'today', label: 'Today' },
    { key: 'this_week', label: 'This week' },
    { key: 'this_month', label: 'This month' },
  ] as const
  const chartData = (report?.time_series ?? []).map((row) => ({
    ...row,
    rentals: Number(row.rentals),
    activity_reservations: Number(row.activity_reservations),
    late_fees: Number(row.late_fees),
    damage_fees: Number(row.damage_fees),
    net_revenue: Number(row.net_revenue),
  }))
  const sourceData = report ? [
    { name: 'Rentals', value: Number(report.totals.rental_revenue) },
    { name: 'Activity reservations', value: Number(report.totals.activity_reservation_revenue) },
    { name: 'Late fees', value: Number(report.totals.late_fees) },
    { name: 'Damage fees', value: Number(report.totals.damage_fees) },
  ].filter((source) => source.value > 0) : []

  async function exportCsv() {
    try {
      await downloadRevenueCsv({ from, to, group_by: groupBy })
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'Could not export the revenue report.')
    }
  }

  return (
    <section aria-labelledby="admin-revenue-title" className="admin-revenue-section">
      <header className="admin-revenue-heading">
        <div>
          <p className="eyebrow">Admin-only financial reporting</p>
          <h2 id="admin-revenue-title">Revenue report</h2>
          <p>Only confirmed payments and collected fees are counted.</p>
        </div>
        <Button
          disabled={!from || !to || from > to}
          leadingIcon={<Download aria-hidden="true" size={16} />}
          onClick={() => void exportCsv()}
          variant="outline"
        >
          Export CSV
        </Button>
      </header>

      <div aria-label="Revenue report filters" className="admin-revenue-filters">
        <DatePicker label="From" max={to || undefined} onChange={(event) => setFrom(event.target.value)} value={from} />
        <DatePicker label="To" min={from || undefined} onChange={(event) => setTo(event.target.value)} value={to} />
        <Select label="Group by" onChange={(event) => setGroupBy(event.target.value as typeof groupBy)} options={groupOptions} value={groupBy} />
      </div>

      {from > to ? (
        <p className="admin-revenue-filter-error" role="alert">Start date must be on or before end date.</p>
      ) : reportQuery.isError ? (
        <QueryError error={reportQuery.error} onRetry={() => void reportQuery.refetch()} title="Revenue data could not be loaded." />
      ) : (
        <>
          <div aria-label="Revenue today, this week, and this month" className="admin-revenue-kpis">
            {trendCards.map(({ key, label }) => {
              const kpi = report?.kpis[key]
              const change = kpi?.change_percent ?? 0
              const TrendIcon = change < 0 ? TrendingDown : TrendingUp
              return (
                <article aria-busy={reportQuery.isLoading} className="admin-revenue-kpi" key={key}>
                  <span className="admin-revenue-kpi-icon"><CalendarDays aria-hidden="true" size={18} /></span>
                  <div>
                    <p>{label} net revenue</p>
                    {reportQuery.isLoading ? <Skeleton height="1.7rem" width="7rem" /> : <strong>{formatCurrency(kpi?.net_revenue ?? 0)}</strong>}
                    {!reportQuery.isLoading ? (
                      <span className={`admin-revenue-trend ${change < 0 ? 'is-down' : 'is-up'}`}>
                        <TrendIcon aria-hidden="true" size={14} />
                        {percentageLabel(kpi?.change_percent ?? null)}
                      </span>
                    ) : null}
                  </div>
                </article>
              )
            })}
          </div>

          <div className="admin-revenue-chart-grid">
            <Card description="Rental, activity, and collected fee revenue." title="Net revenue over time">
              {reportQuery.isLoading ? (
                <Skeleton className="chart-state-skeleton" height="14rem" />
              ) : (
                <div aria-label="Net revenue over time line chart" className="chart-container" role="img">
                  <ResponsiveContainer height="100%" minHeight={240} width="100%">
                    <LineChart data={chartData} margin={{ top: 10, right: 12, left: -18, bottom: 0 }}>
                      <CartesianGrid stroke="#e8ecee" strokeDasharray="4 5" vertical={false} />
                      <XAxis axisLine={false} dataKey="period" tickLine={false} tick={{ fill: '#617481', fontSize: 11 }} />
                      <YAxis axisLine={false} tickLine={false} tick={{ fill: '#617481', fontSize: 11 }} />
                      <Tooltip formatter={(value) => formatCurrency(Number(value ?? 0))} />
                      <Line dataKey="net_revenue" dot={false} name="Net revenue" stroke="#12A4A4" strokeWidth={3} type="monotone" />
                    </LineChart>
                  </ResponsiveContainer>
                </div>
              )}
            </Card>
            <Card description="Collected revenue by source for the selected date range." title="Revenue by source">
              {reportQuery.isLoading ? (
                <Skeleton className="chart-state-skeleton" height="14rem" />
              ) : sourceData.length ? (
                <div aria-label="Revenue by source donut chart" className="chart-container admin-revenue-donut" role="img">
                  <ResponsiveContainer height="100%" minHeight={240} width="100%">
                    <PieChart>
                      <Pie data={sourceData} dataKey="value" innerRadius="58%" nameKey="name" outerRadius="82%" paddingAngle={3}>
                        {sourceData.map((source, index) => (
                          <Cell fill={sourceColors[index]} key={source.name} />
                        ))}
                      </Pie>
                      <Tooltip formatter={(value) => formatCurrency(Number(value ?? 0))} />
                    </PieChart>
                  </ResponsiveContainer>
                  <ul aria-label="Revenue source legend" className="admin-revenue-legend">
                    {sourceData.map((source, index) => (
                      <li key={source.name}><i style={{ backgroundColor: sourceColors[index] }} />{source.name}<strong>{formatCurrency(source.value)}</strong></li>
                    ))}
                  </ul>
                </div>
              ) : (
                <p className="admin-revenue-empty">No collected revenue for this date range.</p>
              )}
            </Card>
          </div>

          <div aria-label="Revenue breakdown" className="admin-revenue-breakdown">
            <div><span>Total revenue</span><strong>{formatCurrency(report?.totals.total_revenue ?? 0)}</strong></div>
            <div><span>Net revenue</span><strong>{formatCurrency(report?.totals.net_revenue ?? 0)}</strong></div>
          </div>
          <p className="admin-revenue-note">
            Showing {report?.period.from} to {report?.period.to}. Late and damage fees are included only after staff records payment.
          </p>
        </>
      )}
    </section>
  )
}
