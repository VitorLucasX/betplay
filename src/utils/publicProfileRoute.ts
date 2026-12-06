const PROFILE_PATH = /^\/jogadores\/(\d+)$/

export function publicProfilePath(userId: number): string {
  return `/jogadores/${userId}`
}

export function publicProfileId(pathname: string): number | null {
  const match = PROFILE_PATH.exec(pathname)
  if (!match) return null
  const id = Number(match[1])
  return Number.isSafeInteger(id) && id >= 1 ? id : null
}
