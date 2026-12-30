import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { AgGridReact } from 'ag-grid-react'
import type {
  CellClickedEvent,
  ColumnState,
  GridReadyEvent,
  RowClassParams,
  SortChangedEvent,
} from 'ag-grid-community'
import { api } from '../api/client'
import type { LigneGrille, StatutAffiche, VueGrille } from '../api/types'
import { estGroupe, identifiantLigne, statutAffiche } from '../api/types'
import { useAuth } from '../auth/AuthContext'
import { confirmer } from '../composants/alertes'
import { CartesKpi } from '../composants/CartesKpi'
import { DialogueExport } from '../export/DialogueExport'
import { BarreFiltres } from '../filtres/BarreFiltres'
import { compter, construireLignes, filtrer } from '../filtres/filtrer'
import type { Filtres } from '../filtres/useFiltres'
import { DialogueNouvelleActivite } from '../grille/DialogueNouvelleActivite'
import { LigneSynthese } from '../grille/cellules'
import { construireColonnes } from '../grille/colonnes'
import {
  HAUTEUR_GROUPE,
  HAUTEUR_LIGNE,
  optionsCommunes,
} from '../grille/agGrid'
import { TiroirActivite } from '../grille/TiroirActivite'
import { DialogueProjets } from '../grille/DialogueProjets'
import { useActionsGestionnaire } from '../grille/useActionsGestionnaire'
import { useEnregistrement } from '../grille/useEnregistrement'
import { useTaches } from '../taches/useTaches'

const CLE_COLONNES = 'suivi-di.etat-colonnes'

interface Props {
  filtres: Filtres
  modifier: <C extends keyof Filtres>(champ: C, valeur: Filtres[C]) => void
  reinitialiser: () => void
  nombreFiltresActifs: number
  titre: string
  sousTitre: string
}

export function ActivitiesPage({
  filtres,
  modifier,
  reinitialiser,
  nombreFiltresActifs,
  titre,
  sousTitre,
}: Props) {
  const { utilisateur } = useAuth()
  const estGestionnaire = utilisateur?.estGestionnaire ?? false

  const [vue, setVue] = useState<VueGrille>('projet')
  const [groupesReplies, setGroupesReplies] = useState<Set<string>>(new Set())
  const [triActif, setTriActif] = useState(false)
  const [dialogueExport, setDialogueExport] = useState(false)
  const [dialogueNouvelle, setDialogueNouvelle] = useState(false)
  const [dialogueProjets, setDialogueProjets] = useState(false)
  // On ne retient que l'identifiant : l'activité affichée est relue à chaque
  // rendu dans la liste à jour. Garder une copie figeait le tiroir, et il
  // fallait le rouvrir pour voir une tâche ajoutée ou cochée.
  const [detailId, setDetailId] = useState<number | null>(null)
  const [selection, setSelection] = useState<number[]>([])
  const grille = useRef<AgGridReact | null>(null)

  const requeteActivites = useQuery({
    queryKey: ['activites', filtres.archives],
    queryFn: () => api.activites(filtres.archives),
  })

  const requeteProjets = useQuery({
    queryKey: ['projets'],
    queryFn: () => api.projets(),
    staleTime: 5 * 60_000,
  })

  const requeteAgents = useQuery({
    queryKey: ['agents'],
    queryFn: () => api.agents(),
    staleTime: 5 * 60_000,
  })

  const { etat, onCellValueChanged, effacerErreur, signalerErreur, signalerOk } =
    useEnregistrement(filtres.archives, requeteProjets.data ?? [])

  const taches = useTaches(
    filtres.archives,
    useCallback(() => grille.current?.api, []),
    signalerErreur,
    signalerOk,
  )

  const actions = useActionsGestionnaire(
    filtres.archives,
    signalerErreur,
    signalerOk,
  )

  const activites = requeteActivites.data?.activites ?? []
  const nombreArchivees = requeteActivites.data?.compteurs.archivees ?? 0

  const filtrees = useMemo(() => filtrer(activites, filtres), [activites, filtres])
  const compteurs = useMemo(() => compter(filtrees), [filtrees])

  const avancementMoyen = useMemo(
    () =>
      filtrees.length === 0
        ? 0
        : Math.round(
            filtrees.reduce((somme, a) => somme + a.avancement, 0) /
              filtrees.length,
          ),
    [filtrees],
  )

  const nombreProjets = useMemo(
    () => new Set(filtrees.map((a) => a.projet)).size,
    [filtrees],
  )

  // Les groupes ne tiennent pas sous un tri de colonne : AG Grid trierait les
  // lignes de synthèse avec les autres. On bascule alors en liste plate.
  const lignes = useMemo(
    () =>
      construireLignes(filtrees, groupesReplies, triActif ? 'flat' : vue),
    [filtrees, groupesReplies, triActif, vue],
  )

  const basculerGroupe = useCallback((cle: string) => {
    setGroupesReplies((precedents) => {
      const suivants = new Set(precedents)
      suivants.has(cle) ? suivants.delete(cle) : suivants.add(cle)

      return suivants
    })
  }, [])

  const trouver = useCallback(
    (id: number) => activites.find((a) => a.id === id) ?? null,
    [activites],
  )

  const detail = useMemo(
    () => (detailId === null ? null : trouver(detailId)),
    [detailId, trouver],
  )

  const contexteGrille = useMemo(
    () => ({
      vue,
      basculerGroupe,
      estGestionnaire,
      ouvrirDetail: (id: number) => setDetailId(id),
      archiver: (id: number) => actions.archiver([id]),
      restaurer: (id: number) => actions.restaurer([id]),
      supprimer: actions.supprimer,
    }),
    [vue, basculerGroupe, estGestionnaire, actions],
  )

  const auChangementDeSelection = useCallback(() => {
    const api = grille.current?.api

    if (!api) return

    setSelection(
      api
        .getSelectedRows()
        .filter((ligne): ligne is LigneGrille => Boolean(ligne))
        .filter((ligne) => ligne.typeLigne === 'activite')
        .map((ligne) => ligne.id),
    )
  }, [])

  /**
   * Un clic sur la ligne ouvre le détail, sauf sur une cellule modifiable ou
   * sur un bouton : sinon le tiroir s'ouvrirait à chaque tentative d'édition.
   */
  const auClicCellule = useCallback(
    (evenement: CellClickedEvent) => {
      const ligne = evenement.data as LigneGrille | undefined

      if (ligne?.typeLigne !== 'activite') return
      if (evenement.colDef.colId === 'actions') return
      if (evenement.column.isCellEditable(evenement.node)) return
      if ((evenement.event?.target as HTMLElement | null)?.closest('button'))
        return

      setDetailId(ligne.id)
    },
    [],
  )

  const termineesAffichees = useMemo(
    () =>
      filtres.archives
        ? []
        : filtrees.filter((a) => a.statut === 'Terminé').map((a) => a.id),
    [filtrees, filtres.archives],
  )

  const archiverTerminees = useCallback(async () => {
    const nombre = termineesAffichees.length

    if (nombre === 0) return

    const confirme = await confirmer({
      titre: `Archiver ${nombre} activité${nombre > 1 ? 's' : ''} terminée${
        nombre > 1 ? 's' : ''
      } ?`,
      texte:
        'Elles quittent la grille pour les archives, où elles restent consultables et restaurables.',
      confirmer: 'Archiver',
    })

    if (confirme) actions.archiver(termineesAffichees)
  }, [actions, termineesAffichees])

  const colonnes = useMemo(
    () =>
      construireColonnes({
        projets: requeteProjets.data ?? [],
        agents: requeteAgents.data ?? [],
        // Les archives sont en lecture seule (§7).
        lectureSeule: filtres.archives,
        vue: triActif ? 'flat' : vue,
      }),
    [requeteProjets.data, requeteAgents.data, filtres.archives, vue, triActif],
  )

  // Largeurs et colonnes masquées mémorisées dans le navigateur (§4.2).
  const auPret = useCallback((evenement: GridReadyEvent) => {
    const enregistrees = window.localStorage.getItem(CLE_COLONNES)

    if (enregistrees) {
      try {
        evenement.api.applyColumnState({
          state: JSON.parse(enregistrees) as ColumnState[],
          applyOrder: false,
        })
      } catch {
        window.localStorage.removeItem(CLE_COLONNES)
      }
    }
  }, [])

  const memoriserColonnes = useCallback(() => {
    const api = grille.current?.api

    if (!api) return

    window.localStorage.setItem(
      CLE_COLONNES,
      JSON.stringify(
        api.getColumnState().map(({ colId, width, hide }) => ({
          colId,
          width,
          hide,
        })),
      ),
    )
  }, [])

  const auTri = useCallback((evenement: SortChangedEvent) => {
    setTriActif(
      evenement.api
        .getColumnState()
        .some((c) => c.sort !== null && c.sort !== undefined),
    )
  }, [])

  const classeLigne = useCallback(({ data }: RowClassParams) => {
    const ligne = data as LigneGrille | undefined

    if (ligne?.typeLigne !== 'activite') return undefined
    if (ligne.archivee) return 'ligne-archivee'

    return statutAffiche(ligne) === 'En retard' ? 'ligne-en-retard' : undefined
  }, [])

  useEffect(() => {
    if (etat.statut !== 'erreur') return

    const minuterie = window.setTimeout(effacerErreur, 8000)

    return () => window.clearTimeout(minuterie)
  }, [etat, effacerErreur])

  const choisirStatut = (statut: StatutAffiche) =>
    modifier(
      'statuts',
      filtres.statuts.length === 1 && filtres.statuts[0] === statut
        ? []
        : [statut],
    )

  return (
    <>
      <div className="flex items-end gap-4 px-7 pt-2 pb-3">
        <div className="min-w-0">
          <h1 className="titre-serif m-0 text-[22px] leading-tight">{titre}</h1>
          <p className="mt-0.5 mb-0 text-xs text-[var(--color-encre-3)]">{sousTitre}</p>
        </div>

        <div className="ml-auto flex shrink-0 flex-wrap items-center gap-2.5">
          <Indicateur etat={etat} />

          {estGestionnaire && !filtres.archives && selection.length > 0 && (
            <Bouton onClick={() => actions.archiver(selection)}>
              Archiver la sélection ({selection.length})
            </Bouton>
          )}

          {estGestionnaire && filtres.archives && selection.length > 0 && (
            <Bouton onClick={() => actions.restaurer(selection)}>
              Restaurer la sélection ({selection.length})
            </Bouton>
          )}

          {estGestionnaire &&
            !filtres.archives &&
            termineesAffichees.length > 0 && (
              <Bouton onClick={() => void archiverTerminees()}>
                Archiver les terminées{' '}
                <b className="text-[var(--color-fait)]">
                  {termineesAffichees.length}
                </b>
              </Bouton>
            )}

          <Bouton onClick={() => setDialogueExport(true)}>Exporter</Bouton>

          {estGestionnaire && (
            <Bouton onClick={() => setDialogueProjets(true)}>
              Gérer les projets
            </Bouton>
          )}

          {estGestionnaire && !filtres.archives && (
            <Bouton principal onClick={() => setDialogueNouvelle(true)}>
              Nouvelle activité
            </Bouton>
          )}
        </div>
      </div>

      <CartesKpi
        compteurs={compteurs}
        avancementMoyen={avancementMoyen}
        nombreProjets={nombreProjets}
        nombreArchivees={nombreArchivees}
        statutsActifs={filtres.statuts}
        enRetardActif={filtres.enRetard}
        onChoisirStatut={choisirStatut}
        onBasculerRetard={() => modifier('enRetard', !filtres.enRetard)}
        onToutMontrer={reinitialiser}
      />

      <BarreFiltres
        filtres={filtres}
        modifier={modifier}
        reinitialiser={reinitialiser}
        nombreFiltresActifs={nombreFiltresActifs}
        projets={requeteProjets.data ?? []}
        agents={requeteAgents.data ?? []}
        vue={vue}
        onChangerVue={(v) => {
          setVue(v)
          setGroupesReplies(new Set())
        }}
      />

      {etat.statut === 'erreur' && (
        <div
          role="alert"
          className="mx-7 mb-2 flex items-start gap-3 rounded-[10px] border border-[#f3c9c5] bg-[var(--color-retard-bg)] px-3.5 py-2 text-[var(--color-retard)]"
        >
          <span className="flex-1">{etat.message}</span>
          <button type="button" onClick={effacerErreur} className="text-xs underline">
            Fermer
          </button>
        </div>
      )}

      {triActif && (
        <div className="mx-7 mb-2 rounded-[10px] bg-[#eef2f8] px-3.5 py-1.5 text-xs text-[var(--color-encre-2)]">
          Tri de colonne actif : les activités sont affichées à plat. Retirez le
          tri pour retrouver le regroupement.
        </div>
      )}

      <div className="flex min-h-[520px] flex-1 px-7 pb-4">
        <div className="flex flex-1 flex-col overflow-hidden rounded-[var(--radius-carte)] border border-[var(--color-ligne)] bg-[var(--color-surface)] shadow-[var(--shadow-carte)]">
          <div className="grille-plein-ecran min-h-0 flex-1">
            <AgGridReact
              ref={grille}
              {...optionsCommunes}
              context={contexteGrille}
              columnDefs={colonnes}
              rowData={lignes}
              getRowId={({ data }) => identifiantLigne(data as LigneGrille)}
              isFullWidthRow={({ rowNode }) =>
                estGroupe(rowNode.data as LigneGrille)
              }
              fullWidthCellRenderer={LigneSynthese}
              getRowHeight={({ node }) =>
                estGroupe(node.data as LigneGrille)
                  ? HAUTEUR_GROUPE
                  : HAUTEUR_LIGNE
              }
              getRowClass={classeLigne}
              onCellValueChanged={onCellValueChanged}
              onGridReady={auPret}
              onColumnResized={memoriserColonnes}
              onColumnVisible={memoriserColonnes}
              onSortChanged={auTri}
              onSelectionChanged={auChangementDeSelection}
              onCellClicked={auClicCellule}
              loading={requeteActivites.isLoading}
              overlayNoRowsTemplate={
                nombreFiltresActifs > 0
                  ? 'Aucune activité ne correspond à ces filtres'
                  : 'Aucune activité'
              }
            />
          </div>

          <div className="flex items-center gap-3.5 border-t border-[var(--color-ligne-2)] px-4 py-2.5 text-xs text-[var(--color-encre-3)]">
            <span>
              <b className="text-[var(--color-encre)]">{compteurs.total}</b>{' '}
              activité{compteurs.total > 1 ? 's' : ''} affichée
              {compteurs.total > 1 ? 's' : ''}
            </span>
            {selection.length > 0 && (
              <span>
                · <b className="text-[var(--color-encre)]">{selection.length}</b>{' '}
                sélectionnée{selection.length > 1 ? 's' : ''}
              </span>
            )}
            <span className="ml-auto">
              Cliquez une ligne pour ouvrir le détail et ses tâches ·
              double-cliquez une cellule pour la modifier
            </span>
          </div>
        </div>
      </div>

      <DialogueExport
        ouvert={dialogueExport}
        onFermer={() => setDialogueExport(false)}
        filtres={filtres}
        activites={activites}
        projets={requeteProjets.data ?? []}
        agents={requeteAgents.data ?? []}
      />

      <DialogueNouvelleActivite
        ouvert={dialogueNouvelle}
        onFermer={() => setDialogueNouvelle(false)}
        onCree={actions.rechargerApresCreation}
        projets={requeteProjets.data ?? []}
        agents={requeteAgents.data ?? []}
      />

      {dialogueProjets && (
        <DialogueProjets
          ouvert
          onFermer={() => setDialogueProjets(false)}
          projets={requeteProjets.data ?? []}
        />
      )}

      <TiroirActivite
        activite={detail}
        onFermer={() => setDetailId(null)}
        taches={taches}
      />
    </>
  )
}

function Bouton({
  children,
  onClick,
  principal = false,
}: {
  children: React.ReactNode
  onClick: () => void
  principal?: boolean
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      className={`inline-flex h-9 items-center gap-2 rounded-[10px] border px-3.5 text-[13px] font-medium transition ${
        principal
          ? 'border-[var(--color-marque)] bg-[var(--color-marque)] text-white shadow-[0_2px_8px_rgba(36,87,166,.25)] hover:bg-[var(--color-marque-2)]'
          : 'border-[var(--color-ligne)] bg-[var(--color-surface)] text-[var(--color-encre)] hover:border-[#cdd3cc] hover:bg-[#fbfcfa]'
      }`}
    >
      {children}
    </button>
  )
}

function Indicateur({
  etat,
}: {
  etat: ReturnType<typeof useEnregistrement>['etat']
}) {
  if (etat.statut === 'repos') return null

  const apparence = {
    enregistrement: 'text-[var(--color-encre-3)]',
    ok: 'text-[var(--color-fait)]',
    erreur: 'text-[var(--color-retard)]',
  }[etat.statut]

  const texte = {
    enregistrement: 'Enregistrement…',
    ok: 'Enregistré ✓',
    erreur: 'Erreur',
  }[etat.statut]

  return (
    <span
      aria-live="polite"
      className={`text-xs font-medium whitespace-nowrap ${apparence}`}
    >
      {texte}
    </span>
  )
}
