import { useEffect, useId, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { X } from 'lucide-react'
import { isBrazilianState } from '../../data/states.ts'
import { StateSelect } from '../states/StateFlag.tsx'
import { ApiError, type AuthUser, type LoginInput, type RegisterInput } from '../../services/api.ts'
import { BrandMark } from '../layout/BrandMark.tsx'

type AuthMode = 'login' | 'register'

type AuthDialogProps = {
  open: boolean
  onClose: () => void
  onLogin: (input: LoginInput) => Promise<AuthUser>
  onRegister: (input: RegisterInput) => Promise<AuthUser>
  onSuccess: (message: string) => void
}

type FieldErrors = {
  username?: string
  email?: string
  password?: string
  confirmation?: string
  state?: string
  form?: string
}

const emptyFields = { username: '', email: '', password: '', confirmation: '', state: '' }

export function AuthDialog({ open, onClose, onLogin, onRegister, onSuccess }: AuthDialogProps) {
  const titleId = useId()
  const usernameId = useId()
  const emailId = useId()
  const passwordId = useId()
  const confirmationId = useId()
  const stateId = useId()
  const panelRef = useRef<HTMLDivElement>(null)
  const [mode, setMode] = useState<AuthMode>('login')
  const [fields, setFields] = useState(emptyFields)
  const [errors, setErrors] = useState<FieldErrors>({})
  const [submitting, setSubmitting] = useState(false)

  useEffect(() => {
    if (!open) return
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape' && !submitting) onClose()
    }
    window.addEventListener('keydown', onKey)
    panelRef.current?.focus()
    return () => window.removeEventListener('keydown', onKey)
  }, [open, onClose, submitting])

  if (!open) return null

  function update(name: keyof typeof emptyFields, value: string) {
    setFields((current) => ({ ...current, [name]: value }))
    setErrors((current) => ({ ...current, [name]: undefined, form: undefined }))
  }

  function switchMode(next: AuthMode) {
    if (submitting || next === mode) return
    setMode(next)
    setErrors({})
    setFields((current) => ({ ...current, password: '', confirmation: '' }))
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const nextErrors = validate(mode, fields)
    if (hasErrors(nextErrors)) {
      setErrors(nextErrors)
      return
    }

    setSubmitting(true)
    setErrors({})
    const email = fields.email.trim().toLowerCase()
    const password = fields.password

    try {
      if (mode === 'register') {
        const user = await onRegister({
          username: fields.username.trim().toLowerCase(),
          email,
          password,
          passwordConfirmation: fields.confirmation,
          state: fields.state,
        })
        onSuccess(`Conta criada. Você entrou como ${user.username}.`)
      } else {
        const user = await onLogin({ email, password })
        onSuccess(`Você entrou como ${user.username}.`)
      }
    } catch (error) {
      setErrors(readAuthError(error))
    } finally {
      setSubmitting(false)
    }
  }

  const title = mode === 'login' ? 'Entrar' : 'Criar conta'
  const subtitle = mode === 'login'
    ? 'Use o e-mail e a senha da sua conta.'
    : 'A UF entra no ranking estadual. Contas antigas continuam sem essa etapa.'

  return (
    <div
      className="fixed inset-0 z-50 overflow-y-auto bg-black/75 p-3 sm:p-6"
      onClick={submitting ? undefined : onClose}
    >
      <div className="flex min-h-full items-center justify-center">
        <div
          ref={panelRef}
          role="dialog"
          aria-modal="true"
          aria-labelledby={titleId}
          tabIndex={-1}
          className="grid w-full max-w-4xl overflow-hidden rounded-3xl border border-line bg-graphite shadow-2xl outline-none md:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]"
          onClick={(event) => event.stopPropagation()}
        >
          <aside className="relative hidden flex-col justify-between overflow-hidden bg-ink px-8 py-10 md:flex">
            <div
              aria-hidden="true"
              className="pointer-events-none absolute inset-0"
              style={{
                background:
                  'radial-gradient(circle at 15% 10%, rgba(255,122,26,0.28), transparent 36%), radial-gradient(circle at 90% 90%, rgba(255,122,26,0.12), transparent 32%)',
              }}
            />
            <BrandMark size="lg" />
            <div className="relative">
              <p className="text-[11px] font-semibold tracking-[0.18em] text-brand uppercase">Simulação</p>
              <p className="mt-3 text-3xl leading-tight font-semibold">O campeonato começa na sua conta.</p>
              <p className="mt-3 text-sm leading-relaxed text-muted">
                Partidas, cotações e ranking com créditos virtuais. Não há dinheiro real.
              </p>
            </div>
            <ul className="relative space-y-2 text-sm">
              <li>Próximos 7 dias de futebol</li>
              <li>Cotação pré-jogo de uma casa</li>
              <li>Pontos pela odd de cada acerto</li>
            </ul>
          </aside>

          <div className="relative max-h-[calc(100dvh-1.5rem)] overflow-y-auto px-5 py-6 sm:px-8">
            <button
              type="button"
              onClick={onClose}
              disabled={submitting}
              aria-label="Fechar"
              className="absolute top-4 right-4 rounded-lg p-1.5 text-muted hover:bg-panel hover:text-paper disabled:opacity-50"
            >
              <X size={18} />
            </button>

            <div className="mb-6 md:hidden">
              <BrandMark />
            </div>

            <h2 id={titleId} className="text-2xl font-semibold">
              {title}
            </h2>
            <p className="mt-1 mb-5 text-sm text-muted">{subtitle}</p>

            <div className="relative mb-5 grid grid-cols-2 rounded-xl bg-ink p-1" role="tablist" aria-label="Forma de acesso">
              <span
                aria-hidden="true"
                className={`absolute top-1 bottom-1 left-1 w-[calc(50%-0.25rem)] rounded-lg bg-panel shadow-sm transition-transform duration-300 ease-out ${
                  mode === 'register' ? 'translate-x-full' : 'translate-x-0'
                }`}
              />
              <ModeButton active={mode === 'login'} disabled={submitting} onClick={() => switchMode('login')}>
                Entrar
              </ModeButton>
              <ModeButton active={mode === 'register'} disabled={submitting} onClick={() => switchMode('register')}>
                Criar conta
              </ModeButton>
            </div>

            <form key={mode} onSubmit={submit} noValidate className="auth-rise space-y-3.5">
              {mode === 'register' ? (
                <Field
                  id={usernameId}
                  label="Nome de usuário"
                  placeholder="Digite seu nome de usuário..."
                  value={fields.username}
                  autoComplete="username"
                  disabled={submitting}
                  error={errors.username}
                  onChange={(value) => update('username', value)}
                />
              ) : null}

              <Field
                id={emailId}
                label="E-mail"
                placeholder="Digite seu e-mail..."
                type="email"
                value={fields.email}
                autoComplete="email"
                disabled={submitting}
                error={errors.email}
                onChange={(value) => update('email', value)}
              />

              <Field
                id={passwordId}
                label="Senha"
                placeholder="Digite sua senha..."
                type="password"
                value={fields.password}
                autoComplete={mode === 'login' ? 'current-password' : 'new-password'}
                disabled={submitting}
                error={errors.password}
                onChange={(value) => update('password', value)}
              />

              {mode === 'register' ? (
                <>
                  <Field
                    id={confirmationId}
                    label="Confirmar senha"
                    placeholder="Digite a senha novamente..."
                    type="password"
                    value={fields.confirmation}
                    autoComplete="new-password"
                    disabled={submitting}
                    error={errors.confirmation}
                    onChange={(value) => update('confirmation', value)}
                  />
                  <label className="block" htmlFor={stateId}>
                    <span className="mb-1.5 block text-xs font-semibold tracking-wide text-muted uppercase">Estado</span>
                    <StateSelect
                      id={stateId}
                      value={fields.state}
                      disabled={submitting}
                      invalid={Boolean(errors.state)}
                      describedBy={errors.state ? `${stateId}-error` : undefined}
                      onChange={(next) => update('state', next)}
                      className={controlClass(Boolean(errors.state))}
                    />
                    {errors.state ? <FieldError id={`${stateId}-error`}>{errors.state}</FieldError> : null}
                  </label>
                </>
              ) : null}

              {errors.form ? (
                <p role="alert" className="rounded-xl border border-red-400/40 bg-red-500/10 px-3 py-2.5 text-sm text-red-100">
                  {errors.form}
                </p>
              ) : null}

              <button
                type="submit"
                disabled={submitting}
                aria-busy={submitting}
                className="mt-1 flex w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 py-3 text-sm font-semibold text-ink transition hover:bg-brand-strong focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-wait disabled:opacity-70"
              >
                {submitting ? <Spinner /> : null}
                {submitting ? (mode === 'login' ? 'Entrando...' : 'Criando conta...') : title}
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  )
}

function ModeButton({
  active,
  disabled,
  onClick,
  children,
}: {
  active: boolean
  disabled: boolean
  onClick: () => void
  children: string
}) {
  return (
    <button
      type="button"
      role="tab"
      aria-selected={active}
      disabled={disabled}
      onClick={onClick}
      className={`relative z-10 rounded-lg px-3 py-2 text-sm font-semibold transition-colors ${
        active ? 'text-paper' : 'text-muted hover:text-paper'
      }`}
    >
      {children}
    </button>
  )
}

function Field({
  id,
  label,
  placeholder,
  value,
  type = 'text',
  autoComplete,
  disabled,
  error,
  onChange,
}: {
  id: string
  label: string
  placeholder: string
  value: string
  type?: string
  autoComplete: string
  disabled: boolean
  error?: string
  onChange: (value: string) => void
}) {
  const errorId = `${id}-error`
  return (
    <label className="block" htmlFor={id}>
      <span className="mb-1.5 block text-xs font-semibold tracking-wide text-muted uppercase">{label}</span>
      <input
        id={id}
        type={type}
        value={value}
        placeholder={placeholder}
        autoComplete={autoComplete}
        disabled={disabled}
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? errorId : undefined}
        onChange={(event) => onChange(event.target.value)}
        className={controlClass(Boolean(error))}
      />
      {error ? <FieldError id={errorId}>{error}</FieldError> : null}
    </label>
  )
}

function FieldError({ id, children }: { id: string; children: ReactNode }) {
  return (
    <span id={id} role="alert" className="mt-1.5 block text-xs text-red-100">
      {children}
    </span>
  )
}

function controlClass(invalid: boolean): string {
  return `w-full rounded-xl border bg-ink px-3 py-2.5 text-sm text-paper transition outline-none placeholder:text-muted focus:ring-2 disabled:opacity-70 ${
    invalid
      ? 'border-red-400/80 focus:border-red-300 focus:ring-red-400/30'
      : 'border-line focus:border-brand focus:ring-brand/25'
  }`
}

function Spinner() {
  return <span aria-hidden="true" className="h-4 w-4 animate-spin rounded-full border-2 border-ink/25 border-t-ink" />
}

function validate(mode: AuthMode, fields: typeof emptyFields): FieldErrors {
  const errors: FieldErrors = {}
  const email = fields.email.trim().toLowerCase()

  if (mode === 'register') {
    const username = fields.username.trim().toLowerCase()
    if (!username) errors.username = 'Informe um nome de usuário.'
    else if (username.length < 3 || username.length > 30 || !/^[a-z0-9_]+$/.test(username)) {
      errors.username = 'Use de 3 a 30 caracteres: letras, números e _.'
    }
    if (!fields.state) errors.state = 'Informe seu estado.'
    else if (!isBrazilianState(fields.state)) errors.state = 'Informe uma UF válida.'
  }

  if (!email) errors.email = 'Informe um e-mail.'
  else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.email = 'Informe um e-mail válido.'

  if (!fields.password) errors.password = 'Informe uma senha.'
  else if (fields.password.length < 8) errors.password = 'A senha precisa ter pelo menos 8 caracteres.'

  if (mode === 'register' && fields.password !== fields.confirmation) {
    errors.confirmation = 'A confirmação da senha não confere.'
  }

  return errors
}

function hasErrors(errors: FieldErrors): boolean {
  return Object.values(errors).some((value) => Boolean(value))
}

function readAuthError(error: unknown): FieldErrors {
  if (!(error instanceof ApiError)) {
    return { form: 'Não foi possível conectar à API.' }
  }

  const confirmation = error.fieldErrors.password?.find((message) => message.toLowerCase().includes('confirma'))
  const password = error.fieldErrors.password?.find((message) => message !== confirmation)
  const field = error.fieldErrors.username || error.fieldErrors.email || error.fieldErrors.password || error.fieldErrors.state

  return {
    username: error.fieldErrors.username?.[0],
    email: error.fieldErrors.email?.[0],
    password,
    confirmation,
    state: error.fieldErrors.state?.[0],
    form: field ? undefined : error.message,
  }
}
