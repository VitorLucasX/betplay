import { adminNavItem, navItems, type NavItem } from '../../data/navigation.ts'
import type { NavSection } from '../../types/index.ts'

type SidebarProps = {
  section: NavSection
  variant: 'vertical' | 'horizontal'
  showAdmin?: boolean
  onSelect: (section: NavSection) => void
}

export function Sidebar({ section, variant, showAdmin = false, onSelect }: SidebarProps) {
  const items = showAdmin ? [...navItems, adminNavItem] : navItems

  if (variant === 'horizontal') {
    return (
      <div>
        <nav aria-label="Seções" className="flex gap-2 overflow-x-auto px-4 py-2.5">
          {items.map((item) => (
            <NavButton
              key={item.id}
              item={item}
              active={item.id === section}
              compact
              onSelect={onSelect}
            />
          ))}
        </nav>
        <p className="px-4 pb-2.5 text-[11px] leading-relaxed text-muted">{recreationalNotice}</p>
      </div>
    )
  }

  return (
    <div className="flex h-full flex-col bg-graphite">
      <nav aria-label="Seções" className="flex flex-col gap-1 px-3 py-4">
        <p className="px-3 pt-1 pb-2 text-[11px] font-semibold tracking-[0.16em] text-muted uppercase">
          Menu
        </p>
        {items.map((item) => (
          <NavButton
            key={item.id}
            item={item}
            active={item.id === section}
            compact={false}
            onSelect={onSelect}
          />
        ))}
      </nav>
      <div className="mt-auto px-3 pb-4">
        <p className="rounded-2xl border border-line bg-ink/60 px-3 py-3 text-xs leading-relaxed text-muted">
          {recreationalNotice}
        </p>
      </div>
    </div>
  )
}

const recreationalNotice =
  'Jogo recreativo. Não tem relação com apostas que envolvem dinheiro real. Não há depósitos, saques ou prêmios.'

function NavButton({
  item,
  active,
  compact,
  onSelect,
}: {
  item: NavItem
  active: boolean
  compact: boolean
  onSelect: (section: NavSection) => void
}) {
  const Icon = item.icon

  return (
    <button
      type="button"
      onClick={() => onSelect(item.id)}
      aria-current={active ? 'page' : undefined}
      className={
        compact
          ? `flex shrink-0 items-center gap-2 rounded-full border px-3 py-2 text-sm font-medium whitespace-nowrap ${
              active
                ? 'border-brand/40 bg-brand/15 text-brand'
                : 'border-line bg-panel text-muted hover:text-paper'
            }`
          : `flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm font-medium ${
              active ? 'bg-brand/15 text-brand' : 'text-muted hover:bg-panel hover:text-paper'
            }`
      }
    >
      <Icon size={compact ? 16 : 18} aria-hidden="true" />
      {item.label}
    </button>
  )
}
