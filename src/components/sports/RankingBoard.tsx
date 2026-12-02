import type { RankingRow } from '../../types/index.ts'
import { SectionHeading } from './SectionHeading.tsx'
import { TeamBadge } from './TeamBadge.tsx'

type RankingBoardProps = {
  rows: RankingRow[]
}

export function RankingBoard({ rows }: RankingBoardProps) {
  return (
    <section>
      <SectionHeading
        kicker="Temporada"
        title="Classificação"
        aside="Tabela fictícia, sem atualização pelos placares"
      />
      {rows.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-10 text-center text-sm text-muted">
          Nenhum time encontrado na classificação fictícia.
        </p>
      ) : (
        <div className="overflow-x-auto rounded-2xl border border-line bg-graphite">
          <table className="w-full min-w-[720px] border-collapse text-sm">
            <caption className="sr-only">Ranking fictício da simulação</caption>
            <thead>
              <tr className="border-b border-line text-left text-[11px] tracking-wider text-muted uppercase">
                <th scope="col" className="px-3 py-3 font-medium">Pos</th>
                <th scope="col" className="px-3 py-3 font-medium">Time</th>
                <th scope="col" className="px-3 py-3 text-center font-medium">J</th>
                <th scope="col" className="px-3 py-3 text-center font-medium">V</th>
                <th scope="col" className="px-3 py-3 text-center font-medium">E</th>
                <th scope="col" className="px-3 py-3 text-center font-medium">D</th>
                <th scope="col" className="px-3 py-3 text-center font-medium">GP</th>
                <th scope="col" className="px-3 py-3 text-center font-medium">GC</th>
                <th scope="col" className="px-3 py-3 text-center font-medium">SG</th>
                <th scope="col" className="px-3 py-3 text-center font-medium">Pts</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => {
                const points = row.wins * 3 + row.draws
                const difference = row.goalsFor - row.goalsAgainst
                return (
                  <tr key={row.team.id} className="border-b border-line last:border-b-0 hover:bg-white/3">
                    <td className={`px-3 py-3 tabular-nums ${row.position <= 3 ? 'font-semibold text-brand' : 'text-muted'}`}>
                      {row.position}
                    </td>
                    <td className="px-3 py-3">
                      <span className="flex items-center gap-3">
                        <TeamBadge team={row.team} size="sm" />
                        <span className="font-medium">{row.team.name}</span>
                      </span>
                    </td>
                    <td className="px-3 py-3 text-center tabular-nums text-muted">{row.played}</td>
                    <td className="px-3 py-3 text-center tabular-nums">{row.wins}</td>
                    <td className="px-3 py-3 text-center tabular-nums">{row.draws}</td>
                    <td className="px-3 py-3 text-center tabular-nums">{row.losses}</td>
                    <td className="px-3 py-3 text-center tabular-nums">{row.goalsFor}</td>
                    <td className="px-3 py-3 text-center tabular-nums">{row.goalsAgainst}</td>
                    <td className="px-3 py-3 text-center tabular-nums">{difference}</td>
                    <td className="px-3 py-3 text-center font-semibold tabular-nums">{points}</td>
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
