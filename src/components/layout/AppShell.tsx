import { useEffect, useState, type ReactNode } from 'react'
import { Ticket } from 'lucide-react'
import type { NavSection } from '../../types/index.ts'
import { formatOdd } from '../../utils/format.ts'

type AppShellProps = {
  section: NavSection
  header: ReactNode
  sidebar: ReactNode
  mobileNav: ReactNode
  slip: ReactNode
  slipOpen: boolean
  selectionCount: number
  totalOdd: number
  onOpenSlip: () => void
  onCloseSlip: () => void
  children: ReactNode
}

export function AppShell({
  section,
  header,
  sidebar,
  mobileNav,
  slip,
  slipOpen,
  selectionCount,
  totalOdd,
  onOpenSlip,
  onCloseSlip,
  children,
}: AppShellProps) {
  const isDesktop = useMinWidth(1024)

  useEffect(() => {
    if (!slipOpen || isDesktop) return

    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') onCloseSlip()
    }

    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [slipOpen, isDesktop, onCloseSlip])

  return (
    <div className="flex h-dvh flex-col overflow-hidden bg-ink bg-[radial-gradient(ellipse_at_top_left,rgba(255,122,26,0.16),transparent_42%)] text-paper">
      <div className="shrink-0 border-b border-line bg-graphite">
        <div className="h-0.5 bg-brand" />
        {header}
        <div className="xl:hidden">{mobileNav}</div>
      </div>

      <div className="grid min-h-0 flex-1 grid-cols-1 lg:grid-cols-[minmax(0,1fr)_320px] xl:grid-cols-[232px_minmax(0,1fr)_332px]">
        <aside className="hidden h-full min-h-0 overflow-y-auto border-r border-line xl:block">
          {sidebar}
        </aside>
        <main key={section} className="min-h-0 min-w-0 overflow-y-auto px-4 py-5 md:px-6 lg:px-8">
          {children}
        </main>
        <aside
          aria-label="Bilhete de simulação"
          className="hidden h-full min-h-0 overflow-hidden border-l border-line bg-graphite lg:block"
        >
          {isDesktop ? slip : null}
        </aside>
      </div>

      {!isDesktop && !slipOpen ? (
        <div className="shrink-0 border-t border-line bg-graphite p-3">
          <button
            type="button"
            onClick={onOpenSlip}
            className="flex w-full items-center justify-between gap-3 rounded-2xl bg-brand px-4 py-3 font-semibold text-ink"
          >
            <span className="inline-flex items-center gap-2">
              <Ticket size={18} aria-hidden="true" />
              Bilhete
              <span className="rounded-full bg-ink/15 px-2 py-0.5 text-xs tabular-nums">
                {selectionCount}
              </span>
            </span>
            <span className="text-sm tabular-nums">
              {selectionCount > 0 ? `Odd ${formatOdd(totalOdd)}` : 'Abrir'}
            </span>
          </button>
        </div>
      ) : null}

      {!isDesktop && slipOpen ? (
        <div
          className="fixed inset-0 z-40 flex justify-end bg-black/65"
          onClick={onCloseSlip}
          role="presentation"
        >
          <div
            role="dialog"
            aria-modal="true"
            aria-label="Bilhete de simulação"
            className="h-full w-full max-w-md shadow-2xl"
            onClick={(event) => event.stopPropagation()}
          >
            {slip}
          </div>
        </div>
      ) : null}
    </div>
  )
}

function useMinWidth(width: number) {
  const query = `(min-width: ${width}px)`
  const [matches, setMatches] = useState(() => window.matchMedia(query).matches)

  useEffect(() => {
    const media = window.matchMedia(query)
    const update = () => setMatches(media.matches)
    media.addEventListener('change', update)
    return () => media.removeEventListener('change', update)
  }, [query])

  return matches
}
