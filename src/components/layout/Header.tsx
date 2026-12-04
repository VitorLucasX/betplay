import { Coins, LogIn, LogOut, Play, Search, X } from 'lucide-react'
import type { AccountBalance } from '../../hooks/useVirtualBalance.ts'

type HeaderProps = {
  query: string
  balanceLabel: string
  balanceState: AccountBalance['state']
  username: string | null
  authLoading: boolean
  onQueryChange: (value: string) => void
  onEnter: () => void
  onLogout: () => void
  onHome: () => void
}

export function Header({
  query,
  balanceLabel,
  balanceState,
  username,
  authLoading,
  onQueryChange,
  onEnter,
  onLogout,
  onHome,
}: HeaderProps) {
  return (
    <div className="flex flex-wrap items-center gap-3 px-4 py-3 md:h-16 md:flex-nowrap md:py-0 lg:px-5">
      <button
        type="button"
        onClick={onHome}
        className="flex items-center gap-2 rounded-lg"
        aria-label="BET PLAY, ir para o início"
      >
        <span className="grid h-9 w-9 place-items-center rounded-lg bg-brand text-ink">
          <Play size={16} fill="currentColor" aria-hidden="true" />
        </span>
        <span className="text-[15px] font-extrabold tracking-[0.08em]">
          BET <span className="text-brand">PLAY</span>
        </span>
      </button>

      <label className="relative order-last w-full min-w-0 md:order-none md:w-auto md:max-w-xl md:flex-1">
        <span className="sr-only">Pesquisar times ou campeonatos</span>
        <Search
          size={16}
          aria-hidden="true"
          className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted"
        />
        <input
          type="search"
          value={query}
          onChange={(event) => onQueryChange(event.target.value)}
          placeholder="Buscar time ou campeonato"
          className="w-full rounded-xl border border-line bg-ink py-2 pr-9 pl-9 text-sm text-paper outline-none placeholder:text-muted"
        />
        {query ? (
          <button
            type="button"
            aria-label="Limpar busca"
            onClick={() => onQueryChange('')}
            className="absolute top-1/2 right-2 -translate-y-1/2 rounded-md p-1 text-muted hover:text-paper"
          >
            <X size={14} />
          </button>
        ) : null}
      </label>

      <div className="ml-auto flex items-center gap-2">
        <div
          className="flex items-center gap-2 rounded-xl border border-line bg-ink px-2.5 py-1.5"
          title={authLoading ? 'Verificando a sessão' : balanceTitle(balanceState)}
        >
          <Coins size={16} className="text-brand" aria-hidden="true" />
          <div className="text-left leading-tight">
            {authLoading ? (
              <p className="text-[10px] font-medium tracking-wider text-muted uppercase">sessão</p>
            ) : balanceState === 'stale' ? (
              <p className="text-[10px] font-medium tracking-wider text-muted uppercase">desatualizado</p>
            ) : (
              <p className="hidden text-[10px] font-medium tracking-wider text-muted uppercase sm:block">
                Créditos fictícios
              </p>
            )}
            <p
              className="text-sm font-semibold tabular-nums"
              aria-live="polite"
              aria-busy={authLoading || balanceState === 'loading'}
            >
              {balanceLabel}
            </p>
          </div>
        </div>
        {authLoading ? (
          <span
            aria-live="polite"
            className="inline-flex h-10 min-w-24 items-center rounded-xl border border-line bg-ink px-3"
          >
            <span className="sr-only">Verificando sessão</span>
            <span className="h-3 w-16 animate-pulse rounded bg-panel" />
          </span>
        ) : username ? (
          <div className="flex items-center gap-2">
            <span className="max-w-28 truncate text-sm font-semibold" title={username}>
              {username}
            </span>
            <button
              type="button"
              onClick={onLogout}
              className="inline-flex items-center gap-2 rounded-xl border border-line px-3 py-2 text-sm font-semibold text-paper hover:bg-panel"
            >
              <LogOut size={16} aria-hidden="true" />
              Sair
            </button>
          </div>
        ) : (
          <button
            type="button"
            onClick={onEnter}
            className="inline-flex items-center gap-2 rounded-xl bg-brand px-3 py-2 text-sm font-semibold text-ink hover:bg-brand-strong"
          >
            <LogIn size={16} aria-hidden="true" />
            Entrar
          </button>
        )}
      </div>
    </div>
  )
}

function balanceTitle(state: AccountBalance['state']): string {
  if (state === 'loading') return 'Carregando saldo da conta'
  if (state === 'stale') return 'Saldo da última consulta bem-sucedida. A atualização falhou.'
  if (state === 'error') return 'Saldo indisponível'
  if (state === 'guest') return 'Entre para ver os créditos da conta'
  return 'Créditos virtuais da conta'
}
