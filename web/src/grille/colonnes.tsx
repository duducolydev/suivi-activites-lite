import type {
  ColDef,
  EditableCallbackParams,
  ValueFormatterParams,
} from 'ag-grid-community'
import type {
  Agent,
  ChampActivite,
  LigneGrille,
  Projet,
  VueGrille,
} from '../api/types'
import { STATUTS } from '../api/types'
import {
  BarreAvancement,
  CelluleActions,
  CelluleActivite,
  CelluleAgents,
  CelluleDate,
  CelluleEcheance,
  CelluleMiseAJour,
  CelluleTaches,
  couleurProjet,
  formaterAgents,
  PastilleStatut,
} from './cellules'
import { editeurAgentsAvec } from './EditeurAgents'

/**
 * Une cellule n'est modifiable que si le serveur l'autorise. La carte `droits`
 * est calculée par App\Serializer\ActivityPresenter : le front ne reproduit
 * aucune règle métier (§3).
 */
function modifiableSi(champ: ChampActivite) {
  return ({ data }: EditableCallbackParams): boolean => {
    const ligne = data as LigneGrille | undefined

    // Les lignes de groupe et les panneaux de tâches ne portent pas de champs.
    if (ligne?.typeLigne !== 'activite') return false

    return ligne.droits[champ] === true
  }
}

/** Dates affichées en jj/mm/aaaa, stockées en ISO (§1). */
function formaterDate({ value }: ValueFormatterParams): string {
  if (typeof value !== 'string' || value === '') return ''

  const [annee, mois, jour] = value.split('-')

  return `${jour}/${mois}/${annee}`
}

/** Accepte jj/mm/aaaa comme aaaa-mm-jj à la saisie. */
function analyserDate({ newValue }: { newValue: unknown }): string | null {
  if (typeof newValue !== 'string' || newValue.trim() === '') return null

  const saisie = newValue.trim()
  const fr = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(saisie)

  if (fr) return `${fr[3]}-${fr[2]}-${fr[1]}`

  return /^\d{4}-\d{2}-\d{2}$/.test(saisie) ? saisie : null
}

interface OptionsColonnes {
  projets: Projet[]
  agents: Agent[]
  lectureSeule: boolean
  vue: VueGrille
}

export function construireColonnes({
  projets,
  agents,
  lectureSeule,
  vue,
}: OptionsColonnes): ColDef[] {
  const editable = (champ: ChampActivite) =>
    lectureSeule ? false : modifiableSi(champ)

  // L'éditeur est construit une fois par jeu d'agents : AG Grid instancie le
  // composant lui-même et ne lui passe pas de props applicatives.
  const editeurAgents = editeurAgentsAvec(agents)

  return [
    {
      // En vue par projet, l'en-tête de groupe porte déjà le nom : la colonne
      // ferait doublon et prendrait de la place pour rien.
      field: 'projet',
      headerName: 'Projet',
      width: 170,
      hide: vue === 'projet',
      editable: editable('projetId'),
      cellEditor: 'agSelectCellEditor',
      cellEditorParams: { values: projets.map((p) => p.nom) },
      tooltipField: 'projet',
      cellRenderer: ({ value }: { value: unknown }) =>
        typeof value === 'string' ? (
          <span
            className="pastille"
            style={{
              color: couleurProjet(value),
              background: `${couleurProjet(value)}14`,
            }}
          >
            {value}
          </span>
        ) : null,
    },
    {
      // Colonne principale, figée : l'intitulé et son observation.
      field: 'intitule',
      headerName: 'Activité',
      flex: 1,
      minWidth: 320,
      pinned: 'left',
      editable: editable('intitule'),
      cellEditor: 'agLargeTextCellEditor',
      cellEditorPopup: true,
      cellEditorParams: { maxLength: 4000, rows: 6, cols: 60 },
      cellRenderer: CelluleActivite,
    },
    {
      field: 'responsables',
      headerName: 'Responsables',
      width: 220,
      editable: editable('responsables'),
      cellEditor: editeurAgents,
      cellEditorPopup: true,
      cellRenderer: CelluleAgents,
      // Sans formateur explicite, AG Grid en déduit un pour cette valeur
      // complexe et émet l'avertissement #48 à chaque rendu.
      valueFormatter: ({ value }) => formaterAgents(value),
      // L'éditeur rend déjà une liste d'AgentResume : le parseur ne fait que
      // la laisser passer. Sans lui, AG Grid en déduit un et avertit (#48).
      valueParser: ({ newValue }) => newValue,
      headerTooltip: `Double-cliquez pour désigner les responsables (${agents.length} agents actifs)`,
      filterValueGetter: ({ data }) => {
        const ligne = data as LigneGrille

        return ligne.typeLigne === 'activite'
          ? formaterAgents(ligne.responsables)
          : ''
      },
    },
    {
      field: 'appuis',
      headerName: 'Appui',
      width: 120,
      editable: editable('appuis'),
      cellEditor: editeurAgents,
      cellEditorPopup: true,
      cellRenderer: CelluleAgents,
      valueFormatter: ({ value }) => formaterAgents(value),
      valueParser: ({ newValue }) => newValue,
      headerTooltip: 'Double-cliquez pour désigner les agents en appui',
      filterValueGetter: ({ data }) => {
        const ligne = data as LigneGrille

        return ligne.typeLigne === 'activite' ? formaterAgents(ligne.appuis) : ''
      },
    },
    {
      field: 'statut',
      headerName: 'Statut',
      width: 150,
      editable: editable('statut'),
      cellRenderer: PastilleStatut,
      cellEditor: 'agSelectCellEditor',
      cellEditorParams: { values: [...STATUTS] },
    },
    {
      field: 'avancement',
      headerName: 'Avancement',
      width: 165,
      editable: editable('avancement'),
      cellRenderer: BarreAvancement,
      cellEditor: 'agNumberCellEditor',
      cellEditorParams: { min: 0, max: 100, precision: 0 },
      filter: 'agNumberColumnFilter',
    },
    {
      field: 'echeance',
      headerName: 'Échéance',
      width: 145,
      editable: editable('echeance'),
      cellRenderer: CelluleEcheance,
      valueFormatter: formaterDate,
      valueParser: analyserDate,
      headerTooltip:
        'Souvent vide à l’import. Chacun peut renseigner celle de ses activités.',
    },
    {
      field: 'dateDebut',
      headerName: 'Début',
      width: 110,
      editable: editable('dateDebut'),
      cellRenderer: CelluleDate,
      valueFormatter: formaterDate,
      valueParser: analyserDate,
    },
    {
      field: 'dateFin',
      headerName: 'Fin',
      width: 110,
      editable: editable('dateFin'),
      cellRenderer: CelluleDate,
      valueFormatter: formaterDate,
      valueParser: analyserDate,
    },
    {
      field: 'nbTaches',
      headerName: 'Tâches',
      width: 130,
      editable: false,
      sortable: false,
      cellRenderer: CelluleTaches,
      filter: 'agNumberColumnFilter',
      headerTooltip:
        'Cliquez sur le compteur pour déplier la checklist. Dès qu’une activité a une tâche, son avancement est calculé automatiquement.',
    },
    {
      field: 'motif',
      headerName: 'Motif',
      width: 190,
      hide: true,
      editable: editable('motif'),
      tooltipField: 'motif',
    },
    {
      field: 'observations',
      headerName: 'Observations',
      width: 300,
      hide: true,
      editable: editable('observations'),
      cellEditor: 'agLargeTextCellEditor',
      cellEditorPopup: true,
      cellEditorParams: { maxLength: 4000, rows: 6, cols: 60 },
      tooltipField: 'observations',
    },
    {
      field: 'superviseur',
      headerName: 'Supervision',
      width: 160,
      editable: editable('superviseur'),
      tooltipField: 'superviseur',
    },
    {
      field: 'misAJourLe',
      headerName: 'Mis à jour',
      width: 150,
      editable: false,
      cellRenderer: CelluleMiseAJour,
    },
    {
      // Colonnes de contrôle de l'import, masquées par défaut.
      field: 'responsableBrut',
      headerName: 'Responsable (texte du classeur)',
      width: 240,
      editable: false,
      hide: true,
      tooltipField: 'responsableBrut',
    },
    {
      field: 'sourceImport',
      headerName: 'Source',
      width: 110,
      editable: false,
      hide: true,
    },
    {
      colId: 'actions',
      headerName: '',
      pinned: 'right',
      width: 104,
      editable: false,
      sortable: false,
      filter: false,
      resizable: false,
      suppressMovable: true,
      cellRenderer: CelluleActions,
    },
  ]
}
