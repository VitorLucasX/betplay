import { useId, useState, type FormEvent } from 'react'
import { isBrazilianState } from '../../data/states.ts'
import { StateSelect } from '../states/StateFlag.tsx'
import { ApiError } from '../../services/api.ts'
import { useAuth } from '../../auth/useAuth.ts'
import { PROFILE_AVATARS, ProfileAvatar } from './ProfileAvatar.tsx'

type ProfilePageProps = {
  onEnter: () => void
}

export function ProfilePage({ onEnter }: ProfilePageProps) {
  const auth = useAuth()
  const user = auth.user

  if (!user) {
    return (
      <section className="rounded-2xl border border-line bg-graphite px-4 py-8 text-center">
        <h2 className="text-lg font-semibold">Meu perfil</h2>
        <p className="mx-auto mt-2 max-w-md text-sm text-muted">
          Entre na conta para trocar a senha, o estado e a foto.
        </p>
        <button
          type="button"
          onClick={onEnter}
          className="mt-4 rounded-xl bg-brand px-4 py-2.5 text-sm font-semibold text-ink hover:bg-brand-strong"
        >
          Entrar
        </button>
      </section>
    )
  }

  return <ProfileEditor />
}

function ProfileEditor() {
  const auth = useAuth()
  const user = auth.user
  const stateId = useId()
  const photoId = useId()
  const currentId = useId()
  const nextId = useId()
  const confirmId = useId()
  const [state, setState] = useState(user?.state ?? '')
  const [stateMessage, setStateMessage] = useState<string | null>(null)
  const [stateError, setStateError] = useState<string | null>(null)
  const [savingState, setSavingState] = useState(false)
  const [avatarError, setAvatarError] = useState<string | null>(null)
  const [savingAvatar, setSavingAvatar] = useState(false)
  const [photoVersion, setPhotoVersion] = useState(0)
  const [currentPassword, setCurrentPassword] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [passwordMessage, setPasswordMessage] = useState<string | null>(null)
  const [passwordError, setPasswordError] = useState<string | null>(null)
  const [savingPassword, setSavingPassword] = useState(false)

  if (!user) return null

  async function chooseAvatar(avatar: string | null) {
    setAvatarError(null)
    setSavingAvatar(true)
    try {
      await auth.updateAvatar(avatar)
    } catch (error) {
      setAvatarError(readError(error, 'avatar'))
    } finally {
      setSavingAvatar(false)
    }
  }

  async function uploadPhoto(file: File) {
    setAvatarError(null)
    setSavingAvatar(true)
    try {
      await auth.updatePhoto(file)
      setPhotoVersion(Date.now())
    } catch (error) {
      setAvatarError(readError(error, 'photo'))
    } finally {
      setSavingAvatar(false)
    }
  }

  async function saveState(event: FormEvent) {
    event.preventDefault()
    setStateMessage(null)
    setStateError(null)
    if (!isBrazilianState(state)) {
      setStateError('Informe uma UF válida.')
      return
    }
    setSavingState(true)
    try {
      await auth.updateState(state)
      setStateMessage('Estado atualizado.')
    } catch (error) {
      setStateError(readError(error, 'state'))
    } finally {
      setSavingState(false)
    }
  }

  async function savePassword(event: FormEvent) {
    event.preventDefault()
    setPasswordMessage(null)
    setPasswordError(null)
    setSavingPassword(true)
    try {
      await auth.updatePassword({
        currentPassword,
        password,
        passwordConfirmation: confirmation,
      })
      setCurrentPassword('')
      setPassword('')
      setConfirmation('')
      setPasswordMessage('Senha atualizada.')
    } catch (error) {
      setPasswordError(passwordFailure(error))
    } finally {
      setSavingPassword(false)
    }
  }

  return (
    <div className="w-full max-w-lg space-y-4">
      {user.is_admin ? (
        <p className="text-sm font-semibold tracking-wide text-brand" title="Administrador">
          {user.username} - SA
        </p>
      ) : null}
      <section className="rounded-2xl border border-line bg-graphite p-4">
        <h2 className="text-lg font-semibold">Foto</h2>
        <p className="mt-1 text-sm text-muted">
          {user.avatar === null
            ? 'Sem foto até você escolher um jogador ou enviar uma imagem.'
            : 'Esta foto aparece no ranking.'}
        </p>
        {user.avatar === 'photo' ? (
          <div className="mt-4">
            <ProfileAvatar avatar={user.avatar} userId={user.id} size="lg" cacheKey={photoVersion} />
          </div>
        ) : null}
        <div className="mt-4 flex flex-wrap items-center gap-3">
          <button
            type="button"
            aria-pressed={user.avatar === null}
            disabled={savingAvatar}
            onClick={() => void chooseAvatar(null)}
            className={choiceClass(user.avatar === null)}
          >
            <ProfileAvatar avatar={null} size="lg" />
          </button>
          {PROFILE_AVATARS.map((item) => (
            <button
              key={item.id}
              type="button"
              aria-label={item.label}
              aria-pressed={user.avatar === item.id}
              disabled={savingAvatar}
              onClick={() => void chooseAvatar(item.id)}
              className={choiceClass(user.avatar === item.id)}
            >
              <ProfileAvatar avatar={item.id} size="lg" />
            </button>
          ))}
        </div>
        <label htmlFor={photoId} className="mt-4 block text-sm font-medium">
          Enviar foto
          <input
            id={photoId}
            type="file"
            accept="image/jpeg,image/png,image/webp"
            disabled={savingAvatar}
            onChange={(event) => {
              const file = event.target.files?.[0]
              event.target.value = ''
              if (file) void uploadPhoto(file)
            }}
            className="mt-2 block w-full text-sm text-muted file:mr-3 file:rounded-lg file:border-0 file:bg-brand file:px-3 file:py-2 file:text-sm file:font-semibold file:text-ink"
          />
        </label>
        <p className="mt-2 text-xs text-muted">JPG, PNG ou WebP, até 2 MB.</p>
        {avatarError ? <p className="mt-3 text-sm text-red-200">{avatarError}</p> : null}
      </section>

      <form onSubmit={(event) => void saveState(event)} className="rounded-2xl border border-line bg-graphite p-4">
        <h2 className="text-lg font-semibold">Estado</h2>
        <label htmlFor={stateId} className="mt-4 block text-sm font-medium">
          UF no ranking estadual
          <StateSelect id={stateId} value={state} onChange={setState} />
        </label>
        {stateError ? <p className="mt-3 text-sm text-red-200">{stateError}</p> : null}
        {stateMessage ? <p className="mt-3 text-sm text-paper">{stateMessage}</p> : null}
        <button
          type="submit"
          disabled={savingState}
          className="mt-4 rounded-xl bg-brand px-4 py-2.5 text-sm font-semibold text-ink hover:bg-brand-strong disabled:opacity-70"
        >
          {savingState ? 'Salvando...' : 'Salvar estado'}
        </button>
      </form>

      <form onSubmit={(event) => void savePassword(event)} className="rounded-2xl border border-line bg-graphite p-4">
        <h2 className="text-lg font-semibold">Senha</h2>
        <div className="mt-4 space-y-3">
          <Field id={currentId} label="Senha atual" value={currentPassword} onChange={setCurrentPassword} placeholder="Digite a senha atual..." />
          <Field id={nextId} label="Nova senha" value={password} onChange={setPassword} placeholder="Digite a nova senha..." />
          <Field id={confirmId} label="Confirmar nova senha" value={confirmation} onChange={setConfirmation} placeholder="Digite a senha novamente..." />
        </div>
        {passwordError ? <p className="mt-3 text-sm text-red-200">{passwordError}</p> : null}
        {passwordMessage ? <p className="mt-3 text-sm text-paper">{passwordMessage}</p> : null}
        <button
          type="submit"
          disabled={savingPassword}
          className="mt-4 rounded-xl bg-brand px-4 py-2.5 text-sm font-semibold text-ink hover:bg-brand-strong disabled:opacity-70"
        >
          {savingPassword ? 'Salvando...' : 'Salvar senha'}
        </button>
      </form>
    </div>
  )
}

function Field({
  id,
  label,
  value,
  onChange,
  placeholder,
}: {
  id: string
  label: string
  value: string
  onChange: (value: string) => void
  placeholder: string
}) {
  return (
    <label htmlFor={id} className="block text-sm font-medium">
      {label}
      <input
        id={id}
        type="password"
        value={value}
        autoComplete="off"
        placeholder={placeholder}
        onChange={(event) => onChange(event.target.value)}
        className="mt-2 w-full rounded-xl border border-line bg-ink px-3 py-3 text-sm text-paper outline-none placeholder:text-muted"
      />
    </label>
  )
}

function choiceClass(selected: boolean): string {
  return `rounded-2xl p-0.5 transition disabled:opacity-60 ${
    selected ? 'ring-2 ring-brand' : 'hover:ring-2 hover:ring-brand/50'
  }`
}

function readError(error: unknown, field: string): string {
  if (!(error instanceof ApiError)) return 'Não foi possível salvar.'
  return error.fieldErrors[field]?.[0] ?? error.message
}

function passwordFailure(error: unknown): string {
  if (!(error instanceof ApiError)) return 'Não foi possível salvar.'
  return error.fieldErrors.current_password?.[0] ?? error.fieldErrors.password?.[0] ?? error.message
}
