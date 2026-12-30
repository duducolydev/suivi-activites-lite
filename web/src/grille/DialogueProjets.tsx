import { useEffect, useState, type FormEvent } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ApiError, api } from '../api/client'
import type { Projet } from '../api/types'
import { confirmer } from '../composants/alertes'

interface Props {
  ouvert: boolean
  onFermer: () => void
  projets: Projet[]
}

export function DialogueProjets({ ouvert, onFermer, projets }: Props) {
  const queryClient = useQueryClient()
  const [nouveauNom, setNouveauNom] = useState('')
  const [nomsModifies, setNomsModifies] = useState<Record<number, string>>({})
  const [envoi, setEnvoi] = useState(false)
  const [erreur, setErreur] = useState<string | null>(null)

  useEffect(() => {
    if (!ouvert) return

    const auClavier = (evenement: globalThis.KeyboardEvent) => {
      if (evenement.key === 'Escape') onFermer()
    }

    document.addEventListener('keydown', auClavier)

    return () => document.removeEventListener('keydown', auClavier)
  }, [ouvert, onFermer])

  if (!ouvert) return null

  async function executer(action: () => Promise<unknown>) {
    setEnvoi(true)
    setErreur(null)

    try {
      await action()
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['projets'] }),
        queryClient.invalidateQueries({ queryKey: ['activites'] }),
      ])
    } catch (cause) {
      setErreur(
        cause instanceof ApiError ? cause.message : 'Opération impossible.',
      )
    } finally {
      setEnvoi(false)
    }
  }

  async function creer(evenement: FormEvent) {
    evenement.preventDefault()
    const nom = nouveauNom.trim()

    if (!nom) {
      setErreur('Le nom du projet est obligatoire.')

      return
    }

    await executer(async () => {
      await api.creerProjet(nom)
      setNouveauNom('')
    })
  }

  async function modifier(projet: Projet) {
    const nom = (nomsModifies[projet.id] ?? projet.nom).trim()

    if (!nom || nom === projet.nom) return

    await executer(async () => {
      await api.modifierProjet(projet.id, nom)
      setNomsModifies((precedents) => {
        const suivants = { ...precedents }
        delete suivants[projet.id]

        return suivants
      })
    })
  }

  async function supprimer(projet: Projet) {
    const confirme = await confirmer({
      titre: `Supprimer le projet « ${projet.nom} » ?`,
      texte:
        'La suppression est définitive. Un projet rattaché à des activités ne pourra pas être supprimé.',
      confirmer: 'Supprimer',
      destructif: true,
    })

    if (confirme) {
      await executer(() => api.supprimerProjet(projet.id))
    }
  }

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="titre-projets"
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) onFermer()
      }}
    >
      <section className="w-full max-w-xl rounded-lg bg-white shadow-xl">
        <header className="border-b border-slate-200 px-5 py-3">
          <h2 id="titre-projets" className="text-base font-semibold text-slate-900">
            Gérer les projets
          </h2>
        </header>

        <form onSubmit={creer} className="flex gap-2 border-b border-slate-200 p-4">
          <input
            value={nouveauNom}
            onChange={(e) => setNouveauNom(e.target.value)}
            aria-label="Nom du nouveau projet"
            placeholder="Nom du nouveau projet"
            maxLength={255}
            className="min-w-0 flex-1 rounded-md border border-slate-300 px-3 py-1.5 text-sm outline-none focus:border-slate-500"
          />
          <button
            type="submit"
            disabled={envoi}
            className="rounded-md bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
          >
            Créer
          </button>
        </form>

        <div className="max-h-80 overflow-y-auto p-4">
          {projets.length === 0 ? (
            <p className="text-sm text-slate-500">Aucun projet.</p>
          ) : (
            <ul className="space-y-2">
              {projets.map((projet) => (
                <li
                  key={projet.id}
                  className="flex items-center gap-2 rounded-md border border-slate-200 p-2"
                >
                  <input
                    value={nomsModifies[projet.id] ?? projet.nom}
                    onChange={(e) =>
                      setNomsModifies((precedents) => ({
                        ...precedents,
                        [projet.id]: e.target.value,
                      }))
                    }
                    aria-label={`Nom du projet ${projet.nom}`}
                    maxLength={255}
                    className="min-w-0 flex-1 rounded border border-slate-300 px-2 py-1.5 text-sm outline-none focus:border-slate-500"
                  />
                  <button
                    type="button"
                    disabled={
                      envoi ||
                      (nomsModifies[projet.id] ?? projet.nom).trim() ===
                        projet.nom
                    }
                    onClick={() => void modifier(projet)}
                    className="rounded border border-slate-300 px-2 py-1.5 text-xs text-slate-700 hover:bg-slate-50 disabled:opacity-40"
                  >
                    Enregistrer
                  </button>
                  <button
                    type="button"
                    disabled={envoi}
                    onClick={() => void supprimer(projet)}
                    className="rounded border border-red-200 px-2 py-1.5 text-xs text-red-700 hover:bg-red-50 disabled:opacity-40"
                  >
                    Supprimer
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>

        {erreur && (
          <p role="alert" className="mx-4 mb-3 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">
            {erreur}
          </p>
        )}

        <footer className="flex justify-end border-t border-slate-200 px-5 py-3">
          <button
            type="button"
            onClick={onFermer}
            className="rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50"
          >
            Fermer
          </button>
        </footer>
      </section>
    </div>
  )
}
