type LoadingSpinnerProps = {
  label: string
  size?: 'screen' | 'inline'
}

export function LoadingSpinner({ label, size = 'screen' }: LoadingSpinnerProps) {
  const ring = size === 'inline' ? 'h-5 w-5 border-2' : 'h-11 w-11 border-[3px]'
  const box = size === 'inline'
    ? 'inline-flex items-center justify-center'
    : 'flex min-h-52 flex-col items-center justify-center gap-3 px-4 py-12'

  return (
    <div role="status" aria-live="polite" className={box}>
      <span
        aria-hidden="true"
        className={`${ring} animate-spin rounded-full border-brand/25 border-t-brand`}
      />
      {size === 'inline' ? <span className="sr-only">{label}</span> : <span className="text-sm text-muted">{label}</span>}
    </div>
  )
}
