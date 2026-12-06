import { PatentMark } from '../ranked/PatentMark.tsx'
import { ProfileAvatar } from '../profile/ProfileAvatar.tsx'
import { StateFlag } from '../states/StateFlag.tsx'
import { formatDecimal } from '../../utils/format.ts'
import type { RankingRow } from '../../types/index.ts'

type HomeLeadersProps = {
  rows: RankingRow[]
  onOpen: () => void
}

export function HomeLeaders({ rows, onOpen }: HomeLeadersProps) {
  const leaders = rows.slice(0, 3)
  const you = rows.find((row) => row.you)
  const youOutside = you !== undefined && you.position > 3 ? you : null
  if (leaders.length === 0) return null

  return (
    <section aria-label="Liderança do ranking">
      <div className="mb-2 flex items-end justify-between gap-3">
        <div>
          <p className="text-[11px] font-semibold tracking-[0.16em] text-brand uppercase">Ranking</p>
          <h2 className="text-lg font-semibold">Quem lidera</h2>
        </div>
        <button type="button" onClick={onOpen} className="text-xs font-semibold text-brand hover:text-brand-strong">
          Abrir ranking
        </button>
      </div>
      <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
        {leaders.map((row) => (
          <button
            key={row.userId}
            type="button"
            onClick={onOpen}
            className={`flex items-center gap-3 rounded-2xl border px-3 py-2 text-left transition hover:border-brand/70 ${
              row.you ? 'border-brand bg-brand/10' : 'border-line bg-graphite'
            }`}
          >
            <span className="relative shrink-0">
              <ProfileAvatar avatar={row.avatar} userId={row.userId} size="sm" />
              <span
                className={`absolute -top-1 -right-1 grid h-4 min-w-4 place-items-center rounded-full px-1 text-[9px] font-bold ${
                  row.position === 1 ? 'bg-brand text-ink' : 'bg-ink text-paper'
                }`}
              >
                {row.position}
              </span>
            </span>
            <span className="min-w-0 flex-1">
              <span className="flex min-w-0 items-center gap-1.5 text-sm font-semibold">
                <StateFlag code={row.state} labelled />
                <span className="truncate">
                  {row.username}
                  {row.you ? <span className="font-medium text-brand"> · você</span> : null}
                </span>
              </span>
              <span className="mt-0.5 block">
                <PatentMark patent={row.ranked?.patent} label={row.ranked?.label ?? null} />
              </span>
              <span className="block truncate text-[11px] text-muted">
                {row.hits} acertos · {row.settled} palpites
              </span>
            </span>
            <span className="text-sm font-semibold tabular-nums text-brand">{formatDecimal(row.points)}</span>
          </button>
        ))}
      </div>
      {youOutside ? (
        <button
          type="button"
          onClick={onOpen}
          className="mt-2 flex w-full items-center justify-between gap-3 rounded-2xl border border-brand bg-brand/10 px-3 py-2 text-left text-sm"
        >
          <span className="flex min-w-0 items-center gap-2">
            <ProfileAvatar avatar={youOutside.avatar} userId={youOutside.userId} size="sm" />
            <span className="flex min-w-0 items-center gap-1.5">
              <StateFlag code={youOutside.state} labelled />
              <span className="min-w-0 truncate">
                Você está em <span className="font-semibold">{youOutside.position}º</span>
                <span className="text-muted"> · {youOutside.username}</span>
              </span>
              <PatentMark patent={youOutside.ranked?.patent} label={youOutside.ranked?.label ?? null} />
            </span>
          </span>
          <span className="font-semibold tabular-nums text-brand">{formatDecimal(youOutside.points)}</span>
        </button>
      ) : null}
    </section>
  )
}
