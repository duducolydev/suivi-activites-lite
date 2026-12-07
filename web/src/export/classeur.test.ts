import { describe, expect, it } from 'vitest'
import type { Workbook, Worksheet } from 'exceljs'
import type { Activite, Tache } from '../api/types'
import { construireClasseur, statistiquesParAgent } from './classeur'
import {
  nomFichier,
  selectionner,
  type OptionsExport,
} from './options'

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
      intitule: true,
      projetId: true,
      dateDebut: true,
      dateFin: true,
      superviseur: true,
      responsables: true,
      appuis: true,
    },
    ...partiel,
  }
}

function tache(partiel: Partial<Tache> = {}): Tache {
  compteur += 1

  return {
    id: compteur,
    intitule: 'Une tâche',
    fait: false,
    echeance: null,
    assigne: null,
    ordre: 1,
    ...partiel,
  }
}

const OPTIONS_VIDES: OptionsExport = {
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
}

function options(partiel: Partial<OptionsExport> = {}): OptionsExport {
  return { ...OPTIONS_VIDES, ...partiel }
}

async function classeurPour(
  activites: Activite[],
  partiel: Partial<OptionsExport> = {},
): Promise<Workbook> {
  return construireClasseur(activites, {
    options: options(partiel),
    nomsProjets: new Map([[1, 'ETTU ANSD']]),
    nomsAgents: new Map([[14, 'Doudou COLY']]),
    maintenant: new Date(2026, 11, 1),
  })
}

function feuilleActivites(classeur: Workbook): Worksheet {
  const feuille = classeur.getWorksheet('Activités')

  if (!feuille) throw new Error('feuille Activités absente')

  return feuille
}

const LIGNE_ENTETE = 4
const PREMIERE = 5

describe('nomFichier', () => {
  it('reprend la période et la date d’export', () => {
    expect(
      nomFichier(
        options({ du: '2026-01-01', au: '2026-12-31' }),
        new Date(2026, 11, 1),
      ),
    ).toBe('Suivi_activites_DI_20260101_20261231_20261201.xlsx')
  })

  it('indique « tout » quand aucune période n’est posée', () => {
    expect(nomFichier(options(), new Date(2026, 11, 1))).toBe(
      'Suivi_activites_DI_tout_20261201.xlsx',
    )
  })
})

describe('selectionner', () => {
  it('filtre les statuts à partir de leur état affiché', () => {
    const enRetard = activite({ statut: 'En cours', enRetard: true })
    const enCours = activite({ statut: 'En cours' })

    expect(
      selectionner([enRetard, enCours], options({ statuts: ['En retard'] })),
    ).toEqual([enRetard])
  })

  it('applique exactement les mêmes règles que la grille', () => {
    const cible = activite({
      statut: 'En cours',
      projetId: 7,
      responsables: [{ id: 14, nomComplet: 'Doudou COLY' }],
      echeance: '2026-06-15',
    })
    const lignes = [
      cible,
      activite({ statut: 'Terminé', projetId: 7, echeance: '2026-06-15' }),
      activite({ statut: 'En cours', projetId: 8, echeance: '2026-06-15' }),
      activite({ statut: 'En cours', projetId: 7, echeance: '2027-01-01' }),
    ]

    expect(
      selectionner(
        lignes,
        options({
          statuts: ['En cours'],
          projets: [7],
          agents: [14],
          du: '2026-01-01',
          au: '2026-12-31',
        }),
      ),
    ).toEqual([cible])
  })

  it('respecte le choix sur les activités sans échéance', () => {
    const sansDate = [activite()]
    const periode = { du: '2026-01-01', au: '2026-12-31' }

    expect(
      selectionner(sansDate, options({ ...periode, sansEcheance: true })),
    ).toHaveLength(1)
    expect(
      selectionner(sansDate, options({ ...periode, sansEcheance: false })),
    ).toHaveLength(0)
  })
})

describe('construireClasseur', () => {
  it('produit les deux feuilles attendues', async () => {
    const classeur = await classeurPour([activite()])

    expect(classeur.worksheets.map((f) => f.name)).toEqual([
      'Activités',
      'Synthèse',
    ])
  })

  it('porte le titre officiel et le rappel des filtres en tête', async () => {
    const feuille = feuilleActivites(await classeurPour([activite()]))

    expect(feuille.getCell('A1').value).toBe(
      'PLANIFICATION DES ACTIVITÉS DE LA DIVISION INFORMATIQUE (DI/DSID)',
    )
    expect(feuille.getCell('A1').font?.bold).toBe(true)
    expect(String(feuille.getCell('A2').value)).toContain('Export du 1 décembre 2026')
    expect(String(feuille.getCell('A2').value)).toContain('1 activité')
  })

  it('aligne les en-têtes sur les colonnes de la fiche', async () => {
    const feuille = feuilleActivites(await classeurPour([activite()]))
    const entetes = feuille
      .getRow(LIGNE_ENTETE)
      .values as unknown as Array<string | undefined>

    expect(entetes.slice(1)).toEqual([
      'Projet',
      'Activité',
      'Responsables',
      'Appui',
      'Début',
      'Fin',
      'Échéance',
      'Statut',
      'Avancement',
      'Motif',
      'Observations',
      'Supervision',
      'Dernière mise à jour',
    ])
    expect(feuille.getRow(LIGNE_ENTETE).getCell(1).font?.bold).toBe(true)
  })

  it('fige l’en-tête et la colonne Projet, et active les filtres', async () => {
    const feuille = feuilleActivites(await classeurPour([activite()]))

    expect(feuille.views[0]).toMatchObject({
      state: 'frozen',
      xSplit: 1,
      ySplit: LIGNE_ENTETE,
    })
    expect(feuille.autoFilter).toMatchObject({
      from: { row: LIGNE_ENTETE, column: 1 },
    })
  })

  it('écrit de vraies dates Excel, pas du texte', async () => {
    const feuille = feuilleActivites(
      await classeurPour([
        activite({
          dateDebut: '2026-01-15',
          dateFin: '2026-07-31',
          echeance: '2026-10-09',
        }),
      ]),
    )

    const echeance = feuille.getCell(PREMIERE, 7)
    expect(echeance.value).toBeInstanceOf(Date)
    expect((echeance.value as Date).getFullYear()).toBe(2026)
    expect((echeance.value as Date).getMonth()).toBe(9)
    expect((echeance.value as Date).getDate()).toBe(9)
    expect(echeance.numFmt).toBe('dd/mm/yyyy')

    expect(feuille.getCell(PREMIERE, 5).value).toBeInstanceOf(Date)
    expect(feuille.getCell(PREMIERE, 6).value).toBeInstanceOf(Date)
  })

  it('laisse vides les dates absentes', async () => {
    const feuille = feuilleActivites(await classeurPour([activite()]))

    expect(feuille.getCell(PREMIERE, 7).value).toBeNull()
  })

  it('écrit l’avancement en proportion, calculable en formule', async () => {
    const feuille = feuilleActivites(
      await classeurPour([activite({ avancement: 75 })]),
    )

    const cellule = feuille.getCell(PREMIERE, 9)
    expect(cellule.value).toBe(0.75)
    expect(cellule.numFmt).toBe('0 %')
  })

  it('colore la cellule de statut', async () => {
    const feuille = feuilleActivites(
      await classeurPour([activite({ statut: 'Terminé' })]),
    )

    const cellule = feuille.getCell(PREMIERE, 8)
    expect(cellule.value).toBe('Terminé')
    expect(cellule.fill).toMatchObject({
      type: 'pattern',
      fgColor: { argb: 'FFBBF7D0' },
    })
  })

  it('exporte le statut calculé en retard dans les lignes et la synthèse', async () => {
    const classeur = await classeurPour([
      activite({ statut: 'En cours', enRetard: true }),
    ])
    const celluleStatut = feuilleActivites(classeur).getCell(PREMIERE, 8)

    expect(celluleStatut.value).toBe('En retard')
    expect(celluleStatut.fill).toMatchObject({
      fgColor: { argb: 'FFFEE2E2' },
    })

    const synthese = classeur.getWorksheet('Synthèse')
    if (!synthese) throw new Error('feuille Synthèse absente')

    const ligneRetard = synthese
      .getRows(1, synthese.rowCount)
      ?.find((ligne) => ligne.getCell(1).value === 'En retard')

    expect(ligneRetard?.getCell(1).value).toBe('En retard')
    expect(ligneRetard?.getCell(2).value).toBe(1)
  })

  it('met la ligne en rouge quand l’activité est en retard', async () => {
    const feuille = feuilleActivites(
      await classeurPour([activite({ enRetard: true })]),
    )

    expect(feuille.getCell(PREMIERE, 2).fill).toMatchObject({
      fgColor: { argb: 'FFFEE2E2' },
    })
    expect(feuille.getCell(PREMIERE, 2).font).toMatchObject({
      color: { argb: 'FF991B1B' },
    })
  })

  it('pose une barre de progression colorée sur la colonne Avancement', async () => {
    const feuille = feuilleActivites(
      await classeurPour([activite({ avancement: 0 }), activite({ avancement: 60 })]),
    )

    // `conditionalFormattings` existe à l'exécution mais pas dans le typage
    // publié par ExcelJS.
    const [miseEnForme] = (
      feuille as unknown as {
        conditionalFormattings: Array<{
          ref: string
          rules: Array<Record<string, unknown>>
        }>
      }
    ).conditionalFormattings

    expect(miseEnForme.ref).toBe(`I${PREMIERE}:I${PREMIERE + 1}`)

    // Sans couleur explicite, la balise <color> manque et Excel propose de
    // « réparer » le classeur à l'ouverture.
    expect(miseEnForme.rules.find((r) => r.type === 'dataBar')).toMatchObject({
      priority: 1,
      color: { argb: 'FF60A5FA' },
    })
  })

  it('fusionne les cellules Projet sur un bloc contigu', async () => {
    const feuille = feuilleActivites(
      await classeurPour([
        activite({ projet: 'SENGEC' }),
        activite({ projet: 'SENGEC' }),
        activite({ projet: 'SENGEC' }),
        activite({ projet: 'ODOO' }),
      ]),
    )

    expect(feuille.getCell(PREMIERE, 1).isMerged).toBe(true)
    expect(feuille.getCell(PREMIERE + 2, 1).master.address).toBe(
      feuille.getCell(PREMIERE, 1).address,
    )
    // Projet isolé : pas de fusion.
    expect(feuille.getCell(PREMIERE + 3, 1).isMerged).toBe(false)
    expect(feuille.getCell(PREMIERE + 3, 1).value).toBe('ODOO')
  })

  describe('tâches', () => {
    const avecTaches = [
      activite({
        projet: 'SENGEC',
        taches: [
          tache({ intitule: 'Revue documentaire', fait: true }),
          tache({ intitule: 'Contrôle des données', echeance: '2026-10-09' }),
        ],
      }),
    ]

    it('ne les exporte pas quand la case est décochée', async () => {
      const feuille = feuilleActivites(await classeurPour(avecTaches))

      expect(feuille.getCell(PREMIERE + 1, 2).value).toBeNull()
    })

    it('ajoute une ligne par tâche, en retrait sous son activité', async () => {
      const feuille = feuilleActivites(
        await classeurPour(avecTaches, { inclureTaches: true }),
      )

      expect(String(feuille.getCell(PREMIERE + 1, 2).value)).toContain(
        '↳ Revue documentaire',
      )
      expect(feuille.getCell(PREMIERE + 1, 8).value).toBe('Fait')
      expect(feuille.getCell(PREMIERE + 2, 8).value).toBe('À faire')
      expect(feuille.getCell(PREMIERE + 2, 7).value).toBeInstanceOf(Date)
    })

    it('étend la fusion du projet aux lignes de tâches', async () => {
      const feuille = feuilleActivites(
        await classeurPour(avecTaches, { inclureTaches: true }),
      )

      expect(feuille.getCell(PREMIERE + 2, 1).master.address).toBe(
        feuille.getCell(PREMIERE, 1).address,
      )
    })
  })

  describe('feuille Synthèse', () => {
    it('compte les activités par statut', async () => {
      const classeur = await classeurPour([
        activite({ statut: 'En cours' }),
        activite({ statut: 'En cours' }),
        activite({ statut: 'Terminé' }),
        activite({ statut: 'Non démarré' }),
      ])

      const feuille = classeur.getWorksheet('Synthèse')
      if (!feuille) throw new Error('feuille absente')

      const parStatut = new Map<string, number>()

      feuille.eachRow((ligne) => {
        const libelle = ligne.getCell(1).value
        const nombre = ligne.getCell(2).value

        if (typeof libelle === 'string' && typeof nombre === 'number') {
          parStatut.set(libelle, nombre)
        }
      })

      expect(parStatut.get('En cours')).toBe(2)
      expect(parStatut.get('Terminé')).toBe(1)
      expect(parStatut.get('Non démarré')).toBe(1)
      expect(parStatut.get('À renseigner')).toBe(0)
      expect(parStatut.get('Total')).toBe(4)
    })
  })
})

describe('statistiquesParAgent', () => {
  const doudou = { id: 14, nomComplet: 'Doudou COLY' }
  const moussa = { id: 22, nomComplet: 'Moussa SOUNG' }

  it('compte un agent responsable ou en appui, sans le compter deux fois', () => {
    const stats = statistiquesParAgent([
      activite({ responsables: [doudou], statut: 'Terminé', avancement: 100 }),
      activite({ appuis: [doudou], statut: 'En cours', enRetard: true }),
      // Cité deux fois sur la même activité : une seule fois au compteur.
      activite({
        responsables: [doudou],
        appuis: [doudou],
        statut: 'Non démarré',
      }),
      activite({ responsables: [moussa] }),
    ])

    const stat = stats.find((s) => s.nom === 'Doudou COLY')

    expect(stat).toMatchObject({
      total: 3,
      enCours: 0,
      terminees: 1,
      enRetard: 1,
    })
    expect(stats[0].nom).toBe('Doudou COLY')
  })

  it('ignore les activités sans personne', () => {
    expect(statistiquesParAgent([activite()])).toEqual([])
  })
})
