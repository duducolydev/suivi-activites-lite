import { useState, type FormEvent } from 'react'
import { ApiError } from '../api/client'
import { useAuth } from '../auth/AuthContext'

const LONGUEUR_MINIMALE = 10

/**
 * Imposé à la première connexion : le compte est créé avec un mot de passe
 * provisoire (§3). Tant qu'il n'est pas changé, l'API refuse tout le reste.
 */
export function ChangePasswordPage() {
  const { utilisateur, changerMotDePasse, deconnexion } = useAuth()
  const [actuel, setActuel] = useState('')
  const [nouveau, setNouveau] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [erreur, setErreur] = useState<string | null>(null)
  const [envoi, setEnvoi] = useState(false)

  const tropCourt = nouveau.length > 0 && nouveau.length < LONGUEUR_MINIMALE
  const discordant = confirmation.length > 0 && nouveau !== confirmation

  async function soumettre(evenement: FormEvent) {
    evenement.preventDefault()

    if (nouveau !== confirmation) {
      setErreur('Les deux nouveaux mots de passe ne correspondent pas.')
      return
    }

    setErreur(null)
    setEnvoi(true)

    try {
      await changerMotDePasse(actuel, nouveau)
    } catch (cause) {
      setErreur(
        cause instanceof ApiError
          ? cause.message
          : 'Changement impossible. Réessayez.',
      )
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <div className="flex min-h-full items-center justify-center p-6">
      <form
        onSubmit={soumettre}
        className="w-full max-w-sm rounded-lg border border-slate-200 bg-white p-8 shadow-sm"
      >
        <h1 className="text-lg font-semibold text-slate-900">
          Choisissez votre mot de passe
        </h1>
        <p className="mt-1 text-sm text-slate-500">
          {utilisateur?.nomComplet} — votre mot de passe actuel est provisoire.
        </p>

        <label className="mt-6 block text-sm font-medium text-slate-700">
          Mot de passe provisoire
          <input
            type="password"
            value={actuel}
            onChange={(e) => setActuel(e.target.value)}
            required
            autoComplete="current-password"
            autoFocus
            className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm outline-none focus:border-slate-500 focus:ring-1 focus:ring-slate-500"
          />
        </label>

        <label className="mt-4 block text-sm font-medium text-slate-700">
          Nouveau mot de passe
          <input
            type="password"
            value={nouveau}
            onChange={(e) => setNouveau(e.target.value)}
            required
            minLength={LONGUEUR_MINIMALE}
            autoComplete="new-password"
            className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm outline-none focus:border-slate-500 focus:ring-1 focus:ring-slate-500"
          />
        </label>
        <p className="mt-1 text-xs text-slate-500">
          {LONGUEUR_MINIMALE} caractères minimum.
        </p>

        <label className="mt-4 block text-sm font-medium text-slate-700">
          Confirmez le nouveau mot de passe
          <input
            type="password"
            value={confirmation}
            onChange={(e) => setConfirmation(e.target.value)}
            required
            autoComplete="new-password"
            className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm outline-none focus:border-slate-500 focus:ring-1 focus:ring-slate-500"
          />
        </label>

        {(erreur !== null || tropCourt || discordant) && (
          <p
            role="alert"
            className="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700"
          >
            {erreur ??
              (tropCourt
                ? `Le nouveau mot de passe doit faire au moins ${LONGUEUR_MINIMALE} caractères.`
                : 'Les deux nouveaux mots de passe ne correspondent pas.')}
          </p>
        )}

        <button
          type="submit"
          disabled={envoi || tropCourt || discordant}
          className="mt-6 w-full rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
        >
          {envoi ? 'Enregistrement…' : 'Enregistrer'}
        </button>

        <button
          type="button"
          onClick={() => void deconnexion()}
          className="mt-3 w-full rounded-md px-4 py-2 text-sm text-slate-600 hover:bg-slate-100"
        >
          Se déconnecter
        </button>
      </form>
    </div>
  )
}
