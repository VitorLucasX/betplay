import { useEffect, useState } from 'react'
import { Medal } from '../components/achievements/Medal.tsx'
import { LoadingSpinner } from '../components/layout/LoadingSpinner.tsx'
import { ProfileAvatar } from '../components/profile/ProfileAvatar.tsx'
import { PatentMark } from '../components/ranked/PatentMark.tsx'
import { StateFlag } from '../components/states/StateFlag.tsx'
import { stateName } from '../data/states.ts'
import { getPublicAchievements, getPublicProfile, type PublicAchievements, type PublicProfile } from '../services/api.ts'
import { formatDateTime, formatDecimal } from '../utils/format.ts'

type PublicProfilePageProps = {
  userId: number
  viewerId: number | null
  onBack: () => void
  backLabel?: string
}

type ProfileState =
  | { status: 'idle' }
  | { status: 'ready'; userId: number; data: PublicProfile }
  | { status: 'error'; userId: number; message: string }

const RESULT_LABEL = {
  ganho: 'Acerto',
  perdido: 'Erro',
  anulado: 'Anulada',
} as const

type MedalState =
  | { status: 'idle' }
  | { status: 'ready'; userId: number; data: PublicAchievements }
  | { status: 'error'; userId: number }

export function PublicProfilePage({ userId, viewerId, onBack, backLabel = 'Voltar ao ranking' }: PublicProfilePageProps) {
  const [profile, setProfile] = useState<ProfileState>({ status: 'idle' })
  const [medals, setMedals] = useState<MedalState>({ status: 'idle' })

  useEffect(() => {
    let active = true
    const requestedId = userId
    getPublicProfile(requestedId)
      .then((data) => {
        if (!active) return
        setProfile({ status: 'ready', userId: requestedId, data })
      })
      .catch((error: unknown) => {
        if (!active) return
        setProfile({
          status: 'error',
          userId: requestedId,
          message: error instanceof Error ? error.message : 'Não foi possível carregar o perfil.',
        })
      })
    return () => {
      active = false
    }
  }, [userId])

  useEffect(() => {
    let active = true
    const requestedId = userId
    getPublicAchievements(requestedId)
      .then((data) => {
        if (!active) return
        setMedals({ status: 'ready', userId: requestedId, data })
      })
      .catch(() => {
        if (!active) return
        setMedals({ status: 'error', userId: requestedId })
      })
    return () => {
      active = false
    }
  }, [userId])

  const current = profile.status !== 'idle' && profile.userId === userId ? profile : null
  const medalBoard = medals.status !== 'idle' && medals.userId === userId ? medals : null

  return (
    <div className="space-y-4">
      <button type="button" onClick={onBack} className="text-xs font-semibold text-brand hover:text-brand-strong">
        {backLabel}
      </button>

      {current === null ? (
        <LoadingSpinner label="Carregando o perfil..." />
      ) : null}

      {current?.status === 'error' ? (
        <p role="alert" className="rounded-2xl border border-line bg-graphite px-4 py-4 text-sm text-muted">
          {current.message}
        </p>
      ) : null}

      {current?.status === 'ready' ? (
        <ProfileBody
          data={current.data}
          yours={viewerId !== null && viewerId === current.data.id}
          medals={medalBoard}
        />
      ) : null}
    </div>
  )
}

function ProfileBody({ data, yours, medals }: { data: PublicProfile; yours: boolean; medals: MedalState | null }) {
  const { selections, position } = data
  const stateLabel = data.state === null ? 'Sem UF' : `${stateName(data.state)} (${data.state})`
  const voids = selections.voids > 0 ? `${selections.voids} anulada${selections.voids === 1 ? '' : 's'} na conta` : 'sem anuladas'

  return (
    <section className="space-y-4" aria-label={`Perfil público de ${data.username}`}>
      <div className="flex items-center gap-4 rounded-2xl border border-line bg-graphite p-4">
        <ProfileAvatar avatar={data.avatar} userId={data.id} size="lg" />
        <div className="min-w-0">
          <p className="text-[11px] font-semibold tracking-[0.16em] text-brand uppercase">Jogador</p>
          <h2 className="flex min-w-0 items-center gap-2 text-xl font-semibold">
            <StateFlag code={data.state} className="h-4 w-6" />
            <span className="truncate">{data.username}</span>
            {yours ? <span className="text-sm font-semibold text-brand">Você</span> : null}
          </h2>
          <p className="mt-0.5"><PatentMark patent={data.ranked?.patent} label={data.ranked?.label ?? null} size="md" /></p>
          <p className="text-sm text-muted">{stateLabel}</p>
        </div>
      </div>

      <p className="text-sm text-muted">
        Os números contam seleções liquidadas. Seleção ganha vale a odd registrada × 10. Perdida ou anulada vale zero.
      </p>

      <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
        <Stat label="Pontos" value={formatDecimal(data.points)} detail="odd ganha × 10" />
        <Stat label="Ranking geral" value={place(position.general)} detail="entre todos" />
        <Stat label="Ranking estadual" value={data.state === null ? 'Sem UF' : place(position.state)} detail={stateLabel} />
        <Stat label="Liquidadas" value={String(selections.settled)} detail={voids} />
        <Stat label="Acertos" value={String(selections.hits)} detail="seleções ganhas" />
        <Stat label="Erros" value={String(selections.misses)} detail="seleções perdidas" />
        <Stat
          label="Aproveitamento"
          value={selections.rate === null ? '—' : `${formatDecimal(selections.rate)}%`}
          detail="acertos sobre liquidadas"
        />
      </dl>

      <MedalStrip medals={medals} />

      <div className="rounded-2xl border border-line bg-graphite p-4">
        <h3 className="mb-2 text-sm font-semibold">Últimas seleções liquidadas</h3>
        {data.recent.length === 0 ? (
          <p className="text-sm text-muted">Nenhuma seleção liquidada ainda.</p>
        ) : (
          <ul>
            {data.recent.map((item) => (
              <li key={item.id} className="grid grid-cols-[minmax(0,1fr)_auto] gap-3 border-b border-line py-2.5 last:border-b-0">
                <div className="min-w-0">
                  <p className="truncate text-sm font-semibold">{item.home_team} x {item.away_team}</p>
                  <p className="truncate text-[11px] text-muted">
                    {formatDateTime(item.counted_at)}
                    {item.result ? ` · ${item.result}` : ''}
                    {' · '}
                    odd {formatDecimal(item.odd)}
                  </p>
                </div>
                <div className="text-right">
                  <p className={`text-xs font-semibold ${item.status === 'ganho' ? 'text-gain' : 'text-muted'}`}>
                    {RESULT_LABEL[item.status]}
                  </p>
                  <p className="text-sm font-semibold tabular-nums">{formatDecimal(item.points)}</p>
                </div>
              </li>
            ))}
          </ul>
        )}
      </div>
    </section>
  )
}

function MedalStrip({ medals }: { medals: MedalState | null }) {
  if (medals === null || medals.status === 'idle') {
    return <LoadingSpinner label="Carregando conquistas..." />
  }

  if (medals.status === 'error') {
    return <p className="text-sm text-muted">Conquistas indisponíveis.</p>
  }

  const featured = medals.data.medals.slice(0, 6)
  const rest = medals.data.medals.slice(6)

  return (
    <section className="rounded-2xl border border-line bg-graphite p-4" aria-label="Conquistas públicas">
      <div className="flex items-baseline justify-between gap-3">
        <h3 className="text-sm font-semibold">Conquistas</h3>
        <p className="text-[11px] text-muted">
          {medals.data.unlocked} de {medals.data.total} · {formatDecimal(medals.data.percent)}%
        </p>
      </div>
      {featured.length === 0 ? (
        <p className="mt-2 text-sm text-muted">Nenhuma conquista desbloqueada.</p>
      ) : (
        <ul className="mt-3 grid grid-cols-3 gap-3 sm:grid-cols-6">
          {featured.map((medal) => (
            <li key={medal.code} className="min-w-0 text-center">
              <Medal category={medal.category} tier={medal.tier} unlocked className="mx-auto h-14 w-14" />
              <p className="mt-1 truncate text-[11px] font-semibold">{medal.name}</p>
            </li>
          ))}
        </ul>
      )}
      {rest.length > 0 ? (
        <ul className="mt-3 flex flex-wrap gap-2">
          {rest.map((medal) => (
            <li key={medal.code} className="flex min-w-0 items-center gap-1.5 rounded-full border border-line px-2 py-1">
              <Medal category={medal.category} tier={medal.tier} unlocked className="h-6 w-6" />
              <span className="truncate text-[11px]">{medal.name}</span>
            </li>
          ))}
        </ul>
      ) : null}
    </section>
  )
}

function Stat({ label, value, detail }: { label: string; value: string; detail: string }) {
  return (
    <div className="rounded-2xl border border-line bg-graphite px-3 py-2.5">
      <dt className="text-[10px] font-semibold tracking-wider text-muted uppercase">{label}</dt>
      <dd className="mt-1 text-lg font-semibold tabular-nums">{value}</dd>
      <p className="text-[11px] text-muted">{detail}</p>
    </div>
  )
}

function place(position: number | null): string {
  return position === null ? '—' : `${position}º`
}
