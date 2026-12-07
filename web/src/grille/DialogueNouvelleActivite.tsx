import { useEffect, useState, type FormEvent } from 'react'
import { ApiError, api } from '../api/client'
import type { Activite, Agent, Projet } from '../api/types'

interface Props {
  ouvert: boolean
  onFermer: () => void
  onCree: (activite: Activite) => void
  projets: Projet[]
  agents: Agent[]
}

/** « + Activité » de la barre d'outils, réservé au gestionnaire (§4.3). */
export function DialogueNouvelleActivite({
  ouvert,
  onFermer,
  onCree,
  projets,
  agents,
}: Props) {
  const [projet, setProjet] = useState('')
  const [intitule, setIntitule] = useState('')
  const [echeance, setEcheance] = useState('')
  const [responsables, setResponsables] = useState<number[]>([])
  const [erreur, setErreur] = useState<string | null>(null)
  const [envoi, setEnvoi] = useState(false)

  useEffect(() => {
    if (!ouvert) return

    setProjet('')
    setIntitule('')
    setEcheance('')
    setResponsables([])
    setErreur(null)

    const auClavier = (evenement: KeyboardEvent) => {
      if (evenement.key === 'Escape') onFermer()
    }

    document.addEventListener('keydown', auClavier)

    return () => document.removeEventListener('keydown', auClavier)
  }, [ouvert, onFermer])

  if (!ouvert) return null

  async function soumettre(evenement: FormEvent) {
    evenement.preventDefault()
    setEnvoi(true)
    setErreur(null)

    try {
      const activite = await api.creerActivite({
        projet: projet.trim(),
        intitule: intitule.trim(),
        echeance: echeance || null,
        responsables,
      })

      onCree(activite)
      onFermer()
    } catch (cause) {
      setErreur(
        cause instanceof ApiError ? cause.message : 'Création impossible.',
      )
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="titre-nouvelle"
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) onFermer()
      }}
    >
      <form
        onSubmit={soumettre}
        className="w-full max-w-lg rounded-lg bg-white shadow-xl"
      >
        <header className="border-b border-slate-200 px-5 py-3">
          <h2 id="titre-nouvelle" className="text-base font-semibold text-slate-900">
            Nouvelle activité
          </h2>
          <p className="text-xs text-slate-500">
            Elle démarre au statut « Non démarré ». Le reste se complète
            directement dans la grille.
          </p>
        </header>

        <div className="space-y-3 px-5 py-4">
          <label className="block text-sm font-medium text-slate-700">
            Projet <span className="text-red-600">*</span>
            <input
              list="liste-projets"
              value={projet}
              onChange={(e) => setProjet(e.target.value)}
              required
              autoFocus
              placeholder="Choisir ou saisir un nouveau projet"
              className="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm outline-none focus:border-slate-500"
            />
            <datalist id="liste-projets">
              {projets.map((p) => (
                <option key={p.id} value={p.nom} />
              ))}
            </datalist>
            <span className="text-xs text-slate-500">
              Un projet inconnu sera créé.
            </span>
          </label>

          <label className="block text-sm font-medium text-slate-700">
            Activité <span className="text-red-600">*</span>
            <textarea
              value={intitule}
              onChange={(e) => setIntitule(e.target.value)}
              required
              rows={3}
              className="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm outline-none focus:border-slate-500"
            />
          </label>

          <label className="block text-sm font-medium text-slate-700">
            Échéance
            <input
              type="date"
              value={echeance}
              onChange={(e) => setEcheance(e.target.value)}
              className="mt-1 block rounded-md border border-slate-300 px-3 py-1.5 text-sm outline-none focus:border-slate-500"
            />
          </label>

          <fieldset>
            <legend className="text-sm font-medium text-slate-700">
              Responsables
            </legend>
            <div className="mt-1 max-h-40 overflow-auto rounded-md border border-slate-300 p-1">
              {agents.map((agent) => (
                <label
                  key={agent.id}
                  className="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm hover:bg-slate-50"
                >
                  <input
                    type="checkbox"
                    checked={responsables.includes(agent.id)}
                    onChange={(e) =>
                      setResponsables((precedents) =>
                        e.target.checked
                          ? [...precedents, agent.id]
                          : precedents.filter((id) => id !== agent.id),
                      )
                    }
                    className="size-3.5 accent-slate-800"
                  />
                  <span className="truncate">{agent.nomComplet}</span>
                </label>
              ))}
            </div>
          </fieldset>

          {erreur && (
            <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">
              {erreur}
            </p>
          )}
        </div>

        <footer className="flex justify-end gap-2 border-t border-slate-200 px-5 py-3">
          <button
            type="button"
            onClick={onFermer}
            className="rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50"
          >
            Annuler
          </button>
          <button
            type="submit"
            disabled={envoi}
            className="rounded-md bg-slate-900 px-4 py-1.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
          >
            {envoi ? 'Création…' : 'Créer'}
          </button>
        </footer>
      </form>
    </div>
  )
}
