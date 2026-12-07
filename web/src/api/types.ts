/** Les 4 statuts de la V1 (décision du 01/12/2026, §15 du brief). */
export const STATUTS = [
  'Non démarré',
  'En cours',
  'Terminé',
  'À renseigner',
] as const

export type Statut = (typeof STATUTS)[number]

export const STATUTS_AFFICHABLES = [...STATUTS, 'En retard'] as const

export type StatutAffiche = (typeof STATUTS_AFFICHABLES)[number]

export type RoleUtilisateur = 'agent' | 'gestionnaire'

export interface Utilisateur {
  id: number
  nom: string
  prenom: string
  nomComplet: string
  email: string
  matricule: string | null
  fonction: string | null
  role: RoleUtilisateur
  estGestionnaire: boolean
  mustChangePassword: boolean
  aVerifier: boolean
}

/** Champs qu'un PATCH peut porter. Doit rester aligné sur App\Enum\ChampActivite. */
export const CHAMPS_MODIFIABLES = [
  'statut',
  'avancement',
  'echeance',
  'motif',
  'observations',
  'intitule',
  'projetId',
  'dateDebut',
  'dateFin',
  'superviseur',
  'responsables',
  'appuis',
] as const

export type ChampActivite = (typeof CHAMPS_MODIFIABLES)[number]

export interface AgentResume {
  id: number
  nomComplet: string
}

export interface Tache {
  id: number
  intitule: string
  fait: boolean
  echeance: string | null
  assigne: AgentResume | null
  ordre: number
}

export interface Activite {
  id: number
  projetId: number
  projet: string
  intitule: string
  dateDebut: string | null
  dateFin: string | null
  echeance: string | null
  statut: Statut
  avancement: number
  /** Vrai dès qu'il y a au moins une tâche : la saisie manuelle est fermée (§5). */
  avancementCalcule: boolean
  motif: string | null
  observations: string | null
  superviseur: string | null
  responsables: AgentResume[]
  appuis: AgentResume[]
  nbTaches: number
  nbTachesFaites: number
  /** Les tâches voyagent avec la grille : pas d'appel par activité dépliée. */
  taches: Tache[]
  peutGererTaches: boolean
  /** Agents à qui une tâche peut être confiée : responsables et appui (§5). */
  agentsAssignables: AgentResume[]
  enRetard: boolean
  archivee: boolean
  sourceImport: string | null
  responsableBrut: string | null
  misAJourLe: string | null
  misAJourPar: string | null
  /** L'utilisateur connecté est responsable ou en appui. */
  mienne: boolean
  /** Carte calculée par le serveur : le front n'a aucune règle à reproduire. */
  droits: Record<ChampActivite, boolean>
}

/** Le retard est un état calculé et ne peut pas être saisi comme statut. */
export function statutAffiche(
  activite: Pick<Activite, 'statut' | 'enRetard'>,
): StatutAffiche {
  return activite.enRetard && activite.statut !== 'Terminé'
    ? 'En retard'
    : activite.statut
}

export interface Projet {
  id: number
  nom: string
}

export interface Agent {
  id: number
  nom: string
  prenom: string
  nomComplet: string
  email: string
  matricule: string | null
  fonction: string | null
  role: RoleUtilisateur
  actif: boolean
  aVerifier: boolean
  mustChangePassword: boolean
}

/** Une ligne de l'historique d'une activité (§8). */
export interface LigneJournal {
  id: number
  champ: string
  ancienneValeur: string | null
  nouvelleValeur: string | null
  par: string | null
  le: string
}

export interface ReponseActivites {
  activites: Activite[]
  compteurs: { actives: number; archivees: number }
}

/** Erreur renvoyée par l'API, y compris les 422 de validation. */
export interface ErreurApi {
  message: string
  champ?: string
  code?: string
  violations?: Array<{ propertyPath: string; title: string }>
}

/**
 * Ligne de synthèse d'un projet.
 *
 * Le regroupement de lignes d'AG Grid est une fonction Enterprise : on l'émule
 * en insérant ces lignes dans les données et en les affichant en pleine
 * largeur.
 */
export interface LigneGroupe {
  typeLigne: 'groupe'
  id: string
  /** Nom du projet, ou de l'agent selon la vue choisie. */
  cle: string
  nbActivites: number
  nbEnRetard: number
  nbTerminees: number
  avancementMoyen: number
  replie: boolean
}

/** Les trois vues du sélecteur de la barre d'outils. */
export type VueGrille = 'projet' | 'agent' | 'flat'

export interface LigneActivite extends Activite {
  typeLigne: 'activite'
  /**
   * Groupe sous lequel cette occurrence est affichée. Renseigné seulement en
   * vue par agent, où une activité apparaît sous chaque personne : il rend
   * l'identifiant de ligne unique pour AG Grid.
   */
  cleGroupe?: string
}

/** Identifiant unique d'une ligne, groupe d'appartenance compris. */
export function identifiantLigne(ligne: LigneGrille): string {
  return ligne.typeLigne === 'groupe' || ligne.cleGroupe === undefined
    ? String(ligne.id)
    : `${ligne.id}@${ligne.cleGroupe}`
}

export type LigneGrille = LigneGroupe | LigneActivite

export function estGroupe(ligne: LigneGrille): ligne is LigneGroupe {
  return ligne.typeLigne === 'groupe'
}

