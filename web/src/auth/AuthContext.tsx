import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from 'react'
import { ApiError, api } from '../api/client'
import { alerterErreur, confirmer } from '../composants/alertes'
import type { Utilisateur } from '../api/types'

interface ContexteAuth {
  utilisateur: Utilisateur | null
  chargement: boolean
  connexion: (email: string, motDePasse: string) => Promise<void>
  deconnexion: () => Promise<void>
  changerMotDePasse: (actuel: string, nouveau: string) => Promise<void>
}

const Contexte = createContext<ContexteAuth | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [utilisateur, setUtilisateur] = useState<Utilisateur | null>(null)
  const [chargement, setChargement] = useState(true)

  // Au chargement, on demande à l'API qui est connecté : le cookie de session
  // survit au rafraîchissement de la page.
  useEffect(() => {
    let annule = false

    api
      .moi()
      .then((moi) => {
        if (!annule) setUtilisateur(moi)
      })
      .catch((erreur: unknown) => {
        // 401 attendu quand personne n'est connecté : ce n'est pas une panne.
        if (!(erreur instanceof ApiError) || erreur.statut !== 401) {
          console.error(erreur)
        }
      })
      .finally(() => {
        if (!annule) setChargement(false)
      })

    return () => {
      annule = true
    }
  }, [])

  const connexion = useCallback(async (email: string, motDePasse: string) => {
    setUtilisateur(await api.connexion(email, motDePasse))
  }, [])

  const deconnexion = useCallback(async () => {
    const confirme = await confirmer({
      titre: 'Se déconnecter ?',
      texte: 'Votre session sera fermée.',
      confirmer: 'Se déconnecter',
    })

    if (!confirme) return

    try {
      await api.deconnexion()
      setUtilisateur(null)
    } catch (cause) {
      await alerterErreur(
        'Déconnexion impossible',
        cause instanceof ApiError ? cause.message : undefined,
      )
    }
  }, [])

  const changerMotDePasse = useCallback(
    async (actuel: string, nouveau: string) => {
      setUtilisateur(await api.changerMotDePasse(actuel, nouveau))
    },
    [],
  )

  const valeur = useMemo(
    () => ({
      utilisateur,
      chargement,
      connexion,
      deconnexion,
      changerMotDePasse,
    }),
    [utilisateur, chargement, connexion, deconnexion, changerMotDePasse],
  )

  return <Contexte.Provider value={valeur}>{children}</Contexte.Provider>
}

export function useAuth(): ContexteAuth {
  const contexte = useContext(Contexte)

  if (!contexte) {
    throw new Error("useAuth doit être utilisé à l'intérieur d'un AuthProvider.")
  }

  return contexte
}
