import type {
  Activite,
  Agent,
  ChampActivite,
  ErreurApi,
  LigneJournal,
  Projet,
  ReponseActivites,
  RoleUtilisateur,
  Tache,
  Utilisateur,
} from './types'

/**
 * Erreur portant le code HTTP, pour que l'appelant distingue un 401
 * (non connecté) d'un 403 (mot de passe à changer, ou droit manquant) et d'un
 * 422 (validation).
 */
export class ApiError extends Error {
  // Champs déclarés explicitement : le modèle Vite active
  // `erasableSyntaxOnly`, qui interdit les propriétés de constructeur.
  readonly statut: number
  readonly detail: ErreurApi

  constructor(statut: number, message: string, detail?: ErreurApi) {
    super(message)
    this.name = 'ApiError'
    this.statut = statut
    this.detail = detail ?? { message }
  }

  get motDePasseAChanger(): boolean {
    return this.statut === 403 && this.detail.code === 'MOT_DE_PASSE_A_CHANGER'
  }
}

async function requete<T>(
  chemin: string,
  options: RequestInit = {},
): Promise<T> {
  const reponse = await fetch(`/api${chemin}`, {
    // Indispensable : l'authentification repose sur le cookie de session.
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      ...(options.body ? { 'Content-Type': 'application/json' } : {}),
      ...options.headers,
    },
    ...options,
  })

  if (reponse.status === 204) {
    return undefined as T
  }

  const texte = await reponse.text()
  const charge = texte ? (JSON.parse(texte) as unknown) : null

  if (!reponse.ok) {
    const detail = (charge ?? {}) as ErreurApi
    throw new ApiError(
      reponse.status,
      detail.message ?? messageParDefaut(reponse.status),
      detail,
    )
  }

  return charge as T
}

function messageParDefaut(statut: number): string {
  switch (statut) {
    case 401:
      return 'Session expirée. Reconnectez-vous.'
    case 403:
      return "Vous n'avez pas le droit de faire cette modification."
    case 422:
      return 'Les données saisies ne sont pas valides.'
    case 502:
    case 503:
    case 504:
      // Le proxy Vite répond cela quand l'API Symfony ne tourne pas ou
      // redémarre : le distinguer évite de chercher du côté des identifiants.
      return "Le serveur de l'application ne répond pas. Vérifiez qu'il est démarré, puis réessayez."
    default:
      return `Une erreur est survenue (code ${statut}). Réessayez.`
  }
}

export const api = {
  async connexion(email: string, password: string): Promise<Utilisateur> {
    return requete<Utilisateur>('/auth/login', {
      method: 'POST',
      body: JSON.stringify({ email, password }),
    })
  },

  async deconnexion(): Promise<void> {
    await requete<void>('/auth/logout', { method: 'POST' })
  },

  async moi(): Promise<Utilisateur> {
    return requete<Utilisateur>('/me')
  },

  async changerMotDePasse(
    motDePasseActuel: string,
    nouveauMotDePasse: string,
  ): Promise<Utilisateur> {
    return requete<Utilisateur>('/auth/change-password', {
      method: 'POST',
      body: JSON.stringify({ motDePasseActuel, nouveauMotDePasse }),
    })
  },

  /** Une seule requête ramène toute la grille : le filtrage se fait ici (§11). */
  async activites(archivees = false): Promise<ReponseActivites> {
    return requete<ReponseActivites>(
      `/activities${archivees ? '?archived=1' : ''}`,
    )
  },

  /**
   * Enregistrement automatique d'une cellule : un seul champ par requête,
   * autorisé champ par champ côté serveur (§4.2).
   */
  async modifierActivite(
    id: number,
    champ: ChampActivite,
    valeur: unknown,
  ): Promise<Activite> {
    const reponse = await requete<{ activite: Activite }>(`/activities/${id}`, {
      method: 'PATCH',
      body: JSON.stringify({ [champ]: valeur }),
    })

    return reponse.activite
  },

  /**
   * Les écritures de tâches renvoient aussi l'activité recalculée :
   * l'avancement en dépend (§5).
   */
  async ajouterTache(
    activiteId: number,
    charge: { intitule: string; echeance?: string | null; assigneId?: number | null },
  ): Promise<{ tache: Tache; activite: Activite }> {
    return requete<{ tache: Tache; activite: Activite }>(
      `/activities/${activiteId}/tasks`,
      { method: 'POST', body: JSON.stringify(charge) },
    )
  },

  async modifierTache(
    id: number,
    charge: Partial<{
      intitule: string
      fait: boolean
      echeance: string | null
      assigneId: number | null
    }>,
  ): Promise<{ tache: Tache; activite: Activite }> {
    return requete<{ tache: Tache; activite: Activite }>(`/tasks/${id}`, {
      method: 'PATCH',
      body: JSON.stringify(charge),
    })
  },

  async supprimerTache(id: number): Promise<{ activite: Activite }> {
    return requete<{ activite: Activite }>(`/tasks/${id}`, { method: 'DELETE' })
  },

  async supprimerActivite(id: number): Promise<void> {
    await requete<void>(`/activities/${id}`, { method: 'DELETE' })
  },

  async projets(): Promise<Projet[]> {
    return (await requete<{ projets: Projet[] }>('/projects')).projets
  },

  async creerProjet(nom: string): Promise<Projet> {
    return (
      await requete<{ projet: Projet }>('/projects', {
        method: 'POST',
        body: JSON.stringify({ nom }),
      })
    ).projet
  },

  async modifierProjet(id: number, nom: string): Promise<Projet> {
    return (
      await requete<{ projet: Projet }>(`/projects/${id}`, {
        method: 'PATCH',
        body: JSON.stringify({ nom }),
      })
    ).projet
  },

  async supprimerProjet(id: number): Promise<void> {
    await requete<void>(`/projects/${id}`, { method: 'DELETE' })
  },

  /** `tous` inclut les comptes désactivés : réservé à la page Agents (§9). */
  async agents(tous = false): Promise<Agent[]> {
    return (await requete<{ agents: Agent[] }>(`/users${tous ? '?tous=1' : ''}`))
      .agents
  },

  async creerActivite(charge: {
    projet?: string
    projetId?: number
    intitule: string
    echeance?: string | null
    responsables?: number[]
  }): Promise<Activite> {
    return (
      await requete<{ activite: Activite }>('/activities', {
        method: 'POST',
        body: JSON.stringify(charge),
      })
    ).activite
  },

  async archiver(ids: number[]): Promise<number> {
    return (
      await requete<{ nombre: number }>('/activities/archive', {
        method: 'POST',
        body: JSON.stringify({ ids }),
      })
    ).nombre
  },

  async restaurer(ids: number[]): Promise<number> {
    return (
      await requete<{ nombre: number }>('/activities/restore', {
        method: 'POST',
        body: JSON.stringify({ ids }),
      })
    ).nombre
  },

  async journal(activiteId: number): Promise<LigneJournal[]> {
    return (
      await requete<{ lignes: LigneJournal[] }>(`/activities/${activiteId}/logs`)
    ).lignes
  },

  async creerAgent(charge: {
    nom: string
    prenom: string
    email: string
    fonction?: string | null
    matricule?: string | null
    role?: RoleUtilisateur
  }): Promise<{ agent: Agent; motDePasseProvisoire: string }> {
    return requete<{ agent: Agent; motDePasseProvisoire: string }>('/users', {
      method: 'POST',
      body: JSON.stringify(charge),
    })
  },

  async modifierAgent(
    id: number,
    charge: Partial<{
      nom: string
      prenom: string
      email: string
      fonction: string | null
      matricule: string | null
      role: RoleUtilisateur
      actif: boolean
      aVerifier: boolean
    }>,
  ): Promise<Agent> {
    return (
      await requete<{ agent: Agent }>(`/users/${id}`, {
        method: 'PATCH',
        body: JSON.stringify(charge),
      })
    ).agent
  },

  /** Ce qu'une suppression effacerait, sans rien supprimer. */
  async tracesAgent(id: number): Promise<Record<string, number>> {
    return (
      await requete<{ traces: Record<string, number> }>(`/users/${id}/traces`)
    ).traces
  },

  /**
   * Sans `force`, l'API répond 409 si le compte a laissé des traces, et dit
   * lesquelles dans son message.
   */
  async supprimerAgent(
    id: number,
    force = false,
  ): Promise<{ supprime: string; tracesEffacees: Record<string, number> }> {
    return requete<{ supprime: string; tracesEffacees: Record<string, number> }>(
      `/users/${id}${force ? '?force=1' : ''}`,
      { method: 'DELETE' },
    )
  },

  async reinitialiserMotDePasse(
    id: number,
  ): Promise<{ agent: Agent; motDePasseProvisoire: string }> {
    return requete<{ agent: Agent; motDePasseProvisoire: string }>(
      `/users/${id}/reset-password`,
      { method: 'POST' },
    )
  },
}
