import type {
  Activite,
  LigneActivite,
  LigneGrille,
  LigneGroupe,
  StatutAffiche,
  VueGrille,
} from '../api/types'
import { statutAffiche } from '../api/types'
import type { Filtres } from './useFiltres'

/** Date qui sert au retard et au filtre de période : échéance, sinon date de fin. */
export function dateReference(activite: Activite): string | null {
  return activite.echeance ?? activite.dateFin
}

function sansAccents(valeur: string): string {
  return valeur
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()
}

/** Recherche sur tout le texte de la ligne (§4.3). */
function correspondALaRecherche(activite: Activite, terme: string): boolean {
  if (!terme) return true

  const aiguille = sansAccents(terme)
  const botte = sansAccents(
    [
      activite.projet,
      activite.intitule,
      statutAffiche(activite),
      activite.motif ?? '',
      activite.observations ?? '',
      activite.superviseur ?? '',
      activite.responsables.map((a) => a.nomComplet).join(' '),
      activite.appuis.map((a) => a.nomComplet).join(' '),
    ].join(' '),
  )

  return botte.includes(aiguille)
}

function correspondALaPeriode(activite: Activite, filtres: Filtres): boolean {
  if (!filtres.du && !filtres.au) return true

  const reference = dateReference(activite)

  if (reference === null) {
    return filtres.sansEcheance
  }

  if (filtres.du && reference < filtres.du) return false
  if (filtres.au && reference > filtres.au) return false

  return true
}

export function filtrer(activites: Activite[], filtres: Filtres): Activite[] {
  return activites.filter((activite) => {
    if (filtres.mesActivites && !activite.mienne) return false
    if (filtres.enRetard && statutAffiche(activite) !== 'En retard') return false
    if (
      filtres.statuts.length &&
      !filtres.statuts.includes(statutAffiche(activite))
    )
      return false
    if (filtres.projets.length && !filtres.projets.includes(activite.projetId))
      return false

    if (filtres.agents.length) {
      // Un agent est retenu s'il est responsable OU en appui (§6).
      const concernes = [...activite.responsables, ...activite.appuis].map(
        (a) => a.id,
      )

      if (!filtres.agents.some((id) => concernes.includes(id))) return false
    }

    if (!correspondALaPeriode(activite, filtres)) return false
    if (!correspondALaRecherche(activite, filtres.recherche)) return false

    return true
  })
}

/**
 * Construit les lignes de la grille, projet par projet.
 *
 * Le regroupement natif d'AG Grid est une fonction Enterprise : on insère donc
 * une ligne de synthèse avant chaque bloc, affichée en pleine largeur. Quand
 * un tri de colonne est actif, les groupes sont retirés — sinon AG Grid
 * disperserait les lignes de synthèse au milieu des activités.
 */
export function construireLignes(
  activites: Activite[],
  groupesReplies: ReadonlySet<string>,
  vue: VueGrille,
): LigneGrille[] {
  const enLigne = (activite: Activite): LigneActivite => ({
    ...activite,
    typeLigne: 'activite',
  })

  if (vue === 'flat') {
    return activites.map(enLigne)
  }

  // Par projet, une activité appartient à un seul groupe ; par agent, elle
  // apparaît sous chacune des personnes qui s'en occupent. Une activité sans
  // personne n'apparaîtrait nulle part : on la range sous « Sans responsable »
  // plutôt que de la faire disparaître de la vue.
  const clefs = (activite: Activite): string[] => {
    if (vue === 'projet') return [activite.projet]

    const personnes = [
      ...new Set(
        [...activite.responsables, ...activite.appuis].map((a) => a.nomComplet),
      ),
    ]

    return personnes.length > 0 ? personnes : ['Sans responsable']
  }

  const groupes = new Map<string, Activite[]>()

  for (const activite of activites) {
    for (const cle of clefs(activite)) {
      const bloc = groupes.get(cle)

      if (bloc) {
        bloc.push(activite)
      } else {
        groupes.set(cle, [activite])
      }
    }
  }

  const triees = [...groupes.keys()].sort((a, b) => a.localeCompare(b, 'fr'))
  const lignes: LigneGrille[] = []

  for (const cle of triees) {
    const bloc = groupes.get(cle) ?? []
    const replie = groupesReplies.has(cle)

    lignes.push(synthetiser(cle, bloc, replie))

    if (!replie) {
      for (const activite of bloc) {
        // En vue par agent, la même activité figure sous chaque personne qui
        // s'en occupe : `cleGroupe` distingue ces occurrences pour getRowId,
        // qui exige un identifiant unique par ligne.
        lignes.push(
          vue === 'agent'
            ? { ...enLigne(activite), cleGroupe: cle }
            : enLigne(activite),
        )
      }
    }
  }

  return lignes
}

function synthetiser(
  cle: string,
  bloc: Activite[],
  replie: boolean,
): LigneGroupe {
  const total = bloc.reduce((somme, a) => somme + a.avancement, 0)

  return {
    typeLigne: 'groupe',
    id: `groupe:${cle}`,
    cle,
    nbActivites: bloc.length,
    nbEnRetard: bloc.filter((a) => statutAffiche(a) === 'En retard').length,
    nbTerminees: bloc.filter((a) => statutAffiche(a) === 'Terminé').length,
    avancementMoyen: bloc.length ? Math.round(total / bloc.length) : 0,
    replie,
  }
}

/** Compteurs cliquables de la barre de filtres (§4.3). */
export function compter(activites: Activite[]) {
  const parStatut = (statut: StatutAffiche): number =>
    activites.filter((a) => statutAffiche(a) === statut).length

  return {
    total: activites.length,
    enCours: activites.filter((a) => statutAffiche(a) === 'En cours').length,
    enRetard: activites.filter((a) => statutAffiche(a) === 'En retard').length,
    terminees: parStatut('Terminé'),
    aRenseigner: parStatut('À renseigner'),
    nonDemarrees: parStatut('Non démarré'),
  }
}
