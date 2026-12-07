import { useCallback, useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import type { CellValueChangedEvent } from 'ag-grid-community'
import { ApiError, api } from '../api/client'
import type {
  Activite,
  AgentResume,
  ChampActivite,
  LigneActivite,
  Projet,
  ReponseActivites,
} from '../api/types'
import { CHAMPS_MODIFIABLES } from '../api/types'

export type EtatEnregistrement =
  | { statut: 'repos' }
  | { statut: 'enregistrement' }
  | { statut: 'ok' }
  | { statut: 'erreur'; message: string }

const CHAMPS = new Set<string>(CHAMPS_MODIFIABLES)

/**
 * AG Grid compare les valeurs par référence : sans cela, ouvrir puis refermer
 * l'éditeur d'agents sans rien changer déclencherait un PATCH inutile.
 */
function memeListeAgents(
  gauche: AgentResume[],
  droite: AgentResume[] | null,
): boolean {
  const avant = (droite ?? []).map((a) => a.id).sort()
  const apres = gauche.map((a) => a.id).sort()

  return (
    avant.length === apres.length && avant.every((id, rang) => id === apres[rang])
  )
}

/**
 * Enregistrement automatique d'une cellule (§4.2).
 *
 * Un PATCH par champ modifié. En cas d'échec, la valeur précédente est
 * restaurée dans la grille et le message du serveur est affiché : l'utilisateur
 * ne reste jamais devant une valeur qui n'est pas en base.
 */
export function useEnregistrement(archives: boolean, projets: Projet[]) {
  const queryClient = useQueryClient()
  const [etat, setEtat] = useState<EtatEnregistrement>({ statut: 'repos' })

  // Garde-fou : restaurer la valeur déclenche à nouveau onCellValueChanged.
  const restaurations = useRef(new Set<string>())
  const minuterie = useRef<number | undefined>(undefined)

  const signaler = useCallback((nouvel: EtatEnregistrement) => {
    setEtat(nouvel)
    window.clearTimeout(minuterie.current)

    if (nouvel.statut === 'ok') {
      minuterie.current = window.setTimeout(
        () => setEtat({ statut: 'repos' }),
        2000,
      )
    }
  }, [])

  const onCellValueChanged = useCallback(
    async (evenement: CellValueChangedEvent) => {
      const colonne = evenement.colDef.field

      if (!colonne) return

      // La cellule Projet affiche un nom ; l'API attend un identifiant.
      const champ: ChampActivite | undefined =
        colonne === 'projet'
          ? 'projetId'
          : CHAMPS.has(colonne)
            ? (colonne as ChampActivite)
            : undefined

      if (!champ) return

      const ligne = evenement.data as LigneActivite
      const cle = `${ligne.id}:${colonne}`

      if (restaurations.current.has(cle)) {
        restaurations.current.delete(cle)

        return
      }

      // AG Grid normalise une cellule vidée en chaîne vide ; l'API attend null.
      let valeur: unknown = evenement.newValue === '' ? null : evenement.newValue

      if (valeur === evenement.oldValue) return

      if (champ === 'projetId') {
        const projet = projets.find((p) => p.nom === valeur)

        if (!projet) {
          restaurations.current.add(cle)
          evenement.node.setDataValue(colonne, evenement.oldValue)
          signaler({ statut: 'erreur', message: 'Projet inconnu.' })

          return
        }

        valeur = projet.id
      }

      // L'éditeur d'agents manipule des AgentResume ; l'API attend des
      // identifiants.
      if (champ === 'responsables' || champ === 'appuis') {
        const liste = (valeur ?? []) as AgentResume[]

        if (memeListeAgents(liste, evenement.oldValue as AgentResume[] | null)) {
          return
        }

        valeur = liste.map((agent) => agent.id)
      }

      signaler({ statut: 'enregistrement' })

      try {
        const aJour = await api.modifierActivite(ligne.id, champ, valeur)

        // La réponse porte l'activité recalculée : avancement, retard,
        // « Mis à jour », et les droits si le projet a changé.
        evenement.node.updateData({
          ...aJour,
          typeLigne: 'activite',
        } satisfies LigneActivite)

        queryClient.setQueryData<ReponseActivites>(
          ['activites', archives],
          (precedent) =>
            precedent
              ? {
                  ...precedent,
                  activites: precedent.activites.map((a: Activite) =>
                    a.id === aJour.id ? aJour : a,
                  ),
                }
              : precedent,
        )

        void queryClient.invalidateQueries({
          queryKey: ['activites', archives],
        })

        // Chaque champ modifié laisse une ligne de journal (§8) : le tiroir,
        // s'il est ouvert sur cette activité, doit la montrer.
        void queryClient.invalidateQueries({ queryKey: ['journal', aJour.id] })

        signaler({ statut: 'ok' })
      } catch (cause) {
        restaurations.current.add(cle)
        evenement.node.setDataValue(colonne, evenement.oldValue)

        signaler({
          statut: 'erreur',
          message:
            cause instanceof ApiError
              ? cause.message
              : 'Enregistrement impossible. Vérifiez votre connexion.',
        })
      }
    },
    [archives, projets, queryClient, signaler],
  )

  const effacerErreur = useCallback(() => setEtat({ statut: 'repos' }), [])

  // Partagés avec les écritures de tâches, pour un seul indicateur à l'écran.
  const signalerErreur = useCallback(
    (message: string) => signaler({ statut: 'erreur', message }),
    [signaler],
  )
  const signalerOk = useCallback(() => signaler({ statut: 'ok' }), [signaler])

  return {
    etat,
    onCellValueChanged,
    effacerErreur,
    signalerErreur,
    signalerOk,
  }
}
