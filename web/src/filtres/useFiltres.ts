import { useCallback, useEffect, useMemo, useState } from 'react'
import type { StatutAffiche } from '../api/types'

export interface Filtres {
  recherche: string
  du: string
  au: string
  /** Les activités sans échéance ni date de fin sont incluses par défaut :
   *  193 des 214 arrivent sans échéance, les exclure viderait la grille. */
  sansEcheance: boolean
  statuts: StatutAffiche[]
  agents: number[]
  projets: number[]
  enRetard: boolean
  mesActivites: boolean
  archives: boolean
}

export const FILTRES_VIDES: Filtres = {
  recherche: '',
  du: '',
  au: '',
  sansEcheance: true,
  statuts: [],
  agents: [],
  projets: [],
  enRetard: false,
  mesActivites: false,
  archives: false,
}

function lireUrl(): Partial<Filtres> {
  const p = new URLSearchParams(window.location.search)
  const nombres = (cle: string): number[] =>
    (p.get(cle) ?? '')
      .split(',')
      .map((v) => Number.parseInt(v, 10))
      .filter((v) => Number.isInteger(v))

  const lu: Partial<Filtres> = {}

  if (p.has('q')) lu.recherche = p.get('q') ?? ''
  if (p.has('du')) lu.du = p.get('du') ?? ''
  if (p.has('au')) lu.au = p.get('au') ?? ''
  if (p.has('sans_echeance')) lu.sansEcheance = p.get('sans_echeance') === '1'
  if (p.has('statuts'))
    lu.statuts = (p.get('statuts') ?? '')
      .split(',')
      .filter(Boolean) as StatutAffiche[]
  if (p.has('agents')) lu.agents = nombres('agents')
  if (p.has('projets')) lu.projets = nombres('projets')
  if (p.has('late')) lu.enRetard = p.get('late') === '1'
  if (p.has('mine')) lu.mesActivites = p.get('mine') === '1'
  if (p.has('archived')) lu.archives = p.get('archived') === '1'

  return lu
}

function ecrireUrl(filtres: Filtres): void {
  const p = new URLSearchParams()

  if (filtres.recherche) p.set('q', filtres.recherche)
  if (filtres.du) p.set('du', filtres.du)
  if (filtres.au) p.set('au', filtres.au)
  // N'apparaît que si l'utilisateur a décoché la valeur par défaut.
  if (!filtres.sansEcheance) p.set('sans_echeance', '0')
  if (filtres.statuts.length) p.set('statuts', filtres.statuts.join(','))
  if (filtres.agents.length) p.set('agents', filtres.agents.join(','))
  if (filtres.projets.length) p.set('projets', filtres.projets.join(','))
  if (filtres.enRetard) p.set('late', '1')
  if (filtres.mesActivites) p.set('mine', '1')
  if (filtres.archives) p.set('archived', '1')

  const requete = p.toString()
  const url = requete
    ? `${window.location.pathname}?${requete}`
    : window.location.pathname

  window.history.replaceState(null, '', url)
}

/**
 * Les filtres vivent dans l'URL : une vue filtrée se partage par lien (§4.3).
 *
 * `mesActivites` est activé par défaut pour un agent, pas pour un
 * gestionnaire — sauf si l'URL en décide autrement.
 */
export function useFiltres(estGestionnaire: boolean) {
  const [filtres, setFiltres] = useState<Filtres>(() => {
    const url = lireUrl()

    return {
      ...FILTRES_VIDES,
      mesActivites: url.mesActivites ?? !estGestionnaire,
      ...url,
    }
  })

  useEffect(() => {
    ecrireUrl(filtres)
  }, [filtres])

  const modifier = useCallback(
    <C extends keyof Filtres>(champ: C, valeur: Filtres[C]) => {
      setFiltres((precedents) => ({ ...precedents, [champ]: valeur }))
    },
    [],
  )

  const reinitialiser = useCallback(() => {
    setFiltres({ ...FILTRES_VIDES, mesActivites: !estGestionnaire })
  }, [estGestionnaire])

  const actifs = useMemo(() => {
    const defaut = { ...FILTRES_VIDES, mesActivites: !estGestionnaire }

    return (Object.keys(FILTRES_VIDES) as Array<keyof Filtres>).filter(
      (cle) => JSON.stringify(filtres[cle]) !== JSON.stringify(defaut[cle]),
    ).length
  }, [filtres, estGestionnaire])

  return { filtres, modifier, reinitialiser, nombreFiltresActifs: actifs }
}
