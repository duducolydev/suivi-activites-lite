import { describe, expect, it } from 'vitest'
import type { Activite, LigneGroupe } from '../api/types'
import { estGroupe, identifiantLigne } from '../api/types'
import { compter, construireLignes, dateReference, filtrer } from './filtrer'
import { FILTRES_VIDES, type Filtres } from './useFiltres'

let compteur = 0

function activite(partiel: Partial<Activite> = {}): Activite {
  compteur += 1

  return {
    id: compteur,
    projetId: 1,
    projet: 'ETTU ANSD',
    intitule: 'Une activité',
    dateDebut: null,
    dateFin: null,
    echeance: null,
    statut: 'En cours',
    avancement: 0,
    avancementCalcule: false,
    motif: null,
    observations: null,
    superviseur: null,
    responsables: [],
    appuis: [],
    nbTaches: 0,
    nbTachesFaites: 0,
    taches: [],
    peutGererTaches: true,
    agentsAssignables: [],
    enRetard: false,
    archivee: false,
    sourceImport: 'S2 2026',
    responsableBrut: null,
    misAJourLe: null,
    misAJourPar: null,
    mienne: false,
    droits: {
      statut: true,
      avancement: true,
      echeance: true,
      motif: true,
      observations: true,
      intitule: false,
      projetId: false,
      dateDebut: false,
      dateFin: false,
      superviseur: false,
      responsables: false,
      appuis: false,
    },
    ...partiel,
  }
}

function filtres(partiel: Partial<Filtres> = {}): Filtres {
  return { ...FILTRES_VIDES, ...partiel }
}

describe('dateReference', () => {
  it("prend l'échéance quand elle est renseignée", () => {
    expect(
      dateReference(activite({ echeance: '2026-10-09', dateFin: '2026-12-31' })),
    ).toBe('2026-10-09')
  })

  it('retombe sur la date de fin sinon', () => {
    expect(dateReference(activite({ dateFin: '2026-12-31' }))).toBe('2026-12-31')
  })

  it("vaut null quand aucune des deux n'est renseignée", () => {
    expect(dateReference(activite())).toBeNull()
  })
})

describe('filtrer', () => {
  it('ne retient que mes activités quand la bascule est active', () => {
    const lignes = [activite({ mienne: true }), activite({ mienne: false })]

    expect(filtrer(lignes, filtres({ mesActivites: true }))).toHaveLength(1)
  })

  it('cumule les filtres', () => {
    const cible = activite({
      mienne: true,
      statut: 'En cours',
      projetId: 7,
      enRetard: true,
    })
    const lignes = [
      cible,
      activite({ mienne: true, statut: 'Terminé', projetId: 7, enRetard: true }),
      activite({ mienne: false, statut: 'En cours', projetId: 7, enRetard: true }),
      activite({ mienne: true, statut: 'En cours', projetId: 8, enRetard: true }),
      activite({ mienne: true, statut: 'En cours', projetId: 7, enRetard: false }),
    ]

    const resultat = filtrer(
      lignes,
      filtres({
        mesActivites: true,
        statuts: ['En retard'],
        projets: [7],
        enRetard: true,
      }),
    )

    expect(resultat).toEqual([cible])
  })

  it('filtre sur le statut affiché plutôt que sur le statut enregistré', () => {
    const enRetard = activite({ statut: 'En cours', enRetard: true })
    const enCours = activite({ statut: 'En cours' })

    expect(
      filtrer([enRetard, enCours], filtres({ statuts: ['En retard'] })),
    ).toEqual([enRetard])
  })

  it('ne retient pas une activité terminée avec un indicateur de retard périmé', () => {
    const terminee = activite({ statut: 'Terminé', enRetard: true })

    expect(filtrer([terminee], filtres({ enRetard: true }))).toEqual([])
  })

  it('retient un agent responsable OU en appui', () => {
    const responsable = activite({
      responsables: [{ id: 14, nomComplet: 'Doudou COLY' }],
    })
    const enAppui = activite({ appuis: [{ id: 14, nomComplet: 'Doudou COLY' }] })
    const etranger = activite({
      responsables: [{ id: 22, nomComplet: 'Moussa SOUNG' }],
    })

    const resultat = filtrer(
      [responsable, enAppui, etranger],
      filtres({ agents: [14] }),
    )

    expect(resultat).toHaveLength(2)
    expect(resultat).not.toContain(etranger)
  })

  describe('période', () => {
    it("s'applique sur l'échéance, et à défaut sur la date de fin", () => {
      const dans = activite({ echeance: '2026-10-15' })
      const avant = activite({ echeance: '2026-09-01' })
      const parDateFin = activite({ dateFin: '2026-10-20' })

      const resultat = filtrer(
        [dans, avant, parDateFin],
        filtres({ du: '2026-10-01', au: '2026-10-31' }),
      )

      expect(resultat).toEqual([dans, parDateFin])
    })

    it('inclut les activités sans date quand la case est cochée', () => {
      const sansDate = activite()

      expect(
        filtrer(
          [sansDate],
          filtres({ du: '2026-10-01', au: '2026-10-31', sansEcheance: true }),
        ),
      ).toEqual([sansDate])
    })

    it('les exclut quand la case est décochée', () => {
      expect(
        filtrer(
          [activite()],
          filtres({ du: '2026-10-01', au: '2026-10-31', sansEcheance: false }),
        ),
      ).toEqual([])
    })

    it("n'écarte rien tant qu'aucune borne n'est posée", () => {
      const lignes = [activite(), activite({ echeance: '2020-01-01' })]

      expect(filtrer(lignes, filtres())).toHaveLength(2)
    })
  })

  describe('recherche', () => {
    it('ignore accents et casse', () => {
      const cible = activite({ intitule: 'Mise à niveau du Datacenter' })

      expect(filtrer([cible], filtres({ recherche: 'DATACENTER' }))).toEqual([
        cible,
      ])
      expect(filtrer([cible], filtres({ recherche: 'a niveau' }))).toEqual([
        cible,
      ])
    })

    it('porte aussi sur les observations et les responsables', () => {
      const parObservation = activite({ observations: 'Relance du marché' })
      const parResponsable = activite({
        responsables: [{ id: 1, nomComplet: 'Houleymatou DIALLO' }],
      })

      expect(
        filtrer([parObservation], filtres({ recherche: 'relance' })),
      ).toHaveLength(1)
      expect(
        filtrer([parResponsable], filtres({ recherche: 'diallo' })),
      ).toHaveLength(1)
    })
  })
})

describe('construireLignes', () => {
  const lignes = [
    activite({
      projet: 'SENGEC',
      avancement: 100,
      statut: 'Terminé',
      enRetard: true,
    }),
    activite({ projet: 'SENGEC', avancement: 0, enRetard: true }),
    activite({ projet: 'ANA', avancement: 50 }),
  ]

  it('insère une ligne de synthèse par projet, triée alphabétiquement', () => {
    const resultat = construireLignes(lignes, new Set(), 'projet')

    expect(resultat.map((l) => (estGroupe(l) ? `G:${l.cle}` : 'A'))).toEqual([
      'G:ANA',
      'A',
      'G:SENGEC',
      'A',
      'A',
    ])
  })

  it('calcule le nombre, les retards et la moyenne du groupe', () => {
    const resultat = construireLignes(lignes, new Set(), 'projet')
    const sengec = resultat.find(
      (l): l is LigneGroupe => estGroupe(l) && l.cle === 'SENGEC',
    )

    expect(sengec).toMatchObject({
      nbActivites: 2,
      nbEnRetard: 1,
      nbTerminees: 1,
      avancementMoyen: 50,
    })
  })

  it('masque les activités des projets repliés sans perdre la synthèse', () => {
    const resultat = construireLignes(lignes, new Set(['SENGEC']), 'projet')
    const sengec = resultat.find(
      (l): l is LigneGroupe => estGroupe(l) && l.cle === 'SENGEC',
    )

    expect(sengec?.replie).toBe(true)
    expect(sengec?.nbActivites).toBe(2)
    expect(resultat.filter((l) => !estGroupe(l))).toHaveLength(1)
  })

  it('renvoie une liste plate quand le regroupement est désactivé', () => {
    const resultat = construireLignes(lignes, new Set(), 'flat')

    expect(resultat).toHaveLength(3)
    expect(resultat.some(estGroupe)).toBe(false)
  })

  it('ne produit aucun groupe sur une liste vide', () => {
    expect(construireLignes([], new Set(), 'projet')).toEqual([])
  })

  describe('vue par agent', () => {
    const doudou = { id: 14, nomComplet: 'Doudou COLY' }
    const moussa = { id: 22, nomComplet: 'Moussa SOUNG' }

    it('range chaque activité sous chaque personne qui s’en occupe', () => {
      const partagee = activite({ responsables: [doudou], appuis: [moussa] })
      const resultat = construireLignes([partagee], new Set(), 'agent')

      const groupes = resultat
        .filter(estGroupe)
        .map((l) => l.cle)
        .sort()

      expect(groupes).toEqual(['Doudou COLY', 'Moussa SOUNG'])
      expect(resultat.filter((l) => l.typeLigne === 'activite')).toHaveLength(2)
    })

    it('garde un identifiant unique malgré la duplication', () => {
      const partagee = activite({ responsables: [doudou], appuis: [moussa] })
      const resultat = construireLignes([partagee], new Set(), 'agent')

      expect(new Set(resultat.map(identifiantLigne)).size).toBe(resultat.length)
    })

    it('ne compte pas deux fois une personne citée en responsable et en appui', () => {
      const deuxFois = activite({ responsables: [doudou], appuis: [doudou] })
      const resultat = construireLignes([deuxFois], new Set(), 'agent')

      expect(resultat.filter(estGroupe)).toHaveLength(1)
      expect(resultat.filter((l) => l.typeLigne === 'activite')).toHaveLength(1)
    })

    it('ne fait pas disparaître une activité sans personne', () => {
      const orpheline = activite({ responsables: [], appuis: [] })
      const resultat = construireLignes([orpheline], new Set(), 'agent')

      expect(resultat.filter(estGroupe).map((l) => l.cle)).toEqual([
        'Sans responsable',
      ])
      expect(resultat.filter((l) => l.typeLigne === 'activite')).toHaveLength(1)
    })
  })
})

describe('compter', () => {
  it('compte par statut et les retards', () => {
    expect(
      compter([
        activite({ statut: 'En cours', enRetard: true }),
        activite({ statut: 'En cours' }),
        activite({ statut: 'Terminé' }),
        activite({ statut: 'À renseigner', enRetard: true }),
      ]),
    ).toEqual({
      total: 4,
      enCours: 1,
      enRetard: 2,
      terminees: 1,
      aRenseigner: 0,
      nonDemarrees: 0,
    })
  })
})
