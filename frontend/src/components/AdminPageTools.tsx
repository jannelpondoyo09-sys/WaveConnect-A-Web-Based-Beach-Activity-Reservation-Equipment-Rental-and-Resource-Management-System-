import { Button } from './Button'
import { Modal } from './Overlay'

export function AdminPagination({
  lastPage,
  onChange,
  page,
}: {
  page: number
  lastPage: number
  onChange: (page: number) => void
}) {
  if (lastPage <= 1) return null

  return (
    <nav aria-label="Pagination" className="admin-pagination">
      <Button disabled={page <= 1} onClick={() => onChange(page - 1)} variant="outline">Previous</Button>
      <span>Page {page} of {lastPage}</span>
      <Button disabled={page >= lastPage} onClick={() => onChange(page + 1)} variant="outline">Next</Button>
    </nav>
  )
}

export function ConfirmDeleteModal({
  description,
  isOpen,
  isPending,
  onClose,
  onConfirm,
  title,
}: {
  isOpen: boolean
  isPending: boolean
  title: string
  description: string
  onClose: () => void
  onConfirm: () => void
}) {
  return (
    <Modal isOpen={isOpen} onClose={onClose} title={title}>
      <p className="admin-delete-description">{description}</p>
      <div className="admin-modal-actions">
        <Button onClick={onClose} variant="outline">Cancel</Button>
        <Button isLoading={isPending} onClick={onConfirm} variant="danger">Delete</Button>
      </div>
    </Modal>
  )
}
