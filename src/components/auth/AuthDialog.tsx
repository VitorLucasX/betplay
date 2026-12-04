import { useId, useState, type FormEvent } from 'react'
import { Dialog } from '../layout/Dialog.tsx'
import { ApiError, type AuthUser, type LoginInput, type RegisterInput } from '../../services/api.ts'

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
  form?: string
}

const emptyFields = { username: '', email: '', password: '', confirmation: '' }

export function AuthDialog({ open, onClose, onLogin, onRegister, onSuccess }: AuthDialogProps) {
  const usernameId = useId()
  const emailId = useId()
  const passwordId = useId()
  const confirmationId = useId()
  const [mode, setMode] = useState<AuthMode>('login')
  const [fields, setFields] = useState(emptyFields)
  const [errors, setErrors] = useState<FieldErrors>({})
  const [submitting, setSubmitting] = useState(false)

  function update(name: keyof typeof emptyFields, value: string) {
    setFields((current) => ({ ...current, [name]: value }))
    setErrors((current) => ({ ...current, [name]: undefined, form: undefined }))
  }

  function switchMode(next: AuthMode) {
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

  return (
    <Dialog open={open} title={title} onClose={submitting ? () => undefined : onClose}>
      <div className="mb-4 grid grid-cols-2 gap-1 rounded-xl bg-ink p-1" role="tablist" aria-label="Forma de acesso">
        <ModeButton active={mode === 'login'} onClick={() => switchMode('login')} disabled={submitting}>
          Entrar
        </ModeButton>
        <ModeButton active={mode === 'register'} onClick={() => switchMode('register')} disabled={submitting}>
          Criar conta
        </ModeButton>
      </div>

      <form onSubmit={submit} noValidate className="space-y-3">
        {mode === 'register' ? (
          <Field
            id={usernameId}
            label="Nome de usuário"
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
          type="password"
          value={fields.password}
          autoComplete={mode === 'login' ? 'current-password' : 'new-password'}
          disabled={submitting}
          error={errors.password}
          onChange={(value) => update('password', value)}
        />

        {mode === 'register' ? (
          <Field
            id={confirmationId}
            label="Confirmar senha"
            type="password"
            value={fields.confirmation}
            autoComplete="new-password"
            disabled={submitting}
            error={errors.confirmation}
            onChange={(value) => update('confirmation', value)}
          />
        ) : null}

        {errors.form ? (
          <p role="alert" className="rounded-xl border border-red-500/40 bg-red-500/10 px-3 py-2 text-sm text-red-100">
            {errors.form}
          </p>
        ) : null}

        <button
          type="submit"
          disabled={submitting}
          className="w-full rounded-xl bg-brand px-4 py-3 text-sm font-semibold text-ink hover:bg-brand-strong disabled:cursor-wait disabled:opacity-70"
        >
          {submitting ? (mode === 'login' ? 'Entrando...' : 'Criando conta...') : title}
        </button>
      </form>
    </Dialog>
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
      className={
        active
          ? 'rounded-lg bg-panel px-3 py-2 text-sm font-semibold text-paper'
          : 'rounded-lg px-3 py-2 text-sm font-semibold text-muted hover:text-paper'
      }
    >
      {children}
    </button>
  )
}

function Field({
  id,
  label,
  value,
  type = 'text',
  autoComplete,
  disabled,
  error,
  onChange,
}: {
  id: string
  label: string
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
      <span className="mb-1.5 block text-xs font-medium text-muted">{label}</span>
      <input
        id={id}
        type={type}
        value={value}
        autoComplete={autoComplete}
        disabled={disabled}
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? errorId : undefined}
        onChange={(event) => onChange(event.target.value)}
        className={`w-full rounded-xl border bg-ink px-3 py-2.5 text-sm text-paper outline-none placeholder:text-muted disabled:opacity-70 ${
          error ? 'border-red-400/70' : 'border-line'
        }`}
      />
      {error ? (
        <span id={errorId} role="alert" className="mt-1.5 block text-xs text-red-100">
          {error}
        </span>
      ) : null}
    </label>
  )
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

  return {
    username: error.fieldErrors.username?.[0],
    email: error.fieldErrors.email?.[0],
    password,
    confirmation,
    form: error.fieldErrors.username || error.fieldErrors.email || error.fieldErrors.password ? undefined : error.message,
  }
}
