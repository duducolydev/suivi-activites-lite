import { describe, expect, it } from 'vitest'
import type { Filtres } from '../filtres/useFiltres'
import { FILTRES_VIDES } from '../filtres/useFiltres'
import {
  dateLongue,
  formaterDateFr,
  optionsDepuisFiltres,
  resumeFiltres,
  type OptionsExport,
} from './options'

const PROJETS = new Map([
  [1, 'ETTU ANSD'],
  [2, 'SENGEC'],
])
const AGENTS = new Map([
  [14, 'Doudou COLY'],
  [22, 'Moussa SOUNG'],
])

function options(partiel: Partial<OptionsExport> = {}): OptionsExport {
  return {
    du: '',
    au: '',
    sansEcheance: true,
    statuts: [],
    agents: [],
    projets: [],
    enRetard: false,
    mesActivites: false,
    inclureArchivees: false,
    inclureTaches: false,
    ...partiel,
  }
}

function filtres(partiel: Partial<Filtres> = {}): Filtres {
  return { ...FILTRES_VIDES, ...partiel }
}

describe('formaterDateFr', () => {
  it('passe de l’ISO au format jj/mm/aaaa', () => {
    expect(formaterDateFr('2026-10-09')).toBe('09/10/2026')
  })
})

describe('dateLongue', () => {
  it('écrit le mois en toutes lettres', () => {
    expect(dateLongue(new Date(2026, 11, 1))).toBe('1 décembre 2026')
    expect(dateLongue(new Date(2026, 7, 15))).toBe('15 août 2026')
  })
})

describe('optionsDepuisFiltres', () => {
  it('reprend les filtres affichés', () => {
    const resultat = optionsDepuisFiltres(
      filtres({
        du: '2026-01-01',
        au: '2026-12-31',
        statuts: ['En cours'],
        agents: [14],
        projets: [2],
        enRetard: true,
        mesActivites: true,
        archives: true,
      }),
    )

    expect(resultat).toMatchObject({
      du: '2026-01-01',
      au: '2026-12-31',
      statuts: ['En cours'],
      agents: [14],
      projets: [2],
      enRetard: true,
      mesActivites: true,
      inclureArchivees: true,
    })
  })

  it('ne coche pas les tâches par défaut', () => {
    expect(optionsDepuisFiltres(filtres()).inclureTaches).toBe(false)
  })

  it('copie les listes plutôt que de les partager', () => {
    const source = filtres({ statuts: ['En cours'] })
    const resultat = optionsDepuisFiltres(source)

    resultat.statuts.push('Terminé')

    expect(source.statuts).toEqual(['En cours'])
  })
})

describe('resumeFiltres', () => {
  it('annonce une période ouverte quand aucune borne n’est posée', () => {
    const resume = resumeFiltres(options(), PROJETS, AGENTS)

    expect(resume).toContain('Période : toutes')
    expect(resume).toContain('Statuts : tous')
    expect(resume).toContain('Activités actives')
  })

  it('précise le sort des activités sans échéance', () => {
    const periode = { du: '2026-01-01', au: '2026-12-31' }

    expect(
      resumeFiltres(options({ ...periode, sansEcheance: true }), PROJETS, AGENTS),
    ).toContain('sans échéance incluses')

    expect(
      resumeFiltres(options({ ...periode, sansEcheance: false }), PROJETS, AGENTS),
    ).toContain('sans échéance exclues')
  })

  it('nomme les agents et les projets plutôt que leurs identifiants', () => {
    const resume = resumeFiltres(
      options({ agents: [14, 22], projets: [2] }),
      PROJETS,
      AGENTS,
    )

    expect(resume).toContain('Agents : Doudou COLY, Moussa SOUNG')
    expect(resume).toContain('Projets : SENGEC')
    expect(resume).not.toContain('#14')
  })

  it('se rabat sur l’identifiant si le nom est inconnu', () => {
    expect(resumeFiltres(options({ agents: [999] }), PROJETS, AGENTS)).toContain(
      '#999',
    )
  })

  it('signale les restrictions qui réduisent le contenu du fichier', () => {
    const resume = resumeFiltres(
      options({ enRetard: true, mesActivites: true, inclureTaches: true }),
      PROJETS,
      AGENTS,
    )

    expect(resume).toContain('En retard uniquement')
    expect(resume).toContain('Mes activités uniquement')
    expect(resume).toContain('Tâches incluses')
  })

  it('distingue clairement les archives', () => {
    expect(
      resumeFiltres(options({ inclureArchivees: true }), PROJETS, AGENTS),
    ).toContain('Archives')
  })
})
