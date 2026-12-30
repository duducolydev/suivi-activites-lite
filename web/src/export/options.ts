import type { Activite, StatutAffiche } from '../api/types'
import { statutAffiche } from '../api/types'
import type { Filtres } from '../filtres/useFiltres'

export interface OptionsExport {
  du: string
  au: string
  sansEcheance: boolean
  statuts: StatutAffiche[]
  agents: number[]
  projets: number[]
  enRetard: boolean
  mesActivites: boolean
  inclureArchivees: boolean
  inclureTaches: boolean
}

/** La boîte de dialogue s'ouvre pré-remplie avec les filtres en cours (§6). */
export function optionsDepuisFiltres(filtres: Filtres): OptionsExport {
  return {
    du: filtres.du,
    au: filtres.au,
    sansEcheance: filtres.sansEcheance,
    statuts: [...filtres.statuts],
    agents: [...filtres.agents],
    projets: [...filtres.projets],
    enRetard: filtres.enRetard,
    mesActivites: filtres.mesActivites,
    inclureArchivees: filtres.archives,
    inclureTaches: false,
  }
}

const MOIS_FR = [
  'janvier',
  'février',
  'mars',
  'avril',
  'mai',
  'juin',
  'juillet',
  'août',
  'septembre',
  'octobre',
  'novembre',
  'décembre',
]

export function formaterDateFr(iso: string): string {
  const [annee, mois, jour] = iso.split('-')

  return `${jour}/${mois}/${annee}`
}

export function dateLongue(date: Date): string {
  return `${date.getDate()} ${MOIS_FR[date.getMonth()]} ${date.getFullYear()}`
}

/**
 * `Suivi_activites_DI_<du>_<au>_<date d'export>.xlsx` (§6).
 * Sans période, « tout » remplace les bornes.
 */
export function nomFichier(options: OptionsExport, maintenant = new Date()): string {
  const compacte = (iso: string): string => iso.replaceAll('-', '')
  const periode =
    options.du || options.au
      ? `${compacte(options.du) || 'debut'}_${compacte(options.au) || 'fin'}`
      : 'tout'

  const jour = [
    maintenant.getFullYear(),
    String(maintenant.getMonth() + 1).padStart(2, '0'),
    String(maintenant.getDate()).padStart(2, '0'),
  ].join('')

  return `Suivi_activites_DI_${periode}_${jour}.xlsx`
}

/**
 * Rappel des filtres porté en deuxième ligne du classeur, pour qu'on sache
 * toujours ce que le fichier contient et ce qu'il laisse de côté.
 */
export function resumeFiltres(
  options: OptionsExport,
  nomsProjets: Map<number, string>,
  nomsAgents: Map<number, string>,
): string {
  const morceaux: string[] = []

  if (options.du || options.au) {
    const du = options.du ? formaterDateFr(options.du) : '…'
    const au = options.au ? formaterDateFr(options.au) : '…'
    morceaux.push(
      `Période (échéance) : du ${du} au ${au}${
        options.sansEcheance ? ', sans échéance incluses' : ', sans échéance exclues'
      }`,
    )
  } else {
    morceaux.push('Période : toutes')
  }

  morceaux.push(
    options.statuts.length
      ? `Statuts : ${options.statuts.join(', ')}`
      : 'Statuts : tous',
  )

  if (options.agents.length) {
    morceaux.push(
      `Agents : ${options.agents
        .map((id) => nomsAgents.get(id) ?? `#${id}`)
        .join(', ')}`,
    )
  }

  if (options.projets.length) {
    morceaux.push(
      `Projets : ${options.projets
        .map((id) => nomsProjets.get(id) ?? `#${id}`)
        .join(', ')}`,
    )
  }

  if (options.enRetard) morceaux.push('En retard uniquement')
  if (options.mesActivites) morceaux.push('Mes activités uniquement')
  morceaux.push(options.inclureArchivees ? 'Archives' : 'Activités actives')
  if (options.inclureTaches) morceaux.push('Tâches incluses')

  return morceaux.join(' · ')
}

/**
 * Sélection exportée. Reprend les mêmes règles que la grille : ce qui sort du
 * fichier est exactement ce qu'on a demandé (§6).
 */
export function selectionner(
  activites: Activite[],
  options: OptionsExport,
): Activite[] {
  return activites.filter((activite) => {
    if (options.mesActivites && !activite.mienne) return false
    if (options.enRetard && statutAffiche(activite) !== 'En retard') return false
    if (
      options.statuts.length &&
      !options.statuts.includes(statutAffiche(activite))
    )
      return false
    if (options.projets.length && !options.projets.includes(activite.projetId))
      return false

    if (options.agents.length) {
      const concernes = [...activite.responsables, ...activite.appuis].map(
        (a) => a.id,
      )

      if (!options.agents.some((id) => concernes.includes(id))) return false
    }

    if (options.du || options.au) {
      const reference = activite.echeance ?? activite.dateFin

      if (reference === null) return options.sansEcheance
      if (options.du && reference < options.du) return false
      if (options.au && reference > options.au) return false
    }

    return true
  })
}
