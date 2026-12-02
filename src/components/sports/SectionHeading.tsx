type SectionHeadingProps = {
  kicker: string
  title: string
  aside?: string
}

export function SectionHeading({ kicker, title, aside }: SectionHeadingProps) {
  return (
    <div className="mb-3 flex items-end justify-between gap-3">
      <div>
        <p className="text-[11px] font-semibold tracking-[0.16em] text-brand uppercase">{kicker}</p>
        <h2 className="text-lg font-semibold">{title}</h2>
      </div>
      {aside ? <p className="text-right text-xs text-muted">{aside}</p> : null}
    </div>
  )
}
