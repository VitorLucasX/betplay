import { avatarPhotoUrl } from '../../services/api.ts'

export const PROFILE_AVATARS = [
  { id: 'a1', label: 'Atacante' },
  { id: 'a2', label: 'Goleiro' },
  { id: 'a3', label: 'Meia' },
  { id: 'a4', label: 'Zagueiro' },
  { id: 'a5', label: 'Bola' },
  { id: 'a6', label: 'Troféu' },
  { id: 'a7', label: 'Árbitro' },
  { id: 'a8', label: 'Estádio' },
] as const

export type ProfileAvatarId = (typeof PROFILE_AVATARS)[number]['id']

const SIZES = {
  sm: 'h-8 w-8 text-[8px]',
  md: 'h-9 w-9 text-[8px]',
  lg: 'h-20 w-20 text-xs',
} as const

type ProfileAvatarProps = {
  avatar: string | null
  userId?: number
  size?: keyof typeof SIZES
  cacheKey?: number
}

export function ProfileAvatar({ avatar, userId, size = 'md', cacheKey = 0 }: ProfileAvatarProps) {
  const box = `${SIZES[size]} shrink-0`
  const preset = PROFILE_AVATARS.some((item) => item.id === avatar)

  if (preset) {
    return <img src={`/avatars/${avatar}.png`} alt="" className={`${box} object-contain`} />
  }

  if (avatar === 'photo' && userId !== undefined) {
    const version = cacheKey > 0 ? `?v=${cacheKey}` : ''
    return <img src={`${avatarPhotoUrl(userId)}${version}`} alt="" className={`${box} rounded-lg object-cover`} />
  }

  return (
    <span className={`${box} grid place-items-center rounded-lg bg-panel px-0.5 text-center leading-tight font-semibold text-muted`}>
      Sem foto
    </span>
  )
}
