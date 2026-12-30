import type { CustomCellRendererProps } from 'ag-grid-react'
import type { AgentResume, LigneGrille, StatutAffiche } from '../api/types'
import { estGroupe, statutAffiche } from '../api/types'

/** Classe de pastille par statut, reprise de la charte. */
const CLASSE_STATUT: Record<StatutAffiche, string> = {
  'Non démarré': 'p-attente',
  'En cours': 'p-cours',
  Terminé: 'p-fait',
  'À renseigner': 'p-attente',
  'En retard': 'p-retard',
}

/**
 * Couleur stable d'un agent, dérivée de son nom.
 *
 * Le template attribuait les couleurs à la main sur neuf agents ; il y en a
 * 34 en base et la liste bougera. Une teinte tirée du nom reste la même d'une
 * session à l'autre sans qu'on ait à l'entretenir.
 */
const TEINTES = [
  '#2457a6',
  '#2f6fdb',
  '#a14fd1',
  '#c26a12',
  '#c8382e',
  '#127b8a',
  '#d1497a',
  '#5a6b20',
  '#40508f',
  '#8a6d1f',
]

export function couleurAgent(nom: string): string {
  let somme = 0

  for (let i = 0; i < nom.length; i += 1) {
    somme = (somme * 31 + nom.charCodeAt(i)) % 100_000
  }

  return TEINTES[somme % TEINTES.length]
}

export function initiales(nom: string): string {
  return nom
    .split(' ')
    .filter(Boolean)
    .map((mot) => mot[0])
    .slice(0, 2)
    .join('')
    .toUpperCase()
}

function Avatar({ nom }: { nom: string }) {
  return (
    <span
      className="avatar"
      style={{ background: couleurAgent(nom) }}
      title={nom}
    >
      {initiales(nom)}
    </span>
  )
}

/** Intitulé sur deux lignes : l'activité, puis son observation en sourdine. */
export function CelluleActivite({ data }: CustomCellRendererProps) {
  const ligne = data as LigneGrille | undefined

  if (ligne?.typeLigne !== 'activite') return null

  return (
    <span className="flex min-w-0 flex-col justify-center py-0.5 leading-tight">
      <b
        className="truncate font-semibold text-[var(--color-encre)]"
        title={ligne.intitule}
      >
        {ligne.intitule}
      </b>
      <small className="truncate text-xs text-[var(--color-encre-3)]">
        {ligne.observations || 'Aucune observation'}
      </small>
    </span>
  )
}

export function PastilleStatut({ value, data }: CustomCellRendererProps) {
  const ligne = data as LigneGrille | undefined
  const statut =
    ligne?.typeLigne === 'activite'
      ? statutAffiche(ligne)
      : (value as StatutAffiche | undefined)

  if (!statut) return null

  return <span className={`pastille ${CLASSE_STATUT[statut]}`}>{statut}</span>
}

/**
 * Barre d'avancement. Rouge quand l'activité est en retard, verte à 100 %,
 * vert marque sinon.
 */
export function BarreAvancement({ data, value }: CustomCellRendererProps) {
  const ligne = data as LigneGrille | undefined
  const pourcentage = Math.max(0, Math.min(100, Number(value ?? 0)))
  const calcule = ligne?.typeLigne === 'activite' && ligne.avancementCalcule
  const enRetard =
    ligne?.typeLigne === 'activite' && statutAffiche(ligne) === 'En retard'

  const couleur = enRetard
    ? 'var(--color-retard)'
    : pourcentage >= 100
      ? 'var(--color-fait)'
      : 'var(--color-marque-2)'

  return (
    <span
      className="flex w-full items-center gap-2"
      title={
        calcule ? 'Calculé à partir des tâches' : `Avancement : ${pourcentage} %`
      }
    >
      <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-[var(--color-ligne-2)]">
        <span
          className="block h-full rounded-full"
          style={{ width: `${pourcentage}%`, background: couleur }}
        />
      </span>
      <span className="w-9 text-right text-xs tabular-nums text-[var(--color-encre-2)]">
        {pourcentage}%
      </span>
      {calcule && (
        <span className="text-[10px] text-[var(--color-encre-3)]" aria-hidden>
          ƒ
        </span>
      )}
    </span>
  )
}

/**
 * Liste d'agents : pastilles d'initiales, puis les noms.
 *
 * Quand la cellule est vide et modifiable, elle affiche une invite : sans
 * cela, rien n'indique qu'un double-clic ouvre le sélecteur.
 */
export function CelluleAgents({
  value,
  data,
  colDef,
  api,
  node,
}: CustomCellRendererProps) {
  const agents = (value ?? []) as AgentResume[]
  const ligne = data as LigneGrille | undefined

  const champ = colDef?.field === 'appuis' ? 'appuis' : 'responsables'
  const modifiable =
    ligne?.typeLigne === 'activite' && ligne.droits[champ] === true
  const compact = champ === 'appuis'

  if (agents.length === 0) {
    return modifiable ? (
      <button
        type="button"
        // Un bouton qui ne fait rien n'a pas sa place : il ouvre l'éditeur,
        // comme le ferait un double-clic.
        onClick={() =>
          api.startEditingCell({
            rowIndex: node.rowIndex ?? 0,
            colKey: colDef?.field ?? champ,
          })
        }
        className="invite"
        title="Désigner des agents"
      >
        + désigner
      </button>
    ) : (
      <span className="text-[var(--color-encre-3)]">—</span>
    )
  }

  const noms = agents.map((a) => a.nomComplet)

  return (
    <span
      className="flex min-w-0 items-center gap-2"
      title={
        modifiable
          ? `${noms.join('\n')}\n\nDouble-cliquez pour modifier`
          : noms.join('\n')
      }
    >
      <span className="avatars">
        {agents.map((agent) => (
          <Avatar key={agent.id} nom={agent.nomComplet} />
        ))}
      </span>
      {!compact && <span className="truncate">{noms.join(', ')}</span>}
    </span>
  )
}

/** Texte plat pour le tri, les filtres et l'export. */
export function formaterAgents(value: unknown): string {
  return ((value ?? []) as AgentResume[]).map((a) => a.nomComplet).join(', ')
}

function formaterDateCourte(iso: string): string {
  const [annee, mois, jour] = iso.split('-')

  return `${jour}/${mois}/${annee}`
}

function joursRestants(iso: string, aujourdhui: Date): number {
  const [annee, mois, jour] = iso.split('-').map(Number)
  const cible = new Date(annee, mois - 1, jour)
  const depart = new Date(
    aujourdhui.getFullYear(),
    aujourdhui.getMonth(),
    aujourdhui.getDate(),
  )

  return Math.round((cible.getTime() - depart.getTime()) / 86_400_000)
}

/**
 * Échéance avec son délai en clair : « 12 j de retard », « dans 5 j ».
 * C'est ce qui rend la colonne lisible d'un coup d'œil.
 */
export function CelluleEcheance({ value, data }: CustomCellRendererProps) {
  const ligne = data as LigneGrille | undefined

  if (ligne?.typeLigne !== 'activite') return null

  if (typeof value !== 'string' || value === '') {
    return <span className="text-[var(--color-encre-3)]">—</span>
  }

  const jours = joursRestants(value, new Date())
  const clos = ligne.statut === 'Terminé'

  const legende = clos ? (
    <small className="text-[11.5px] text-[var(--color-encre-3)]">clôturée</small>
  ) : jours < 0 ? (
    <small className="text-[11.5px] font-semibold text-[var(--color-retard)]">
      {-jours} j de retard
    </small>
  ) : jours <= 14 ? (
    <small className="text-[11.5px] font-semibold text-[var(--color-attente)]">
      dans {jours} j
    </small>
  ) : (
    <small className="text-[11.5px] text-[var(--color-encre-3)]">
      dans {jours} j
    </small>
  )

  return (
    <span className="flex flex-col justify-center leading-tight">
      <span className="tabular-nums">{formaterDateCourte(value)}</span>
      {legende}
    </span>
  )
}

export function CelluleDate({ value }: CustomCellRendererProps) {
  if (typeof value !== 'string' || value === '') {
    return <span className="text-[var(--color-encre-3)]">—</span>
  }

  return <span className="tabular-nums">{formaterDateCourte(value)}</span>
}

/**
 * Compteur de tâches cliquable, avec un petit histogramme : un trait par
 * tâche, plein quand elle est faite.
 */
export function CelluleTaches({ data, api }: CustomCellRendererProps) {
  const ligne = data as LigneGrille | undefined

  if (ligne?.typeLigne !== 'activite') return null

  const contexte = api.getGridOption('context') as
    | { ouvrirDetail?: (id: number) => void }
    | undefined

  const vide = ligne.nbTaches === 0

  if (vide && !ligne.peutGererTaches) {
    return <span className="text-[var(--color-encre-3)]">—</span>
  }

  return (
    <button
      type="button"
      onClick={() => contexte?.ouvrirDetail?.(ligne.id)}
      title={vide ? 'Ajouter des tâches' : 'Voir et gérer les tâches'}
      className="flex items-center gap-1.5 rounded-lg px-1.5 py-1 text-xs tabular-nums text-[var(--color-encre-2)] hover:bg-[var(--color-ligne-2)]"
    >
      {vide ? (
        <span className="invite">+ ajouter</span>
      ) : (
        <>
          <span className="flex gap-0.5">
            {ligne.taches.map((tache) => (
              <i
                key={tache.id}
                className="h-3 w-[5px] rounded-sm"
                style={{
                  background: tache.fait
                    ? 'var(--color-marque-2)'
                    : 'var(--color-ligne)',
                }}
              />
            ))}
          </span>
          {ligne.nbTachesFaites}/{ligne.nbTaches}
        </>
      )}
    </button>
  )
}

export function CelluleMiseAJour({ data }: CustomCellRendererProps) {
  const ligne = data as LigneGrille | undefined

  if (ligne?.typeLigne !== 'activite' || !ligne.misAJourLe) {
    return <span className="text-[var(--color-encre-3)]">—</span>
  }

  const date = new Date(ligne.misAJourLe)

  return (
    <span
      className="flex flex-col justify-center leading-tight"
      title={`${new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long', timeStyle: 'short' }).format(date)}${
        ligne.misAJourPar ? ` — ${ligne.misAJourPar}` : ''
      }`}
    >
      <span className="tabular-nums">
        {new Intl.DateTimeFormat('fr-FR').format(date)}
      </span>
      {ligne.misAJourPar && (
        <small className="truncate text-[11.5px] text-[var(--color-encre-3)]">
          {ligne.misAJourPar}
        </small>
      )}
    </span>
  )
}

/**
 * Actions de ligne, épinglées à droite et révélées au survol.
 *
 * Le menu contextuel au clic droit d'AG Grid est une fonction Enterprise :
 * l'entrée « Historique » du §8 passe donc par ce bouton.
 */
export function CelluleActions({ data, api }: CustomCellRendererProps) {
  const ligne = data as LigneGrille | undefined

  if (ligne?.typeLigne !== 'activite') return null

  const contexte = api.getGridOption('context') as
    | {
        ouvrirDetail?: (id: number) => void
        archiver?: (id: number) => void
        restaurer?: (id: number) => void
        supprimer?: (id: number, intitule: string) => void
        estGestionnaire?: boolean
      }
    | undefined

  return (
    <span className="actions-ligne">
      <BoutonAction
        titre="Ouvrir le détail et l'historique"
        onClick={() => contexte?.ouvrirDetail?.(ligne.id)}
      >
        <circle cx="12" cy="12" r="9" />
        <path d="M12 7v5l3 2" />
      </BoutonAction>

      {contexte?.estGestionnaire &&
        (ligne.archivee ? (
          <BoutonAction
            titre="Restaurer cette activité"
            onClick={() => contexte.restaurer?.(ligne.id)}
          >
            <path d="M3 12a9 9 0 109-9 9 9 0 00-6.4 2.7L3 8" />
            <path d="M3 3v5h5" />
          </BoutonAction>
        ) : (
          <BoutonAction
            titre="Archiver cette activité"
            onClick={() => contexte.archiver?.(ligne.id)}
          >
            <path d="M4 4h16v4H4zM4 10h16v10H4z" />
            <path d="M10 14h4" />
          </BoutonAction>
        ))}
      {contexte?.estGestionnaire && (
        <BoutonAction
          titre="Supprimer cette activité"
          onClick={() => contexte.supprimer?.(ligne.id, ligne.intitule)}
        >
          <path d="M4 7h16M10 11v6M14 11v6M5 7l1 14h12l1-14M9 7V4h6v3" />
        </BoutonAction>
      )}
    </span>
  )
}

function BoutonAction({
  titre,
  onClick,
  children,
}: {
  titre: string
  onClick: () => void
  children: React.ReactNode
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      title={titre}
      aria-label={titre}
      className="grid size-7 place-items-center rounded-md border border-[var(--color-ligne)] bg-white text-[var(--color-encre-2)] hover:border-[var(--color-marque)] hover:text-[var(--color-marque)]"
    >
      <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth={2}
        className="size-3.5"
      >
        {children}
      </svg>
    </button>
  )
}

/**
 * Ligne de synthèse d'un projet ou d'un agent, rendue en pleine largeur
 * (le regroupement natif d'AG Grid étant une fonction Enterprise).
 */
export function LigneSynthese({ data, api }: CustomCellRendererProps) {
  const ligne = data as LigneGrille | undefined

  if (!ligne || !estGroupe(ligne)) return null

  const contexte = api.getGridOption('context') as
    | { basculerGroupe?: (cle: string) => void; vue?: string }
    | undefined

  const parAgent = contexte?.vue === 'agent'
  const couleur = parAgent
    ? couleurAgent(ligne.cle)
    : couleurProjet(ligne.cle)

  return (
    <div
      className={`flex h-full cursor-pointer items-center gap-3.5 border-t border-[var(--color-ligne)] bg-[#fafbf8] px-4 select-none hover:bg-[#f4f7f3] ${
        ligne.replie ? 'replie' : ''
      }`}
      onClick={() => contexte?.basculerGroupe?.(ligne.cle)}
      role="button"
      tabIndex={0}
      onKeyDown={(e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault()
          contexte?.basculerGroupe?.(ligne.cle)
        }
      }}
      aria-expanded={!ligne.replie}
    >
      <span
        className="grid size-5 place-items-center text-[var(--color-encre-2)] transition-transform"
        style={{ transform: ligne.replie ? 'rotate(-90deg)' : undefined }}
        aria-hidden
      >
        <svg
          width="14"
          height="14"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          strokeWidth={2.5}
        >
          <path d="M6 9l6 6 6-6" />
        </svg>
      </span>

      <span
        className="grid size-7 place-items-center text-[11px] font-bold text-white"
        style={{
          background: couleur,
          borderRadius: parAgent ? '50%' : '8px',
        }}
      >
        {initiales(ligne.cle)}
      </span>

      <b className="truncate text-sm">{ligne.cle}</b>
      <span className="shrink-0 text-xs text-[var(--color-encre-3)]">
        {ligne.nbActivites} activité{ligne.nbActivites > 1 ? 's' : ''}
      </span>

      <span className="h-1.5 w-32 shrink-0 overflow-hidden rounded-full bg-[#e7eae5]">
        <span
          className="block h-full rounded-full bg-[var(--color-marque-2)]"
          style={{ width: `${ligne.avancementMoyen}%` }}
        />
      </span>
      <span className="shrink-0 text-xs tabular-nums text-[var(--color-encre-2)]">
        {ligne.avancementMoyen} %
      </span>

      {ligne.nbEnRetard > 0 && (
        <span className="shrink-0 rounded-full bg-[var(--color-retard-bg)] px-2.5 py-0.5 text-[11.5px] font-semibold text-[var(--color-retard)]">
          {ligne.nbEnRetard} en retard
        </span>
      )}
      {ligne.nbTerminees === ligne.nbActivites && ligne.nbActivites > 0 && (
        <span className="shrink-0 rounded-full bg-[var(--color-fait-bg)] px-2.5 py-0.5 text-[11.5px] font-semibold text-[var(--color-fait)]">
          Tout terminé
        </span>
      )}
    </div>
  )
}

/** Couleur stable d'un projet, même principe que pour les agents. */
export function couleurProjet(nom: string): string {
  return couleurAgent(nom)
}
