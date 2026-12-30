import { useCallback, useMemo } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ApiError, api } from '../api/client'
import { confirmer } from '../composants/alertes'

/**
 * Archivage, restauration et création, réservés au gestionnaire (§7 et §4.3).
 *
 * Toutes ces opérations changent la composition de la grille : plutôt que de
 * bricoler les lignes une à une, on invalide la requête et on laisse TanStack
 * Query recharger.
 */
export function useActionsGestionnaire(
  archives: boolean,
  signalerErreur: (message: string) => void,
  signalerOk: () => void,
) {
  const queryClient = useQueryClient()

  const recharger = useCallback(() => {
    void queryClient.invalidateQueries({ queryKey: ['activites'] })
    void queryClient.invalidateQueries({ queryKey: ['projets'] })
  }, [queryClient])

  const executer = useCallback(
    async (action: () => Promise<unknown>) => {
      try {
        await action()
        recharger()
        signalerOk()
      } catch (cause) {
        signalerErreur(
          cause instanceof ApiError ? cause.message : 'Opération impossible.',
        )
      }
    },
    [recharger, signalerErreur, signalerOk],
  )

  const archiver = useCallback(
    (ids: number[]) => {
      if (ids.length === 0) return

      void executer(() => api.archiver(ids))
    },
    [executer],
  )

  const restaurer = useCallback(
    (ids: number[]) => {
      if (ids.length === 0) return

      void executer(() => api.restaurer(ids))
    },
    [executer],
  )

  const supprimer = useCallback(
    async (id: number, intitule: string) => {
      const confirme = await confirmer({
        titre: 'Supprimer cette activité ?',
        texte: `« ${intitule} » sera retirée de la grille. Cette action est irréversible depuis l’application.`,
        confirmer: 'Supprimer',
        destructif: true,
      })

      if (confirme) {
        await executer(() => api.supprimerActivite(id))
      }
    },
    [executer],
  )

  const rechargerApresCreation = useCallback(() => {
    recharger()
    signalerOk()
  }, [recharger, signalerOk])

  // Objet stable : il alimente le `context` d'AG Grid, qu'on ne veut pas voir
  // changer à chaque rendu.
  return useMemo(
    () => ({ archiver, restaurer, supprimer, rechargerApresCreation, archives }),
    [archiver, restaurer, supprimer, rechargerApresCreation, archives],
  )
}
