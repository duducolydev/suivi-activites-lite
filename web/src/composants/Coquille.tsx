import type { ReactNode } from 'react'
import { useAuth } from '../auth/AuthContext'
import { initiales, couleurAgent } from '../grille/cellules'

export type Ecran = 'grille' | 'retards' | 'archives' | 'agents'

interface Props {
  ecran: Ecran
  onNaviguer: (ecran: Ecran) => void
  compteurs: { actives: number; enRetard: number; archivees: number; agents: number }
  fil: string
  recherche?: { valeur: string; onChange: (valeur: string) => void }
  children: ReactNode
}

interface Entree {
  ecran: Ecran
  libelle: string
  icone: ReactNode
  compteur?: number
  alerte?: boolean
  gestionnaireSeulement?: boolean
}

/**
 * Charpente de l'application : barre latérale sombre, barre supérieure avec
 * recherche, puis le contenu de l'écran.
 *
 * La navigation vit ici plutôt que dans la barre de filtres, où un bouton
 * « Agents » voisinait avec un filtre « Agent » — deux entrées homonymes.
 */
export function Coquille({
  ecran,
  onNaviguer,
  compteurs,
  fil,
  recherche,
  children,
}: Props) {
  const { utilisateur, deconnexion } = useAuth()
  const estGestionnaire = utilisateur?.estGestionnaire ?? false

  const entrees: Entree[] = [
    {
      ecran: 'grille',
      libelle: 'Activités',
      compteur: compteurs.actives,
      icone: (
        <>
          <path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01" />
        </>
      ),
    },
    {
      ecran: 'retards',
      libelle: 'En retard',
      compteur: compteurs.enRetard,
      alerte: true,
      icone: (
        <>
          <circle cx="12" cy="12" r="9" />
          <path d="M12 7v5l3 2" />
        </>
      ),
    },
    {
      ecran: 'archives',
      libelle: 'Archives',
      compteur: compteurs.archivees,
      icone: (
        <>
          <path d="M4 4h16v4H4zM4 10h16v10H4z" />
          <path d="M10 14h4" />
        </>
      ),
    },
    {
      ecran: 'agents',
      libelle: 'Agents & comptes',
      compteur: compteurs.agents,
      gestionnaireSeulement: true,
      icone: (
        <>
          <circle cx="9" cy="8" r="3.5" />
          <path d="M2.5 20a6.5 6.5 0 0113 0" />
          <path d="M16 4.5a3.5 3.5 0 010 7M21.5 20a6.5 6.5 0 00-4-6" />
        </>
      ),
    },
  ]

  const visibles = entrees.filter(
    (entree) => !entree.gestionnaireSeulement || estGestionnaire,
  )

  return (
    <div className="grid h-screen grid-cols-[248px_1fr]">
      <aside className="flex flex-col bg-[var(--color-sombre)] px-3.5 py-5 text-[#d4e2f5]">
        <div className="flex items-center gap-2.5 px-2 pt-1 pb-5">
          <div className="grid size-9 place-items-center rounded-[10px] bg-gradient-to-br from-[#3478c8] to-[#2457a6] font-bold text-white shadow-[inset_0_0_0_1px_rgba(255,255,255,.12)]">
            DI
          </div>
          <div>
            <b className="block text-[15px] tracking-wide text-white">
              Suivi DI
            </b>
            <small className="text-[11.5px] text-[#a6bddf]">DSID · ANSD</small>
          </div>
        </div>

        <nav className="flex flex-col">
          <div className="px-2.5 pt-3 pb-1.5 text-[10.5px] font-medium tracking-[1.2px] text-[#819abb] uppercase">
            Pilotage
          </div>

          {visibles
            .filter((e) => e.ecran !== 'agents')
            .map((entree) => (
              <EntreeNav
                key={entree.ecran}
                entree={entree}
                actif={ecran === entree.ecran}
                onClick={() => onNaviguer(entree.ecran)}
              />
            ))}

          {estGestionnaire && (
            <>
              <div className="px-2.5 pt-3.5 pb-1.5 text-[10.5px] font-medium tracking-[1.2px] text-[#819abb] uppercase">
                Administration
              </div>
              {visibles
                .filter((e) => e.ecran === 'agents')
                .map((entree) => (
                  <EntreeNav
                    key={entree.ecran}
                    entree={entree}
                    actif={ecran === entree.ecran}
                    onClick={() => onNaviguer(entree.ecran)}
                  />
                ))}
            </>
          )}
        </nav>

        <div className="mt-auto flex items-center gap-2.5 border-t border-white/10 px-2 pt-3">
          <span
            className="avatar size-8.5"
            style={{
              background: couleurAgent(utilisateur?.nomComplet ?? 'Agent'),
            }}
          >
            {initiales(utilisateur?.nomComplet ?? 'Agent')}
          </span>
          <div className="min-w-0 flex-1">
            <b className="block truncate text-[13px] text-white">
              {utilisateur?.nomComplet}
            </b>
            <small className="text-[11.5px] text-[#a6bddf]">
              {estGestionnaire ? 'Gestionnaire' : 'Agent'}
            </small>
          </div>
          <button
            type="button"
            onClick={() => void deconnexion()}
            title="Se déconnecter"
            aria-label="Se déconnecter"
            className="grid size-8 place-items-center rounded-lg text-[#a6bddf] hover:bg-white/10 hover:text-white"
          >
            <svg
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth={2}
              className="size-4"
            >
              <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4" />
              <path d="M16 17l5-5-5-5M21 12H9" />
            </svg>
          </button>
        </div>
      </aside>

      <main className="flex min-w-0 flex-col overflow-y-auto">
        <div className="flex items-center gap-4 px-7 pt-3">
          <div className="text-xs text-[var(--color-encre-3)]">
            Division Informatique /{' '}
            <b className="font-medium text-[var(--color-encre-2)]">{fil}</b>
          </div>

          {recherche && (
            <label className="ml-auto flex w-[340px] items-center gap-2 rounded-[10px] border border-[var(--color-ligne)] bg-[var(--color-surface)] px-3 py-1.5 text-[var(--color-encre-3)]">
              <svg
                width="16"
                height="16"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth={2}
              >
                <circle cx="11" cy="11" r="7" />
                <path d="M20 20l-3.5-3.5" />
              </svg>
              <input
                id="recherche-globale"
                value={recherche.valeur}
                onChange={(e) => recherche.onChange(e.target.value)}
                placeholder="Rechercher une activité, un agent, une note…"
                className="min-w-0 flex-1 border-0 bg-transparent text-[var(--color-encre)] outline-none"
              />
              <kbd className="rounded border border-b-2 border-[var(--color-ligne)] bg-[#fafbf9] px-1.5 text-[11px] text-[var(--color-encre-3)]">
                Ctrl K
              </kbd>
            </label>
          )}
        </div>

        {children}
      </main>
    </div>
  )
}

function EntreeNav({
  entree,
  actif,
  onClick,
}: {
  entree: Entree
  actif: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-current={actif ? 'page' : undefined}
      className={`flex items-center gap-2.5 rounded-[9px] px-2.5 py-2 text-left font-medium transition ${
        actif ? 'bg-white/10 text-white' : 'text-[#d4e2f5] hover:bg-white/5'
      }`}
    >
      {actif && (
        <span
          className="-ml-2.5 -mr-1 h-4.5 w-[3px] rounded-sm bg-[var(--color-accent)]"
          aria-hidden
        />
      )}
      <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth={2}
        className="size-4 opacity-85"
      >
        {entree.icone}
      </svg>
      <span className="truncate">{entree.libelle}</span>
      {entree.compteur !== undefined && (
        <span
          className={`ml-auto rounded-full px-1.5 py-px text-[11.5px] tabular-nums ${
            entree.alerte && entree.compteur > 0
              ? 'bg-[var(--color-retard)] text-white'
              : 'bg-white/10'
          }`}
        >
          {entree.compteur}
        </span>
      )}
    </button>
  )
}
