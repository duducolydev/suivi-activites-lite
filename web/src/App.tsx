import { useEffect, useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { statutAffiche } from './api/types'
import { api } from './api/client'
import { useAuth } from './auth/AuthContext'
import { Coquille, type Ecran } from './composants/Coquille'
import { useFiltres } from './filtres/useFiltres'
import { ActivitiesPage } from './pages/ActivitiesPage'
import { AgentsPage } from './pages/AgentsPage'
import { ChangePasswordPage } from './pages/ChangePasswordPage'
import { LoginPage } from './pages/LoginPage'

export default function App() {
  const { utilisateur, chargement } = useAuth()

  if (chargement) {
    return (
      <div className="flex min-h-full items-center justify-center text-[var(--color-encre-3)]">
        Chargement…
      </div>
    )
  }

  if (!utilisateur) return <LoginPage />

  // Le mot de passe provisoire doit être changé avant tout le reste : l'API
  // refuse de toute façon les autres routes (§3).
  if (utilisateur.mustChangePassword) return <ChangePasswordPage />

  return <Application />
}

/**
 * Les filtres vivent ici, au-dessus de la coquille : la barre latérale les
 * pilote (« En retard », « Archives » sont des vues filtrées de la même
 * grille) et la recherche de l'en-tête les alimente.
 */
function Application() {
  const { utilisateur } = useAuth()
  const estGestionnaire = utilisateur?.estGestionnaire ?? false
  const { filtres, modifier, reinitialiser, nombreFiltresActifs } =
    useFiltres(estGestionnaire)

  const [ecran, setEcran] = useState<Ecran>(() =>
    filtres.archives ? 'archives' : filtres.enRetard ? 'retards' : 'grille',
  )

  const requeteActivites = useQuery({
    queryKey: ['activites', filtres.archives],
    queryFn: () => api.activites(filtres.archives),
  })

  const requeteAgents = useQuery({
    queryKey: ['agents'],
    queryFn: () => api.agents(),
    staleTime: 5 * 60_000,
  })

  const compteurs = useMemo(() => {
    const activites = requeteActivites.data?.activites ?? []

    return {
      actives: requeteActivites.data?.compteurs.actives ?? 0,
      enRetard: activites.filter((a) => statutAffiche(a) === 'En retard').length,
      archivees: requeteActivites.data?.compteurs.archivees ?? 0,
      agents: requeteAgents.data?.length ?? 0,
    }
  }, [requeteActivites.data, requeteAgents.data])

  // Raccourci Ctrl+K vers la recherche, comme l'annonce l'en-tête.
  useEffect(() => {
    const auClavier = (evenement: KeyboardEvent) => {
      if ((evenement.ctrlKey || evenement.metaKey) && evenement.key === 'k') {
        evenement.preventDefault()
        document.getElementById('recherche-globale')?.focus()
      }
    }

    document.addEventListener('keydown', auClavier)

    return () => document.removeEventListener('keydown', auClavier)
  }, [])

  function naviguer(suivant: Ecran) {
    setEcran(suivant)

    // Les trois premières entrées sont la même grille, filtrée autrement.
    if (suivant === 'grille') {
      modifier('archives', false)
      modifier('enRetard', false)
    }

    if (suivant === 'retards') {
      modifier('archives', false)
      modifier('enRetard', true)
    }

    if (suivant === 'archives') {
      modifier('archives', true)
      modifier('enRetard', false)
    }
  }

  const titres: Record<Ecran, { titre: string; sousTitre: string; fil: string }> =
    {
      grille: {
        titre: 'Suivi des activités',
        sousTitre: 'Division Informatique — DSID / ANSD',
        fil: 'Activités',
      },
      retards: {
        titre: 'Activités en retard',
        sousTitre: 'Échéance dépassée et statut différent de « Terminé »',
        fil: 'En retard',
      },
      archives: {
        titre: 'Archives',
        sousTitre: 'Lecture seule — restaurez une activité pour la modifier',
        fil: 'Archives',
      },
      agents: {
        titre: 'Agents & comptes',
        sousTitre: 'Création, rôles et mots de passe',
        fil: 'Agents',
      },
    }

  return (
    <Coquille
      ecran={ecran}
      onNaviguer={naviguer}
      compteurs={compteurs}
      fil={titres[ecran].fil}
      recherche={
        ecran === 'agents'
          ? undefined
          : {
              valeur: filtres.recherche,
              onChange: (valeur) => modifier('recherche', valeur),
            }
      }
    >
      {ecran === 'agents' && estGestionnaire ? (
        <AgentsPage />
      ) : (
        <ActivitiesPage
          filtres={filtres}
          modifier={modifier}
          reinitialiser={reinitialiser}
          nombreFiltresActifs={nombreFiltresActifs}
          titre={titres[ecran].titre}
          sousTitre={titres[ecran].sousTitre}
        />
      )}
    </Coquille>
  )
}
