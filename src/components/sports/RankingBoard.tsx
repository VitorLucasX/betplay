import { StateFlag } from '../states/StateFlag.tsx'
import { PatentMark } from '../ranked/PatentMark.tsx'
import { ProfileAvatar } from '../profile/ProfileAvatar.tsx'
import type { RankingRow } from '../../types/index.ts'
import { formatDecimal } from '../../utils/format.ts'
import { SectionHeading } from './SectionHeading.tsx'

type RankingBoardProps = {
  rows: RankingRow[]
  viewerId: number | null
  kicker: string
  caption: string
  onOpenProfile: (userId: number) => void
}

export function RankingBoard({ rows, viewerId, kicker, caption, onOpenProfile }: RankingBoardProps) {
  return (
    <section>
      <SectionHeading
        kicker={kicker}
        title="Classificação"
        aside="Odd registrada × 10 em cada seleção ganha"
      />
      {rows.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
          Nenhum usuário encontrado.
        </p>
      ) : (
        <div className="overflow-x-auto rounded-2xl border border-line bg-graphite">
          <table className="w-full min-w-[520px] border-collapse text-sm">
            <caption className="sr-only">{caption}</caption>
            <thead>
              <tr className="border-b border-line text-left text-[11px] tracking-wider text-muted uppercase">
                <th scope="col" className="px-3 py-3 font-medium">Pos</th>
                <th scope="col" className="px-3 py-3 font-medium">Usuário</th>
                <th scope="col" className="px-3 py-3 text-center font-medium">Pontos</th>
                <th scope="col" className="px-3 py-3 text-center font-medium">Acertos</th>
                <th scope="col" className="px-3 py-3 text-center font-medium">Palpites</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => {
                const yours = row.you || (viewerId !== null && row.userId === viewerId)
                return (
                  <tr
                    key={row.userId}
                    className={`border-b border-line last:border-b-0 ${yours ? 'bg-brand/10' : 'hover:bg-white/3'}`}
                  >
                    <td className={`px-3 py-3 tabular-nums ${row.position <= 3 || yours ? 'font-semibold text-brand' : 'text-muted'}`}>
                      {row.position}
                    </td>
                    <td className="px-3 py-3 font-medium">
                      <span className="flex items-center gap-2">
                        <button
                          type="button"
                          onClick={() => onOpenProfile(row.userId)}
                          aria-label={`Ver perfil de ${row.username}`}
                          className="shrink-0 rounded-lg"
                        >
                          <ProfileAvatar avatar={row.avatar} userId={row.userId} size="sm" />
                        </button>
                        <span className="flex min-w-0 items-center gap-2">
                          <StateFlag code={row.state} labelled />
                          <button
                            type="button"
                            onClick={() => onOpenProfile(row.userId)}
                            className="min-w-0 truncate text-left hover:text-brand"
                          >
                            {row.username}
                          </button>
                          <PatentMark patent={row.ranked?.patent} label={row.ranked?.label ?? null} />
                          {yours ? <span className="shrink-0 text-xs font-semibold text-brand">Você</span> : null}
                        </span>
                      </span>
                    </td>
                    <td className="px-3 py-3 text-center font-semibold tabular-nums">{formatDecimal(row.points)}</td>
                    <td className="px-3 py-3 text-center tabular-nums">{row.hits}</td>
                    <td className="px-3 py-3 text-center tabular-nums text-muted">{row.settled}</td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
      )}
    </section>
  )
}
