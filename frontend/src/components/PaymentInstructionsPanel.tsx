import type { PaymentInstruction } from '../api/customer'

interface PaymentInstructionsPanelProps {
  amount: string
  instruction?: PaymentInstruction
  demo?: boolean
}

export function PaymentInstructionsPanel({ amount, instruction, demo = false }: PaymentInstructionsPanelProps) {
  if (demo) {
    return (
      <div className="payment-instructions" role="note">
        <strong>Demo payment (no real money sent)</strong>
        <span>This is a local demo only. No money will be sent or charged.</span>
        <small>The payment remains pending until staff confirms it.</small>
      </div>
    )
  }

  if (!instruction?.configured) {
    return (
      <p className="form-alert" role="alert">
        Payment instructions for this method are not configured. Choose another method or contact the shop.
      </p>
    )
  }

  return (
    <div className="payment-instructions" role="note">
      <strong>{instruction.label} payment instructions</strong>
      {instruction.bank_name ? <span>{instruction.bank_name}</span> : null}
      <span>{instruction.account_name}</span>
      <span>{instruction.account_number}</span>
      {instruction.qr_image_url ? (
        <img alt={`${instruction.label} payment QR code`} className="payment-instructions-qr" src={instruction.qr_image_url} />
      ) : null}
      <small>Send exactly {amount}.</small>
    </div>
  )
}
