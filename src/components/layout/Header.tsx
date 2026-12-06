import { Coins, LogIn, LogOut, Pencil, Search, X } from 'lucide-react'
import { ProfileAvatar } from '../profile/ProfileAvatar.tsx'
import type { AccountBalance } from '../../hooks/useVirtualBalance.ts'
import { BrandMark } from './BrandMark.tsx'
import { LoadingSpinner } from './LoadingSpinner.tsx'

type HeaderProps = {
  query: string
  balanceLabel: string
  balanceState: AccountBalance['state']
  username: string | null
  userId: number | null
  userState: string | null
  isAdmin?: boolean
  avatar: string | null
  authLoading: boolean
  onQueryChange: (value: string) => void
  onEnter: () => void
  onLogout: () => void
  onHome: () => void
  onProfile: () => void
  searchLabel?: string
  searchPlaceholder?: string
}

export function Header({
  query,
  balanceLabel,
  balanceState,
  username,
  userId,
  userState,
  isAdmin = false,
  avatar,
  authLoading,
  onQueryChange,
  onEnter,
  onLogout,
  onHome,
  onProfile,
  searchLabel = 'Pesquisar times ou campeonatos',
  searchPlaceholder = 'Buscar time ou campeonato',
}: HeaderProps) {
  return (
    <div className="flex flex-wrap items-center gap-3 px-4 py-3 md:h-16 md:flex-nowrap md:py-0 lg:px-5">
      <button
        type="button"
        onClick={onHome}
        className="flex items-center gap-2 rounded-lg"
        aria-label="BET PLAY, ir para o início"
      >
        <BrandMark />
      </button>

      <label className="relative order-last w-full min-w-0 md:order-none md:w-auto md:max-w-xl md:flex-1">
        <span className="sr-only">{searchLabel}</span>
        <Search
          size={16}
          aria-hidden="true"
          className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted"
        />
        <input
          type="search"
          value={query}
          onChange={(event) => onQueryChange(event.target.value)}
          placeholder={searchPlaceholder}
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

      <div className="ml-auto flex min-w-0 max-w-full items-center justify-end gap-1.5">
        {username ? (
          <div
            className="flex items-center gap-2 rounded-xl border border-line bg-ink px-2.5 py-1.5"
            title={balanceTitle(balanceState)}
          >
            <Coins size={16} className="text-brand" aria-hidden="true" />
            <div className="text-left leading-tight">
              {balanceState === 'stale' ? (
                <p className="text-[10px] font-medium tracking-wider text-muted uppercase">desatualizado</p>
              ) : (
                <p className="hidden text-[10px] font-medium tracking-wider text-muted uppercase sm:block">
                  Créditos fictícios
                </p>
              )}
              <p
                className="text-sm font-semibold tabular-nums"
                aria-live="polite"
                aria-busy={balanceState === 'loading'}
              >
                {balanceLabel}
              </p>
            </div>
          </div>
        ) : null}
        {authLoading ? (
          <span
            aria-live="polite"
            className="inline-flex h-10 min-w-24 items-center rounded-xl border border-line bg-ink px-3"
          >
            <LoadingSpinner label="Verificando sessão" size="inline" />
          </span>
        ) : username ? (
          <div className="flex min-w-0 items-center gap-1.5">
            <div className="flex max-w-[18rem] items-stretch overflow-hidden rounded-2xl border border-brand/40 bg-brand/10">
              <button
                type="button"
                onClick={onProfile}
                className="flex min-w-0 items-center gap-2 py-1 pr-2.5 pl-1 text-left transition hover:bg-brand/15"
                title={isAdmin ? `${username} - SA` : username}
              >
                <ProfileAvatar avatar={avatar} userId={userId ?? undefined} size="md" />
                <span className="min-w-0">
                  <span className="block truncate text-sm font-bold tracking-wide text-paper">{username}</span>
                  <span
                    className={`block text-[10px] font-semibold tracking-wider uppercase ${userState || isAdmin ? 'text-brand' : 'font-medium text-muted'}`}
                  >
                    {userState ?? (isAdmin ? 'SA' : 'na conta')}
                    {userState && isAdmin ? ' - SA' : ''}
                  </span>
                </span>
              </button>
              <button
                type="button"
                onClick={onProfile}
                className="inline-flex items-center gap-1.5 border-l border-brand/30 px-2.5 text-xs font-semibold text-paper transition hover:bg-brand/15"
              >
                <Pencil size={14} aria-hidden="true" />
                Editar perfil
              </button>
            </div>
            <button
              type="button"
              onClick={onLogout}
              className="inline-flex shrink-0 items-center gap-2 rounded-xl border border-line px-2.5 py-2 text-sm font-semibold text-paper hover:border-brand/50 hover:bg-panel sm:px-3"
            >
              <LogOut size={16} aria-hidden="true" />
              <span className="max-sm:sr-only">Sair</span>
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
