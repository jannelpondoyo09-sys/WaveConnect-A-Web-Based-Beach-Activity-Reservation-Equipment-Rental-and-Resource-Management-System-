import { EmptyState } from './EmptyState'
import { Skeleton } from './Skeleton'

export interface TableColumn<Row> {
  header: string
  render: (row: Row) => React.ReactNode
  align?: 'left' | 'right'
}

interface TableProps<Row> {
  caption: string
  columns: TableColumn<Row>[]
  rows: Row[]
  rowKey: (row: Row) => string | number
  emptyTitle?: string
  emptyDescription?: string
  isLoading?: boolean
  error?: string
}

export function Table<Row>({
  caption,
  columns,
  emptyDescription = 'There is nothing to show here yet.',
  emptyTitle = 'No results',
  error,
  isLoading = false,
  rowKey,
  rows,
}: TableProps<Row>) {
  return (
    <div className="table-scroll">
      <table className="data-table">
        <caption className="sr-only">{caption}</caption>
        <thead>
          <tr>
            {columns.map((column) => (
              <th className={column.align === 'right' ? 'text-right' : ''} key={column.header} scope="col">
                {column.header}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {isLoading ? (
            Array.from({ length: 3 }, (_, rowIndex) => (
              <tr key={`loading-${rowIndex}`}>
                {columns.map((column) => (
                  <td key={column.header}><Skeleton height=".85rem" width="70%" /></td>
                ))}
              </tr>
            ))
          ) : error ? (
            <tr>
              <td colSpan={columns.length}>
                <EmptyState description={error} title="Could not load results" />
              </td>
            </tr>
          ) : rows.length > 0 ? rows.map((row) => (
            <tr key={rowKey(row)}>
              {columns.map((column) => (
                <td className={column.align === 'right' ? 'text-right' : ''} key={column.header}>
                  {column.render(row)}
                </td>
              ))}
            </tr>
          )) : (
            <tr>
              <td colSpan={columns.length}>
                <EmptyState description={emptyDescription} title={emptyTitle} />
              </td>
            </tr>
          )}
        </tbody>
      </table>
    </div>
  )
}
