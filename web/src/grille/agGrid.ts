import {
  AllCommunityModule,
  ModuleRegistry,
  themeQuartz,
  type GridOptions,
} from 'ag-grid-community'
import { AG_GRID_LOCALE_FR } from '@ag-grid-community/locale'

// AG Grid 36 impose d'enregistrer explicitement les modules utilisés.
ModuleRegistry.registerModules([AllCommunityModule])

/**
 * Thème repris de la charte « Clair premium » : pas de bordures de colonnes,
 * en-têtes discrets en gris, lignes aérées, accents bleus ANSD.
 */
export const themeAnsd = themeQuartz.withParams({
  fontFamily: 'Inter, system-ui, sans-serif',
  fontSize: 13.5,
  accentColor: '#2457a6',
  foregroundColor: '#172337',
  backgroundColor: '#ffffff',
  borderColor: '#edf0f5',
  headerBackgroundColor: '#ffffff',
  headerTextColor: '#8793a7',
  headerFontWeight: 600,
  headerFontSize: 12,
  rowHoverColor: '#f5f8fc',
  selectedRowBackgroundColor: '#eaf1fc',
  wrapperBorder: false,
  wrapperBorderRadius: 0,
  columnBorder: false,
  headerColumnBorder: false,
  headerColumnResizeHandleColor: '#d9e0ea',
  cellHorizontalPadding: 14,
  checkboxCheckedBackgroundColor: '#2457a6',
  checkboxCheckedBorderColor: '#2457a6',
})

export const HAUTEUR_LIGNE = 58
export const HAUTEUR_GROUPE = 52
export const HAUTEUR_ENTETE = 44

/**
 * Comportement « Excel » commun à la grille principale et aux archives (§4.2).
 */
export const optionsCommunes: GridOptions = {
  theme: themeAnsd,
  localeText: AG_GRID_LOCALE_FR,
  // Édition au double-clic, à Entrée ou à F2, validation à Entrée ou Tab.
  stopEditingWhenCellsLoseFocus: true,
  singleClickEdit: false,
  animateRows: true,
  rowHeight: HAUTEUR_LIGNE,
  headerHeight: HAUTEUR_ENTETE,
  // `cellSelection` (la sélection de plages à la Excel) est une fonction
  // Enterprise : l'activer en Community déclenche l'erreur #200 d'AG Grid à
  // chaque chargement. La navigation au clavier, elle, fonctionne sans elle.
  rowSelection: {
    mode: 'multiRow',
    // Ni les lignes de synthèse ni les panneaux de tâches ne se cochent.
    checkboxes: (params) => params.data?.typeLigne === 'activite',
    headerCheckbox: true,
    isRowSelectable: (node) => node.data?.typeLigne === 'activite',
    enableClickSelection: false,
  },
  selectionColumnDef: { pinned: 'left', width: 52 },
  suppressMovableColumns: false,
  defaultColDef: {
    sortable: true,
    filter: true,
    resizable: true,
    suppressHeaderMenuButton: true,
  },
}
