import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../api/client'
import type { Activite } from '../api/types'

interface Props {
  activite: Activite | null
  onFermer: () => void
}

const FORMAT = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'short',
  timeStyle: 'short',
})

/** Historique d'une activité (§8). */
export function DialogueHistorique({ activite, onFermer }: Props) {
  useEffect(() => {
    if (!activite) return

    const auClavier = (evenement: KeyboardEvent) => {
      if (evenement.key === 'Escape') onFermer()
    }

    document.addEventListener('keydown', auClavier)

    return () => document.removeEventListener('keydown', auClavier)
  }, [activite, onFermer])

  const requete = useQuery({
    queryKey: ['journal', activite?.id],
    queryFn: () => api.journal(activite?.id ?? 0),
    enabled: activite !== null,
    staleTime: 0,
  })

  if (!activite) return null

  const lignes = requete.data ?? []

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="titre-historique"
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) onFermer()
      }}
    >
      <div className="flex max-h-full w-full max-w-3xl flex-col rounded-lg bg-white shadow-xl">
        <header className="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-3">
          <div className="min-w-0">
            <h2 id="titre-historique" className="text-base font-semibold text-slate-900">
              Historique
            </h2>
            <p className="truncate text-xs text-slate-500">
              {activite.projet} — {activite.intitule}
            </p>
          </div>
          <button
            type="button"
            onClick={onFermer}
            aria-label="Fermer"
            className="rounded px-2 py-1 text-slate-400 hover:bg-slate-100"
          >
            ✕
          </button>
        </header>

        <div className="min-h-0 flex-1 overflow-auto px-5 py-3">
          {requete.isLoading && (
            <p className="py-6 text-center text-sm text-slate-500">Chargement…</p>
          )}

          {!requete.isLoading && lignes.length === 0 && (
            <p className="py-6 text-center text-sm text-slate-500">
              Aucune modification enregistrée depuis l'import.
            </p>
          )}

          {lignes.length > 0 && (
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-slate-200 text-left text-xs tracking-wide text-slate-500 uppercase">
                  <th className="py-1.5 pr-3 font-medium">Quand</th>
                  <th className="py-1.5 pr-3 font-medium">Qui</th>
                  <th className="py-1.5 pr-3 font-medium">Champ</th>
                  <th className="py-1.5 pr-3 font-medium">Avant</th>
                  <th className="py-1.5 font-medium">Après</th>
                </tr>
              </thead>
              <tbody>
                {lignes.map((ligne) => (
                  <tr key={ligne.id} className="border-b border-slate-100 align-top">
                    <td className="py-1.5 pr-3 whitespace-nowrap text-slate-500 tabular-nums">
                      {FORMAT.format(new Date(ligne.le))}
                    </td>
                    <td className="py-1.5 pr-3 whitespace-nowrap text-slate-700">
                      {ligne.par ?? (
                        <span className="text-slate-400" title="Import ou commande console">
                          système
                        </span>
                      )}
                    </td>
                    <td className="py-1.5 pr-3 font-medium whitespace-nowrap text-slate-800">
                      {ligne.champ}
                    </td>
                    <td className="py-1.5 pr-3 text-slate-500 line-through">
                      {ligne.ancienneValeur ?? '—'}
                    </td>
                    <td className="py-1.5 text-slate-900">
                      {ligne.nouvelleValeur ?? '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      </div>
    </div>
  )
}
