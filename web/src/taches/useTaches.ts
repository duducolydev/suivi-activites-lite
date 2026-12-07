import { useCallback } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import type { GridApi } from 'ag-grid-community'
import { ApiError, api } from '../api/client'
import type { Activite, ReponseActivites, Tache } from '../api/types'

/**
 * Écritures sur les tâches (§5).
 *
 * Chaque appel renvoie l'activité recalculée par le serveur : on remplace la
 * ligne de la grille avec, plutôt que de recalculer l'avancement côté client.
 */
export function useTaches(
  archives: boolean,
  grille: () => GridApi | undefined,
  signalerErreur: (message: string) => void,
  signalerSucces: () => void,
) {
  const queryClient = useQueryClient()

  const appliquer = useCallback(
    (activite: Activite) => {
      const api = grille()

      api?.applyTransaction({
        update: [{ ...activite, typeLigne: 'activite' }],
      })
      // Le total de tâches reste identique quand on coche une tâche : AG Grid
      // ne détecte donc pas le changement de valeur de cette colonne seul.
      api?.refreshCells({ columns: ['nbTaches'], force: true })

      queryClient.setQueryData<ReponseActivites>(
        ['activites', archives],
        (precedent) =>
          precedent
            ? {
                ...precedent,
                activites: precedent.activites.map((a) =>
                  a.id === activite.id ? activite : a,
                ),
              }
            : precedent,
      )

      // Une lecture de la grille lancée avant la mutation peut encore arriver
      // et remplacer le cache par son ancien résultat. Revalider après l'écriture
      // garantit que le tiroir finit toujours sur l'état serveur.
      void queryClient.invalidateQueries({
        queryKey: ['activites', archives],
      })

      // Toucher aux tâches change l'avancement, donc écrit au journal : le
      // bloc « Activité récente » du tiroir doit le refléter.
      void queryClient.invalidateQueries({
        queryKey: ['journal', activite.id],
      })

      signalerSucces()
    },
    [archives, grille, queryClient, signalerSucces],
  )

  const executer = useCallback(
    async (action: () => Promise<{ activite: Activite }>) => {
      try {
        appliquer((await action()).activite)
      } catch (cause) {
        signalerErreur(
          cause instanceof ApiError
            ? cause.message
            : 'Enregistrement impossible. Vérifiez votre connexion.',
        )
      }
    },
    [appliquer, signalerErreur],
  )

  return {
    ajouter: useCallback(
      (activite: Activite, intitule: string) =>
        void executer(() => api.ajouterTache(activite.id, { intitule })),
      [executer],
    ),

    basculerFait: useCallback(
      (tache: Tache, fait: boolean) =>
        void executer(() => api.modifierTache(tache.id, { fait })),
      [executer],
    ),

    renommer: useCallback(
      (tache: Tache, intitule: string) =>
        void executer(() => api.modifierTache(tache.id, { intitule })),
      [executer],
    ),

    changerEcheance: useCallback(
      (tache: Tache, echeance: string | null) =>
        void executer(() => api.modifierTache(tache.id, { echeance })),
      [executer],
    ),

    changerAssigne: useCallback(
      (tache: Tache, assigneId: number | null) =>
        void executer(() => api.modifierTache(tache.id, { assigneId })),
      [executer],
    ),

    supprimer: useCallback(
      (tache: Tache) => void executer(() => api.supprimerTache(tache.id)),
      [executer],
    ),

  }
}
