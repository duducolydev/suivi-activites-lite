import type {
  Alignment,
  Borders,
  ConditionalFormattingRule,
  Fill,
  Workbook,
  Worksheet,
} from 'exceljs'
import type { Activite, StatutAffiche } from '../api/types'
import { STATUTS_AFFICHABLES, statutAffiche } from '../api/types'
import {
  dateLongue,
  resumeFiltres,
  type OptionsExport,
} from './options'

const TITRE =
  'PLANIFICATION DES ACTIVITÉS DE LA DIVISION INFORMATIQUE (DI/DSID)'

/** Palette alignée sur celle de la grille, pour que l'un rappelle l'autre. */
const COULEURS = {
  titre: 'FF0F172A',
  entete: 'FF1E293B',
  texteClair: 'FFFFFFFF',
  bordure: 'FFCBD5E1',
  retardFond: 'FFFEE2E2',
  retardTexte: 'FF991B1B',
  bandeAlternee: 'FFF8FAFC',
  tacheFond: 'FFF1F5F9',
  sousTotal: 'FFE2E8F0',
  avancementBarre: 'FF60A5FA',
} as const

const COULEUR_STATUT: Record<StatutAffiche, string> = {
  'Non démarré': 'FFCBD5E1',
  'En cours': 'FFBFDBFE',
  Terminé: 'FFBBF7D0',
  'À renseigner': 'FFFDE68A',
  'En retard': COULEURS.retardFond,
}

const TEXTE_STATUT: Record<StatutAffiche, string> = {
  'Non démarré': 'FF334155',
  'En cours': 'FF1E3A8A',
  Terminé: 'FF065F46',
  'À renseigner': 'FF92400E',
  'En retard': COULEURS.retardTexte,
}

interface Colonne {
  entete: string
  largeur: number
  retourLigne?: boolean
}

const COLONNES: Colonne[] = [
  { entete: 'Projet', largeur: 26, retourLigne: true },
  { entete: 'Activité', largeur: 52, retourLigne: true },
  { entete: 'Responsables', largeur: 24, retourLigne: true },
  { entete: 'Appui', largeur: 20, retourLigne: true },
  { entete: 'Début', largeur: 11 },
  { entete: 'Fin', largeur: 11 },
  { entete: 'Échéance', largeur: 11 },
  { entete: 'Statut', largeur: 15 },
  { entete: 'Avancement', largeur: 12 },
  { entete: 'Motif', largeur: 26, retourLigne: true },
  { entete: 'Observations', largeur: 44, retourLigne: true },
  { entete: 'Supervision', largeur: 22, retourLigne: true },
  { entete: 'Dernière mise à jour', largeur: 24 },
]

const LIGNE_ENTETE = 4
const PREMIERE_LIGNE = LIGNE_ENTETE + 1

function fond(couleur: string): Fill {
  return { type: 'pattern', pattern: 'solid', fgColor: { argb: couleur } }
}

function bordures(): Partial<Borders> {
  const trait = { style: 'thin' as const, color: { argb: COULEURS.bordure } }

  return { top: trait, left: trait, bottom: trait, right: trait }
}

function alignement(retourLigne: boolean): Partial<Alignment> {
  return { vertical: 'top', wrapText: retourLigne }
}

/** Date ISO → vraie date Excel, pas du texte (§6). */
function dateExcel(iso: string | null): Date | null {
  if (!iso) return null

  const [annee, mois, jour] = iso.split('-').map(Number)

  return new Date(annee, mois - 1, jour)
}

export interface ContexteExport {
  options: OptionsExport
  nomsProjets: Map<number, string>
  nomsAgents: Map<number, string>
  maintenant?: Date
}

/**
 * Construit le classeur d'export (§6).
 *
 * Fonction pure : elle ne télécharge rien, ce qui la rend testable sans
 * navigateur.
 */
export async function construireClasseur(
  activites: Activite[],
  contexte: ContexteExport,
): Promise<Workbook> {
  // Import dynamique : ExcelJS pèse lourd et ne sert qu'au moment de l'export.
  const ExcelJS = await import('exceljs')
  const classeur = new ExcelJS.Workbook()
  const maintenant = contexte.maintenant ?? new Date()

  classeur.creator = 'Suivi des activités DI — DSID / ANSD'
  classeur.created = maintenant

  remplirFeuilleActivites(classeur, activites, contexte, maintenant)
  remplirFeuilleSynthese(classeur, activites)

  return classeur
}

function remplirFeuilleActivites(
  classeur: Workbook,
  activites: Activite[],
  contexte: ContexteExport,
  maintenant: Date,
): void {
  const feuille = classeur.addWorksheet('Activités', {
    views: [
      // En-tête figé, et la colonne Projet avec lui (§4.2 et §6).
      { state: 'frozen', xSplit: 1, ySplit: LIGNE_ENTETE },
    ],
    pageSetup: {
      orientation: 'landscape',
      fitToPage: true,
      fitToWidth: 1,
      fitToHeight: 0,
    },
  })

  const derniereColonne = COLONNES.length

  COLONNES.forEach((colonne, index) => {
    feuille.getColumn(index + 1).width = colonne.largeur
  })

  // Ligne 1 : titre.
  feuille.mergeCells(1, 1, 1, derniereColonne)
  const titre = feuille.getCell(1, 1)
  titre.value = TITRE
  titre.font = { bold: true, size: 14, color: { argb: COULEURS.texteClair } }
  titre.fill = fond(COULEURS.titre)
  titre.alignment = { horizontal: 'center', vertical: 'middle' }
  feuille.getRow(1).height = 30

  // Ligne 2 : rappel des filtres et date d'export.
  feuille.mergeCells(2, 1, 2, derniereColonne)
  const rappel = feuille.getCell(2, 1)
  rappel.value = `${resumeFiltres(
    contexte.options,
    contexte.nomsProjets,
    contexte.nomsAgents,
  )} — ${activites.length} activité${activites.length > 1 ? 's' : ''} · Export du ${dateLongue(maintenant)}`
  rappel.font = { italic: true, size: 9, color: { argb: 'FF475569' } }
  rappel.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true }
  feuille.getRow(2).height = 24

  // Ligne 3 : respiration.
  feuille.getRow(3).height = 6

  // Ligne 4 : en-têtes.
  const entete = feuille.getRow(LIGNE_ENTETE)
  COLONNES.forEach((colonne, index) => {
    const cellule = entete.getCell(index + 1)
    cellule.value = colonne.entete
    cellule.font = { bold: true, color: { argb: COULEURS.texteClair } }
    cellule.fill = fond(COULEURS.entete)
    cellule.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true }
    cellule.border = bordures()
  })
  entete.height = 24

  // Données.
  let ligne = PREMIERE_LIGNE
  const blocsProjet: Array<{ nom: string; debut: number; fin: number }> = []

  activites.forEach((activite, rang) => {
    const bloc = blocsProjet.at(-1)

    if (bloc && bloc.nom === activite.projet) {
      bloc.fin = ligne
    } else {
      blocsProjet.push({ nom: activite.projet, debut: ligne, fin: ligne })
    }

    ecrireActivite(feuille, ligne, activite, rang)
    ligne += 1

    if (contexte.options.inclureTaches) {
      for (const tache of activite.taches) {
        ecrireTache(feuille, ligne, tache)
        const courant = blocsProjet.at(-1)

        if (courant) courant.fin = ligne

        ligne += 1
      }
    }
  })

  // Cellules Projet fusionnées, comme dans la fiche d'origine (§6).
  for (const bloc of blocsProjet) {
    if (bloc.fin > bloc.debut) {
      feuille.mergeCells(bloc.debut, 1, bloc.fin, 1)
    }

    const cellule = feuille.getCell(bloc.debut, 1)
    cellule.alignment = { vertical: 'middle', wrapText: true }
    cellule.font = { bold: true, size: 10 }
  }

  const derniereLigne = ligne - 1

  if (derniereLigne >= PREMIERE_LIGNE) {
    feuille.autoFilter = {
      from: { row: LIGNE_ENTETE, column: 1 },
      to: { row: derniereLigne, column: derniereColonne },
    }

    // Barre de progression dans la colonne Avancement, comme dans la grille.
    feuille.addConditionalFormatting({
      ref: `I${PREMIERE_LIGNE}:I${derniereLigne}`,
      rules: [
        {
          type: 'dataBar',
          priority: 1,
          gradient: true,
          showValue: true,
          cfvo: [
            { type: 'num', value: 0 },
            { type: 'num', value: 1 },
          ],
          // `color` est absent du typage DataBarRuleType d'ExcelJS, mais son
          // générateur XML l'écrit bel et bien. Sans lui, la balise <color>
          // manque et le fichier est refusé à la relecture — Excel propose
          // alors de « réparer » le classeur.
          color: { argb: COULEURS.avancementBarre },
        } as unknown as ConditionalFormattingRule,
      ],
    })
  }
}

function ecrireActivite(
  feuille: Worksheet,
  numero: number,
  activite: Activite,
  rang: number,
): void {
  const ligne = feuille.getRow(numero)

  ligne.getCell(1).value = activite.projet
  ligne.getCell(2).value = activite.intitule
  ligne.getCell(3).value = activite.responsables.map((a) => a.nomComplet).join(', ')
  ligne.getCell(4).value = activite.appuis.map((a) => a.nomComplet).join(', ')
  ligne.getCell(5).value = dateExcel(activite.dateDebut)
  ligne.getCell(6).value = dateExcel(activite.dateFin)
  ligne.getCell(7).value = dateExcel(activite.echeance)
  const statut = statutAffiche(activite)
  ligne.getCell(8).value = statut
  // Vraie proportion Excel : 0,75 affiché « 75 % », calculable en formule.
  ligne.getCell(9).value = activite.avancement / 100
  ligne.getCell(10).value = activite.motif ?? ''
  ligne.getCell(11).value = activite.observations ?? ''
  ligne.getCell(12).value = activite.superviseur ?? ''
  ligne.getCell(13).value = activite.misAJourLe
    ? `${new Intl.DateTimeFormat('fr-FR').format(new Date(activite.misAJourLe))}${
        activite.misAJourPar ? ` — ${activite.misAJourPar}` : ''
      }`
    : ''

  COLONNES.forEach((colonne, index) => {
    const cellule = ligne.getCell(index + 1)
    cellule.border = bordures()
    cellule.alignment = alignement(colonne.retourLigne ?? false)
  })

  for (const colonne of [5, 6, 7]) {
    ligne.getCell(colonne).numFmt = 'dd/mm/yyyy'
    ligne.getCell(colonne).alignment = { vertical: 'top', horizontal: 'center' }
  }

  ligne.getCell(9).numFmt = '0 %'
  ligne.getCell(9).alignment = { vertical: 'top', horizontal: 'center' }

  // Pastille de statut.
  const celluleStatut = ligne.getCell(8)
  celluleStatut.fill = fond(COULEUR_STATUT[statut])
  celluleStatut.font = { bold: true, size: 10, color: { argb: TEXTE_STATUT[statut] } }
  celluleStatut.alignment = { vertical: 'top', horizontal: 'center' }

  if (statutAffiche(activite) === 'En retard') {
    // Toute la ligne en rouge clair, comme dans la grille (§6).
    for (let colonne = 1; colonne <= COLONNES.length; colonne += 1) {
      if (colonne === 8) continue

      ligne.getCell(colonne).fill = fond(COULEURS.retardFond)
      ligne.getCell(colonne).font = { color: { argb: COULEURS.retardTexte } }
    }
  } else if (rang % 2 === 1) {
    for (let colonne = 2; colonne <= COLONNES.length; colonne += 1) {
      if (colonne === 8) continue

      ligne.getCell(colonne).fill = fond(COULEURS.bandeAlternee)
    }
  }
}

function ecrireTache(
  feuille: Worksheet,
  numero: number,
  tache: Activite['taches'][number],
): void {
  const ligne = feuille.getRow(numero)

  // Une ligne par tâche, en retrait sous son activité (§6).
  ligne.getCell(2).value = `        ↳ ${tache.intitule}`
  ligne.getCell(3).value = tache.assigne?.nomComplet ?? ''
  ligne.getCell(7).value = dateExcel(tache.echeance)
  ligne.getCell(8).value = tache.fait ? 'Fait' : 'À faire'
  ligne.getCell(9).value = tache.fait ? 1 : 0

  COLONNES.forEach((colonne, index) => {
    const cellule = ligne.getCell(index + 1)
    cellule.border = bordures()
    cellule.alignment = alignement(colonne.retourLigne ?? false)
    cellule.fill = fond(COULEURS.tacheFond)
    cellule.font = { size: 9, italic: true, color: { argb: 'FF475569' } }
  })

  ligne.getCell(7).numFmt = 'dd/mm/yyyy'
  ligne.getCell(9).numFmt = '0 %'
  ligne.getCell(8).alignment = { vertical: 'top', horizontal: 'center' }
  ligne.getCell(9).alignment = { vertical: 'top', horizontal: 'center' }
}

/** Seconde feuille : nombre d'activités par statut et par agent (§6). */
function remplirFeuilleSynthese(classeur: Workbook, activites: Activite[]): void {
  const feuille = classeur.addWorksheet('Synthèse', {
    views: [{ state: 'frozen', ySplit: 1 }],
  })

  feuille.getColumn(1).width = 34
  feuille.getColumn(2).width = 12
  feuille.getColumn(3).width = 12
  feuille.getColumn(4).width = 12
  feuille.getColumn(5).width = 12
  feuille.getColumn(6).width = 14

  feuille.mergeCells(1, 1, 1, 6)
  const titre = feuille.getCell(1, 1)
  titre.value = 'SYNTHÈSE'
  titre.font = { bold: true, size: 13, color: { argb: COULEURS.texteClair } }
  titre.fill = fond(COULEURS.titre)
  titre.alignment = { horizontal: 'center', vertical: 'middle' }
  feuille.getRow(1).height = 24

  let ligne = 3

  // --- Par statut -----------------------------------------------------------
  ligne = sousTitre(feuille, ligne, 'Activités par statut', 3)
  ligne = enteteTableau(feuille, ligne, ['Statut', 'Nombre', 'Part'])

  const total = activites.length || 1

  for (const statut of STATUTS_AFFICHABLES) {
    const nombre = activites.filter((a) => statutAffiche(a) === statut).length
    const courante = feuille.getRow(ligne)

    courante.getCell(1).value = statut
    courante.getCell(1).fill = fond(COULEUR_STATUT[statut])
    courante.getCell(1).font = { bold: true, color: { argb: TEXTE_STATUT[statut] } }
    courante.getCell(2).value = nombre
    courante.getCell(3).value = nombre / total
    courante.getCell(3).numFmt = '0.0 %'

    for (let colonne = 1; colonne <= 3; colonne += 1) {
      courante.getCell(colonne).border = bordures()
    }

    ligne += 1
  }

  const totalLigne = feuille.getRow(ligne)
  totalLigne.getCell(1).value = 'Total'
  totalLigne.getCell(2).value = activites.length
  totalLigne.getCell(3).value = activites.length ? 1 : 0
  totalLigne.getCell(3).numFmt = '0.0 %'

  for (let colonne = 1; colonne <= 3; colonne += 1) {
    totalLigne.getCell(colonne).font = { bold: true }
    totalLigne.getCell(colonne).fill = fond(COULEURS.sousTotal)
    totalLigne.getCell(colonne).border = bordures()
  }

  ligne += 3

  // --- Par agent ------------------------------------------------------------
  ligne = sousTitre(feuille, ligne, 'Activités par agent', 6)
  ligne = enteteTableau(feuille, ligne, [
    'Agent',
    'Total',
    'En cours',
    'Terminées',
    'En retard',
    'Avancement',
  ])

  for (const stat of statistiquesParAgent(activites)) {
    const courante = feuille.getRow(ligne)

    courante.getCell(1).value = stat.nom
    courante.getCell(2).value = stat.total
    courante.getCell(3).value = stat.enCours
    courante.getCell(4).value = stat.terminees
    courante.getCell(5).value = stat.enRetard
    courante.getCell(6).value = stat.avancementMoyen / 100
    courante.getCell(6).numFmt = '0 %'

    if (stat.enRetard > 0) {
      courante.getCell(5).fill = fond(COULEURS.retardFond)
      courante.getCell(5).font = { bold: true, color: { argb: COULEURS.retardTexte } }
    }

    for (let colonne = 1; colonne <= 6; colonne += 1) {
      courante.getCell(colonne).border = bordures()

      if (colonne > 1) {
        courante.getCell(colonne).alignment = { horizontal: 'center' }
      }
    }

    ligne += 1
  }

  // Les activités sans responsable ne doivent pas disparaître du bilan.
  const orphelines = activites.filter(
    (a) => a.responsables.length === 0 && a.appuis.length === 0,
  ).length

  if (orphelines > 0) {
    ligne += 1
    const note = feuille.getRow(ligne)
    feuille.mergeCells(ligne, 1, ligne, 6)
    note.getCell(1).value = `${orphelines} activité${
      orphelines > 1 ? 's' : ''
    } sans responsable ni appui, non comptée${orphelines > 1 ? 's' : ''} ci-dessus.`
    note.getCell(1).font = { italic: true, size: 9, color: { argb: 'FF92400E' } }
  }
}

function sousTitre(
  feuille: Worksheet,
  ligne: number,
  texte: string,
  largeur: number,
): number {
  feuille.mergeCells(ligne, 1, ligne, largeur)
  const cellule = feuille.getCell(ligne, 1)
  cellule.value = texte
  cellule.font = { bold: true, size: 11, color: { argb: COULEURS.entete } }

  return ligne + 1
}

function enteteTableau(
  feuille: Worksheet,
  ligne: number,
  entetes: string[],
): number {
  const courante = feuille.getRow(ligne)

  entetes.forEach((texte, index) => {
    const cellule = courante.getCell(index + 1)
    cellule.value = texte
    cellule.font = { bold: true, color: { argb: COULEURS.texteClair } }
    cellule.fill = fond(COULEURS.entete)
    cellule.alignment = { horizontal: 'center' }
    cellule.border = bordures()
  })

  return ligne + 1
}

interface StatAgent {
  nom: string
  total: number
  enCours: number
  terminees: number
  enRetard: number
  avancementMoyen: number
}

/** Un agent est compté s'il est responsable **ou** en appui (§6). */
export function statistiquesParAgent(activites: Activite[]): StatAgent[] {
  const parAgent = new Map<string, Activite[]>()

  for (const activite of activites) {
    const noms = new Set(
      [...activite.responsables, ...activite.appuis].map((a) => a.nomComplet),
    )

    for (const nom of noms) {
      const bloc = parAgent.get(nom)

      if (bloc) {
        bloc.push(activite)
      } else {
        parAgent.set(nom, [activite])
      }
    }
  }

  return [...parAgent.entries()]
    .map(([nom, bloc]) => ({
      nom,
      total: bloc.length,
      enCours: bloc.filter((a) => statutAffiche(a) === 'En cours').length,
      terminees: bloc.filter((a) => a.statut === 'Terminé').length,
      enRetard: bloc.filter((a) => statutAffiche(a) === 'En retard').length,
      avancementMoyen: Math.round(
        bloc.reduce((somme, a) => somme + a.avancement, 0) / bloc.length,
      ),
    }))
    .sort((a, b) => b.total - a.total || a.nom.localeCompare(b.nom, 'fr'))
}

/** Déclenche le téléchargement dans le navigateur. */
export async function telecharger(classeur: Workbook, nom: string): Promise<void> {
  const tampon = await classeur.xlsx.writeBuffer()
  const lien = document.createElement('a')
  const url = URL.createObjectURL(
    new Blob([tampon], {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    }),
  )

  lien.href = url
  lien.download = nom
  document.body.append(lien)
  lien.click()
  lien.remove()
  URL.revokeObjectURL(url)
}
