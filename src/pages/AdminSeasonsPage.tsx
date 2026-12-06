import { useEffect, useState, type FormEvent } from 'react'
import {
  closeAdminSeason,
  createAdminSeason,
  getAdminSeasons,
  getSeason,
  type AdminSeasonCatalog,
  type SeasonDetail,
  type SeasonSummary,
} from '../services/api.ts'
import { LoadingSpinner } from '../components/layout/LoadingSpinner.tsx'
import { formatDateTime, formatDecimal } from '../utils/format.ts'

type CatalogState =
  | { status: 'loading' }
  | { status: 'error'; message: string }
  | { status: 'ready'; data: AdminSeasonCatalog }

type StandingState =
  | { status: 'idle' }
  | { status: 'loading'; id: number }
  | { status: 'ready'; id: number; data: SeasonDetail }
  | { status: 'error'; id: number; message: string }

export function AdminSeasonsPage() {
  const [catalog, setCatalog] = useState<CatalogState>({ status: 'loading' })
  const [reloadKey, setReloadKey] = useState(0)
  const [name, setName] = useState('')
  const [description, setDescription] = useState('')
  const [startsAt, setStartsAt] = useState('')
  const [endsAt, setEndsAt] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [closingId, setClosingId] = useState<number | null>(null)
  const [confirmingId, setConfirmingId] = useState<number | null>(null)
  const [notice, setNotice] = useState<string | null>(null)
  const [formError, setFormError] = useState<string | null>(null)
  const [standing, setStanding] = useState<StandingState>({ status: 'idle' })

  useEffect(() => {
    let active = true

    getAdminSeasons()
      .then((data) => {
        if (active) setCatalog({ status: 'ready', data })
      })
      .catch((error: unknown) => {
        if (!active) return
        setCatalog({
          status: 'error',
          message: error instanceof Error ? error.message : 'Não foi possível carregar as temporadas.',
        })
      })

    return () => {
      active = false
    }
  }, [reloadKey])

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (submitting) return
    setSubmitting(true)
    setNotice(null)
    setFormError(null)

    try {
      await createAdminSeason({ name, description, startsAt, endsAt })
      setName('')
      setDescription('')
      setStartsAt('')
      setEndsAt('')
      setNotice('Temporada criada.')
      setReloadKey((current) => current + 1)
    } catch (error: unknown) {
      setFormError(error instanceof Error ? error.message : 'Não foi possível criar a temporada.')
    } finally {
      setSubmitting(false)
    }
  }

  async function finishSeason(id: number) {
    if (closingId !== null) return
    setClosingId(id)
    setNotice(null)
    setFormError(null)

    try {
      await closeAdminSeason(id)
      setConfirmingId(null)
      setNotice('Temporada encerrada. A classificação foi congelada.')
      setReloadKey((current) => current + 1)
    } catch (error: unknown) {
      setFormError(error instanceof Error ? error.message : 'Não foi possível encerrar a temporada.')
    } finally {
      setClosingId(null)
    }
  }

  async function openStanding(id: number) {
    if (standing.status !== 'idle' && standing.id === id && standing.status !== 'error') {
      setStanding({ status: 'idle' })
      return
    }

    setStanding({ status: 'loading', id })
    try {
      const data = await getSeason(id)
      setStanding({ status: 'ready', id, data })
    } catch (error: unknown) {
      setStanding({
        status: 'error',
        id,
        message: error instanceof Error ? error.message : 'Não foi possível consultar a classificação.',
      })
    }
  }

  return (
    <div className="flex flex-col gap-6">
      <form onSubmit={(event) => void submit(event)} className="rounded-2xl border border-line bg-graphite p-4">
        <h2 className="text-lg font-semibold">Nova temporada</h2>
        <p className="mt-1 text-sm text-muted">
          Informe o horário de Brasília. O período não pode cruzar outra temporada. Uma temporada em andamento também pode ser encerrada agora.
        </p>
        <div className="mt-4 grid gap-3">
          <label htmlFor="season-name" className="block text-sm font-medium">
            Nome
            <input
              id="season-name"
              value={name}
              maxLength={80}
              required
              onChange={(event) => setName(event.target.value)}
              className="mt-2 w-full rounded-xl border border-line bg-ink px-3 py-3 text-sm text-paper outline-none"
            />
          </label>
          <label htmlFor="season-description" className="block text-sm font-medium">
            Descrição
            <textarea
              id="season-description"
              value={description}
              maxLength={500}
              rows={3}
              onChange={(event) => setDescription(event.target.value)}
              className="mt-2 w-full resize-y rounded-xl border border-line bg-ink px-3 py-3 text-sm text-paper outline-none"
            />
          </label>
          <div className="grid gap-3 sm:grid-cols-2">
            <label htmlFor="season-start" className="block text-sm font-medium">
              Início
              <input
                id="season-start"
                type="datetime-local"
                value={startsAt}
                required
                step={60}
                onChange={(event) => setStartsAt(event.target.value)}
                className="mt-2 w-full rounded-xl border border-line bg-ink px-3 py-3 text-sm text-paper outline-none"
              />
            </label>
            <label htmlFor="season-end" className="block text-sm font-medium">
              Encerramento
              <input
                id="season-end"
                type="datetime-local"
                value={endsAt}
                required
                step={60}
                onChange={(event) => setEndsAt(event.target.value)}
                className="mt-2 w-full rounded-xl border border-line bg-ink px-3 py-3 text-sm text-paper outline-none"
              />
            </label>
          </div>
        </div>
        {formError ? (
          <p role="alert" className="mt-4 text-sm text-paper">
            {formError}
          </p>
        ) : null}
        {notice ? (
          <p role="status" className="mt-4 text-sm text-gain">
            {notice}
          </p>
        ) : null}
        <button
          type="submit"
          disabled={submitting}
          className="mt-4 rounded-xl bg-brand px-4 py-2.5 text-sm font-semibold text-ink hover:bg-brand-strong disabled:opacity-70"
        >
          {submitting ? 'Criando...' : 'Criar temporada'}
        </button>
      </form>

      {catalog.status === 'loading' ? <LoadingSpinner label="Carregando temporadas..." /> : null}

      {catalog.status === 'error' ? (
        <div className="rounded-2xl border border-dashed border-line px-4 py-8 text-center">
          <p role="alert" className="text-sm text-paper">
            {catalog.message}
          </p>
          <button
            type="button"
            onClick={() => setReloadKey((current) => current + 1)}
            className="mt-4 rounded-xl border border-line px-4 py-2 text-sm text-paper"
          >
            Tentar de novo
          </button>
        </div>
      ) : null}

      {catalog.status === 'ready' ? (
        <div className="flex flex-col gap-6">
          <SeasonGroup
            title="Em andamento"
            seasons={catalog.data.current}
            empty="Nenhuma temporada em andamento."
            confirmingId={confirmingId}
            closingId={closingId}
            onAskClose={setConfirmingId}
            onCancelClose={() => setConfirmingId(null)}
            onClose={(id) => void finishSeason(id)}
          />
          <SeasonGroup title="Agendadas" seasons={catalog.data.scheduled} empty="Nenhuma temporada agendada." />
          <section className="flex flex-col gap-3">
            <h2 className="text-lg font-semibold">Encerradas</h2>
            {catalog.data.closed.length === 0 ? (
              <p className="rounded-2xl border border-dashed border-line px-4 py-8 text-center text-sm text-muted">
                Nenhuma temporada encerrada.
              </p>
            ) : (
              catalog.data.closed.map((season) => (
                <article key={season.id} className="rounded-2xl border border-line bg-graphite p-4">
                  <SeasonFacts season={season} />
                  <p className="mt-2 text-sm text-muted">
                    {season.frozen ? 'Classificação congelada.' : 'Classificação ainda não congelada.'}
                    {season.champions.length > 0
                      ? ` Campeão: ${season.champions.map((person) => person.username).join(', ')}.`
                      : ''}
                  </p>
                  <button
                    type="button"
                    onClick={() => void openStanding(season.id)}
                    className="mt-3 rounded-xl border border-line px-3 py-2 text-sm text-paper"
                  >
                    {standing.status !== 'idle' && standing.id === season.id && standing.status !== 'error'
                      ? 'Ocultar classificação'
                      : 'Ver classificação final'}
                  </button>
                  {standing.status !== 'idle' && standing.id === season.id ? (
                    <StandingPanel standing={standing} />
                  ) : null}
                </article>
              ))
            )}
          </section>
        </div>
      ) : null}
    </div>
  )
}

function SeasonGroup({
  title,
  seasons,
  empty,
  confirmingId = null,
  closingId = null,
  onAskClose,
  onCancelClose,
  onClose,
}: {
  title: string
  seasons: SeasonSummary[]
  empty: string
  confirmingId?: number | null
  closingId?: number | null
  onAskClose?: (id: number) => void
  onCancelClose?: () => void
  onClose?: (id: number) => void
}) {
  return (
    <section className="flex flex-col gap-3">
      <h2 className="text-lg font-semibold">{title}</h2>
      {seasons.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-line px-4 py-8 text-center text-sm text-muted">{empty}</p>
      ) : (
        seasons.map((season) => (
          <article key={season.id} className="rounded-2xl border border-line bg-graphite p-4">
            <SeasonFacts season={season} />
            {onClose ? (
              confirmingId === season.id ? (
                <div className="mt-3 flex flex-wrap items-center gap-2">
                  <p className="w-full text-sm text-muted">Encerrar agora congela a classificação.</p>
                  <button
                    type="button"
                    disabled={closingId !== null}
                    onClick={() => onClose(season.id)}
                    className="rounded-xl bg-brand px-3 py-2 text-sm font-semibold text-ink hover:bg-brand-strong disabled:opacity-70"
                  >
                    {closingId === season.id ? 'Encerrando...' : 'Encerrar temporada'}
                  </button>
                  <button
                    type="button"
                    disabled={closingId !== null}
                    onClick={onCancelClose}
                    className="rounded-xl border border-line px-3 py-2 text-sm text-paper disabled:opacity-70"
                  >
                    Cancelar
                  </button>
                </div>
              ) : (
                <button
                  type="button"
                  disabled={closingId !== null}
                  onClick={() => onAskClose?.(season.id)}
                  className="mt-3 rounded-xl border border-line px-3 py-2 text-sm text-paper disabled:opacity-70"
                >
                  Encerrar temporada
                </button>
              )
            ) : null}
          </article>
        ))
      )}
    </section>
  )
}

function SeasonFacts({ season }: { season: SeasonSummary }) {
  return (
    <div>
      <h3 className="font-semibold">{season.name}</h3>
      {season.description ? <p className="mt-1 text-sm text-muted">{season.description}</p> : null}
      <p className="mt-2 text-sm text-paper">
        {formatDateTime(season.starts_at)} até {formatDateTime(season.ends_at)}
      </p>
    </div>
  )
}

function StandingPanel({ standing }: { standing: Exclude<StandingState, { status: 'idle' }> }) {
  if (standing.status === 'loading') {
    return <LoadingSpinner label="Carregando classificação..." />
  }

  if (standing.status === 'error') {
    return (
      <p role="alert" className="mt-4 text-sm text-paper">
        {standing.message}
      </p>
    )
  }

  const rows = standing.data.ranking

  if (rows.length === 0) {
    return <p className="mt-4 text-sm text-muted">Nenhum jogador nesta classificação.</p>
  }

  return (
    <div className="mt-4 overflow-x-auto">
      <table className="w-full min-w-[36rem] text-left text-sm">
        <thead className="text-muted">
          <tr>
            <th className="px-2 py-2 font-medium">Posição</th>
            <th className="px-2 py-2 font-medium">Jogador</th>
            <th className="px-2 py-2 font-medium">Pontos</th>
            <th className="px-2 py-2 font-medium">Acertos</th>
            <th className="px-2 py-2 font-medium">Liquidadas</th>
            <th className="px-2 py-2 font-medium">Aproveitamento</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={`${row.position}-${row.user_id ?? row.username}`} className="border-t border-line">
              <td className="px-2 py-2">{row.position}</td>
              <td className="px-2 py-2">{row.username}</td>
              <td className="px-2 py-2">{formatDecimal(row.points)}</td>
              <td className="px-2 py-2">{row.hits}</td>
              <td className="px-2 py-2">{row.settled}</td>
              <td className="px-2 py-2">{row.rate === null ? '—' : `${formatDecimal(row.rate)}%`}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
