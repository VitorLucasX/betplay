import { useEffect, useId, useRef, useState, type ReactNode } from 'react'
import { BRAZILIAN_STATES, isBrazilianState, stateName, type BrazilianState } from '../../data/states.ts'

const STAR = '0,-1 0.22,-0.31 0.95,-0.31 0.36,0.12 0.59,0.81 0,0.38 -0.59,0.81 -0.36,0.12 -0.95,-0.31 -0.22,-0.31'

type StateFlagProps = {
  code: string | null
  className?: string
  labelled?: boolean
}

export function StateFlag({ code, className = 'h-3.5 w-5', labelled = false }: StateFlagProps) {
  if (!isBrazilianState(code)) return null
  return (
    <svg
      viewBox="0 0 30 20"
      className={`${className} shrink-0 rounded-[2px] shadow-[inset_0_0_0_1px_rgba(255,255,255,0.28)]`}
      role={labelled ? 'img' : undefined}
      aria-hidden={labelled ? undefined : true}
      aria-label={labelled ? stateName(code) : undefined}
    >
      {draw(code)}
    </svg>
  )
}

function draw(code: BrazilianState): ReactNode {
  switch (code) {
    case 'AC':
      return (
        <>
          <rect width="30" height="20" fill="#00923f" />
          <polygon points="0,0 30,0 0,20" fill="#ffd100" />
          <Star x={6} y={6} size={2.2} fill="#e31c23" />
        </>
      )
    case 'AL':
      return (
        <>
          <rect width="10" height="20" fill="#e31c23" />
          <rect x="10" width="10" height="20" fill="#fff" />
          <rect x="20" width="10" height="20" fill="#1f4e9b" />
          <Star x={15} y={10} size={2.1} fill="#fff" />
        </>
      )
    case 'AP':
      return (
        <>
          <rect width="30" height="6" fill="#1f4e9b" />
          <rect y="6" width="30" height="1.2" fill="#fff" />
          <rect y="7.2" width="30" height="0.8" fill="#111" />
          <rect y="8" width="30" height="5" fill="#00923f" />
          <rect y="13" width="30" height="7" fill="#ffd100" />
          <polygon points="0,0 13,10 0,20" fill="#00923f" />
        </>
      )
    case 'AM':
      return (
        <>
          <rect width="30" height="20" fill="#fff" />
          <rect y="7" width="30" height="6" fill="#e31c23" />
          <Star x={6} y={3.5} size={1.1} fill="#1f4e9b" />
          <Star x={10} y={3.5} size={1.1} fill="#1f4e9b" />
          <Star x={14} y={3.5} size={1.1} fill="#1f4e9b" />
        </>
      )
    case 'BA':
      return (
        <>
          <rect width="30" height="5" fill="#fff" />
          <rect y="5" width="30" height="5" fill="#e31c23" />
          <rect y="10" width="30" height="5" fill="#fff" />
          <rect y="15" width="30" height="5" fill="#e31c23" />
          <polygon points="0,0 14,10 0,20" fill="#1f4e9b" />
        </>
      )
    case 'CE':
      return (
        <>
          <rect width="30" height="20" fill="#00923f" />
          <polygon points="15,1.5 28,10 15,18.5 2,10" fill="#ffd100" />
        </>
      )
    case 'DF':
      return (
        <>
          <rect width="30" height="20" fill="#fff" />
          <rect x="12" width="6" height="20" fill="#00923f" />
          <rect y="7" width="30" height="6" fill="#00923f" />
        </>
      )
    case 'ES':
      return (
        <>
          <rect width="30" height="6.7" fill="#1f4e9b" />
          <rect y="6.7" width="30" height="6.6" fill="#fff" />
          <rect y="13.3" width="30" height="6.7" fill="#e56aa0" />
        </>
      )
    case 'GO':
      return stripes(['#00923f', '#ffd100', '#00923f', '#ffd100', '#00923f', '#ffd100', '#00923f', '#ffd100'])
    case 'MA':
      return (
        <>
          <rect width="30" height="6.7" fill="#e31c23" />
          <rect y="6.7" width="30" height="6.6" fill="#fff" />
          <rect y="13.3" width="30" height="6.7" fill="#111" />
          <Star x={15} y={10} size={2} fill="#1f4e9b" />
        </>
      )
    case 'MT':
      return (
        <>
          <rect width="30" height="20" fill="#1f4e9b" />
          <Star x={15} y={10} size={4.2} fill="#fff" />
        </>
      )
    case 'MS':
      return (
        <>
          <rect width="30" height="20" fill="#00923f" />
          <line x1="0" y1="20" x2="30" y2="0" stroke="#fff" strokeWidth="5" />
          <Star x={15} y={10} size={2.2} fill="#ffd100" />
        </>
      )
    case 'MG':
      return (
        <>
          <rect width="30" height="20" fill="#fff" />
          <polygon points="15,2 26,18 4,18" fill="#e31c23" />
        </>
      )
    case 'PA':
      return (
        <>
          <rect width="30" height="20" fill="#e31c23" />
          <line x1="0" y1="0" x2="30" y2="20" stroke="#fff" strokeWidth="5" />
          <Star x={7} y={5} size={2} fill="#1f4e9b" />
        </>
      )
    case 'PB':
      return (
        <>
          <rect width="11" height="20" fill="#111" />
          <rect x="11" width="19" height="20" fill="#e31c23" />
        </>
      )
    case 'PR':
      return (
        <>
          <rect width="30" height="20" fill="#00923f" />
          <line x1="0" y1="0" x2="30" y2="20" stroke="#fff" strokeWidth="5" />
          <circle cx="15" cy="10" r="3.2" fill="#1f4e9b" />
        </>
      )
    case 'PE':
      return (
        <>
          <rect width="30" height="10" fill="#fff" />
          <rect y="10" width="30" height="10" fill="#e31c23" />
          <rect width="12" height="20" fill="#1f4e9b" />
          <Star x={6} y={8} size={2} fill="#fff" />
        </>
      )
    case 'PI':
      return (
        <>
          <rect width="30" height="10" fill="#ffd100" />
          <rect y="10" width="30" height="10" fill="#00923f" />
          <rect width="10" height="20" fill="#1f4e9b" />
          <Star x={5} y={10} size={2} fill="#fff" />
        </>
      )
    case 'RJ':
      return (
        <>
          <rect width="30" height="20" fill="#1f4e9b" />
          <polygon points="15,2 26,10 15,18 4,10" fill="#fff" />
        </>
      )
    case 'RN':
      return (
        <>
          <rect width="30" height="10" fill="#00923f" />
          <rect y="10" width="30" height="10" fill="#fff" />
        </>
      )
    case 'RS':
      return (
        <>
          <rect width="30" height="20" fill="#00923f" />
          <polygon points="30,0 30,20 0,20" fill="#d00000" />
          <line x1="0" y1="20" x2="30" y2="0" stroke="#ffd100" strokeWidth="4" />
        </>
      )
    case 'RO':
      return (
        <>
          <rect width="30" height="6.7" fill="#1f4e9b" />
          <rect y="6.7" width="30" height="6.6" fill="#ffd100" />
          <rect y="13.3" width="30" height="6.7" fill="#00923f" />
          <Star x={15} y={10} size={2.2} fill="#fff" />
        </>
      )
    case 'RR':
      return (
        <>
          <rect width="30" height="20" fill="#7ec8e3" />
          <line x1="0" y1="20" x2="30" y2="0" stroke="#fff" strokeWidth="5" />
          <Star x={16} y={9} size={2.3} fill="#ffd100" />
        </>
      )
    case 'SC':
      return (
        <>
          <rect width="30" height="20" fill="#fff" />
          <rect y="6" width="30" height="8" fill="#e31c23" />
        </>
      )
    case 'SP':
      return (
        <>
          {stripes(Array.from({ length: 13 }, (_, index) => (index % 2 === 0 ? '#111' : '#fff')))}
          <rect width="12" height="10.8" fill="#c40008" />
          <circle cx="6" cy="5.4" r="2.3" fill="#fff" />
        </>
      )
    case 'SE':
      return stripes(['#00923f', '#ffd100', '#00923f', '#ffd100'])
    case 'TO':
      return (
        <>
          <rect width="30" height="20" fill="#1f4e9b" />
          <polygon points="0,20 30,20 30,0" fill="#ffd100" />
          <line x1="0" y1="0" x2="30" y2="20" stroke="#fff" strokeWidth="5" />
          <circle cx="15" cy="10" r="2.4" fill="#ffd100" />
        </>
      )
  }
}

function stripes(colors: string[]) {
  const height = 20 / colors.length
  return colors.map((fill, index) => (
    <rect key={`${fill}-${index}`} y={index * height} width="30" height={height + 0.2} fill={fill} />
  ))
}

function Star({ x, y, size, fill }: { x: number; y: number; size: number; fill: string }) {
  return <polygon points={STAR} fill={fill} transform={`translate(${x} ${y}) scale(${size})`} />
}

type StateSelectProps = {
  id: string
  value: string
  onChange: (value: string) => void
  disabled?: boolean
  invalid?: boolean
  describedBy?: string
  className?: string
}

export function StateSelect({ id, value, onChange, disabled = false, invalid = false, describedBy, className }: StateSelectProps) {
  const [open, setOpen] = useState(false)
  const rootRef = useRef<HTMLDivElement>(null)
  const listId = useId()
  const selected = isBrazilianState(value) ? value : null

  useEffect(() => {
    if (!open) return
    const onPointer = (event: PointerEvent) => {
      if (!rootRef.current?.contains(event.target as Node)) setOpen(false)
    }
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setOpen(false)
    }
    document.addEventListener('pointerdown', onPointer)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('pointerdown', onPointer)
      document.removeEventListener('keydown', onKey)
    }
  }, [open])

  return (
    <div ref={rootRef} className="relative">
      <button
        id={id}
        type="button"
        disabled={disabled}
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-controls={listId}
        aria-invalid={invalid || undefined}
        aria-describedby={describedBy}
        onClick={() => setOpen((current) => !current)}
        className={`flex w-full items-center gap-2 text-left ${className ?? 'mt-2 w-full rounded-xl border border-line bg-ink px-3 py-3 text-sm text-paper outline-none'}`}
      >
        {selected ? <StateFlag code={selected} /> : <span className="h-3.5 w-5 shrink-0 rounded-[2px] border border-dashed border-line" />}
        <span className="min-w-0 flex-1 truncate">{selected ? `${stateName(selected)} (${selected})` : 'Selecione a UF'}</span>
      </button>
      {open ? (
        <ul
          id={listId}
          role="listbox"
          aria-label="Estados"
          className="mt-1 max-h-56 w-full overflow-y-auto rounded-xl border border-line bg-graphite py-1"
        >
          {BRAZILIAN_STATES.map((item) => (
            <li key={item.code} role="presentation">
              <button
                type="button"
                role="option"
                aria-selected={item.code === selected}
                onClick={() => {
                  onChange(item.code)
                  setOpen(false)
                }}
                className={`flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-panel ${
                  item.code === selected ? 'bg-brand/15 text-paper' : 'text-paper'
                }`}
              >
                <StateFlag code={item.code} />
                <span className="min-w-0 flex-1 truncate">{item.name}</span>
                <span className="text-[11px] font-semibold text-muted">{item.code}</span>
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  )
}
