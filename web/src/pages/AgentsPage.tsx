import { useEffect, useMemo, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, api } from '../api/client'
import {
  afficherMotDePasse,
  alerterErreur,
  confirmer,
  confirmerOuDevier,
  echapper,
  informer,
} from '../composants/alertes'
import type { Agent, RoleUtilisateur } from '../api/types'

interface Brouillon {
  nom: string
  prenom: string
  email: string
  fonction: string
  matricule: string
  role: RoleUtilisateur
}

const BROUILLON_VIDE: Brouillon = {
  nom: '',
  prenom: '',
  email: '',
  fonction: '',
  matricule: '',
  role: 'agent',
}

/**
 * Écran secondaire de gestion des comptes (§9).
 *
 * On ne supprime jamais un compte : on le désactive, et ses activités comme
 * son historique restent en place.
 */
export function AgentsPage() {
  const queryClient = useQueryClient()
  const [recherche, setRecherche] = useState('')
  const [formulaireOuvert, setFormulaireOuvert] = useState(false)
  const [brouillon, setBrouillon] = useState<Brouillon>(BROUILLON_VIDE)
  const [erreur, setErreur] = useState<string | null>(null)

  const requete = useQuery({
    queryKey: ['agents', 'tous'],
    queryFn: () => api.agents(true),
  })

  const rafraichir = () => {
    void queryClient.invalidateQueries({ queryKey: ['agents'] })
  }

  const signaler = (cause: unknown) => {
    setErreur(
      cause instanceof ApiError ? cause.message : 'Opération impossible.',
    )
  }

  const creation = useMutation({
    mutationFn: () =>
      api.creerAgent({
        nom: brouillon.nom.trim(),
        prenom: brouillon.prenom.trim(),
        email: brouillon.email.trim(),
        fonction: brouillon.fonction.trim() || null,
        matricule: brouillon.matricule.trim() || null,
        role: brouillon.role,
      }),
    onSuccess: ({ agent, motDePasseProvisoire }) => {
      void afficherMotDePasse(agent.nomComplet, motDePasseProvisoire)
      setBrouillon(BROUILLON_VIDE)
      setFormulaireOuvert(false)
      setErreur(null)
      rafraichir()
    },
    onError: signaler,
  })

  const modification = useMutation({
    mutationFn: ({ id, charge }: { id: number; charge: Partial<Agent> }) =>
      api.modifierAgent(id, charge),
    onSuccess: () => {
      setErreur(null)
      rafraichir()
    },
    onError: signaler,
  })

  const reinitialisation = useMutation({
    mutationFn: (id: number) => api.reinitialiserMotDePasse(id),
    onSuccess: ({ agent, motDePasseProvisoire }) => {
      void afficherMotDePasse(agent.nomComplet, motDePasseProvisoire)
      setErreur(null)
      rafraichir()
    },
    onError: signaler,
  })

  /**
   * Suppression définitive (§9).
   *
   * Un compte sans trace part après une simple confirmation. Un compte qui a
   * travaillé déclenche un second dialogue qui énumère ce qui sera perdu et
   * propose la désactivation, qui préserve tout.
   */
  async function supprimer(agent: Agent) {
    const traces = await api.tracesAgent(agent.id).catch(() => null)

    if (traces === null) {
      await alerterErreur('Impossible de vérifier ce compte avant suppression.')

      return
    }

    const entrees = Object.entries(traces)

    if (entrees.length === 0) {
      const confirme = await confirmer({
        titre: `Supprimer ${agent.nomComplet} ?`,
        texte:
          "Ce compte n'a encore laissé aucune trace. La suppression est définitive.",
        confirmer: 'Supprimer',
        destructif: true,
      })

      if (confirme) await executerSuppression(agent, false)

      return
    }

    const liste = entrees
      .map(([libelle, nombre]) => `<li>${nombre} ${echapper(libelle)}</li>`)
      .join('')

    const choix = await confirmerOuDevier({
      titre: `Supprimer ${agent.nomComplet} ?`,
      html: `
        <p class="mb-2">La suppression est <strong>définitive</strong> et effacera :</p>
        <ul class="mb-3 list-disc pl-5 text-left">${liste}</ul>
        <p class="text-left">
          Ses activités seront conservées, mais se retrouveront
          <strong>sans responsable</strong>, et son nom disparaîtra de
          l'historique.
        </p>
        <p class="mt-2 text-left text-xs text-slate-500">
          Désactiver le compte l'empêche de se connecter tout en préservant
          ces informations.
        </p>`,
      confirmer: 'Supprimer définitivement',
      devier: 'Désactiver plutôt',
    })

    if (choix === 'confirme') await executerSuppression(agent, true)

    if (choix === 'devie') {
      modification.mutate({ id: agent.id, charge: { actif: false } })
    }
  }

  async function executerSuppression(agent: Agent, force: boolean) {
    try {
      await api.supprimerAgent(agent.id, force)
      setErreur(null)
      rafraichir()
      await informer('Compte supprimé', `${agent.nomComplet} n'existe plus.`)
    } catch (cause) {
      await alerterErreur(
        'Suppression impossible',
        cause instanceof ApiError ? cause.message : undefined,
      )
    }
  }

  const agents = useMemo(() => {
    const tous = requete.data ?? []

    if (!recherche.trim()) return tous

    const terme = recherche.toLowerCase()

    return tous.filter(
      (a) =>
        a.nomComplet.toLowerCase().includes(terme) ||
        a.email.toLowerCase().includes(terme) ||
        (a.matricule ?? '').toLowerCase().includes(terme),
    )
  }, [requete.data, recherche])

  function soumettre(evenement: FormEvent) {
    evenement.preventDefault()
    creation.mutate()
  }

  return (
    <div className="flex min-h-0 flex-1 flex-col">
      <div className="flex flex-wrap items-center gap-2 border-b border-slate-200 bg-white px-4 py-2">
        <input
          type="search"
          value={recherche}
          onChange={(e) => setRecherche(e.target.value)}
          placeholder="Rechercher un nom, un e-mail, un matricule…"
          className="min-w-56 flex-1 rounded-md border border-slate-300 px-3 py-1.5 text-sm outline-none focus:border-slate-500"
        />
        <button
          type="button"
          onClick={() => setFormulaireOuvert((o) => !o)}
          className="rounded-md bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800"
        >
          {formulaireOuvert ? 'Annuler' : '+ Agent'}
        </button>
      </div>


      {erreur && (
        <div role="alert" className="border-b border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800">
          {erreur}
        </div>
      )}

      {formulaireOuvert && (
        <form
          onSubmit={soumettre}
          className="grid grid-cols-2 gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3 sm:grid-cols-6"
        >
          <Champ
            etiquette="Prénom"
            valeur={brouillon.prenom}
            onChange={(v) => setBrouillon((b) => ({ ...b, prenom: v }))}
          />
          <Champ
            etiquette="Nom"
            valeur={brouillon.nom}
            requis
            onChange={(v) => setBrouillon((b) => ({ ...b, nom: v }))}
          />
          <Champ
            etiquette="E-mail"
            type="email"
            valeur={brouillon.email}
            requis
            onChange={(v) => setBrouillon((b) => ({ ...b, email: v }))}
          />
          <Champ
            etiquette="Fonction"
            valeur={brouillon.fonction}
            onChange={(v) => setBrouillon((b) => ({ ...b, fonction: v }))}
          />
          <Champ
            etiquette="Matricule"
            valeur={brouillon.matricule}
            onChange={(v) => setBrouillon((b) => ({ ...b, matricule: v }))}
          />
          <label className="block text-xs font-medium text-slate-600">
            Rôle
            <select
              value={brouillon.role}
              onChange={(e) =>
                setBrouillon((b) => ({
                  ...b,
                  role: e.target.value as RoleUtilisateur,
                }))
              }
              className="mt-1 w-full rounded border border-slate-300 px-2 py-1.5 text-sm"
            >
              <option value="agent">Agent</option>
              <option value="gestionnaire">Gestionnaire</option>
            </select>
          </label>

          <div className="col-span-2 sm:col-span-6">
            <button
              type="submit"
              disabled={creation.isPending}
              className="rounded-md bg-slate-900 px-4 py-1.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
            >
              {creation.isPending ? 'Création…' : 'Créer le compte'}
            </button>
            <span className="ml-3 text-xs text-slate-500">
              Un mot de passe provisoire sera généré et affiché une seule fois.
            </span>
          </div>
        </form>
      )}

      <main className="min-h-0 flex-1 overflow-auto px-4 py-3">
        <table className="w-full text-sm">
          <thead className="sticky top-0 bg-slate-100">
            <tr className="text-left text-xs tracking-wide text-slate-600 uppercase">
              <th className="px-2 py-2 font-medium">Prénom et nom</th>
              <th className="px-2 py-2 font-medium">E-mail</th>
              <th className="px-2 py-2 font-medium">Fonction</th>
              <th className="px-2 py-2 font-medium">Rôle</th>
              <th className="px-2 py-2 font-medium">Actif</th>
              <th className="px-2 py-2 font-medium">Actions</th>
            </tr>
          </thead>
          <tbody>
            {agents.map((agent) => (
              <tr
                key={agent.id}
                className={`border-b border-slate-100 ${
                  agent.actif ? '' : 'bg-slate-50 text-slate-400'
                }`}
              >
                <td className="px-2 py-1.5">
                  <div className="flex items-center gap-1">
                    <CelluleEditable
                      valeur={agent.prenom}
                      placeholder="Prénom"
                      largeur="w-28"
                      onValider={(v) =>
                        modification.mutate({ id: agent.id, charge: { prenom: v } })
                      }
                    />
                    <CelluleEditable
                      valeur={agent.nom}
                      placeholder="Nom"
                      largeur="w-32"
                      gras
                      onValider={(v) =>
                        modification.mutate({ id: agent.id, charge: { nom: v } })
                      }
                    />
                    {agent.aVerifier && (
                      <span
                        className="shrink-0 rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] text-amber-800"
                        title="Compte créé par l’import : identité et e-mail à confirmer"
                      >
                        à vérifier
                      </span>
                    )}
                  </div>
                </td>
                <td className="px-2 py-1.5">
                  <CelluleEditable
                    valeur={agent.email}
                    placeholder="E-mail"
                    largeur="w-56"
                    type="email"
                    onValider={(v) =>
                      modification.mutate({ id: agent.id, charge: { email: v } })
                    }
                  />
                </td>
                <td className="px-2 py-1.5">
                  <CelluleEditable
                    valeur={agent.fonction ?? ''}
                    placeholder="—"
                    largeur="w-40"
                    onValider={(v) =>
                      modification.mutate({
                        id: agent.id,
                        charge: { fonction: v || null },
                      })
                    }
                  />
                </td>
                <td className="px-2 py-1.5">
                  <select
                    value={agent.role}
                    onChange={(e) =>
                      modification.mutate({
                        id: agent.id,
                        charge: { role: e.target.value as RoleUtilisateur },
                      })
                    }
                    className="rounded border border-transparent bg-transparent px-1 py-0.5 text-sm hover:border-slate-300"
                  >
                    <option value="agent">Agent</option>
                    <option value="gestionnaire">Gestionnaire</option>
                  </select>
                </td>
                <td className="px-2 py-1.5">
                  <input
                    type="checkbox"
                    checked={agent.actif}
                    onChange={(e) =>
                      modification.mutate({
                        id: agent.id,
                        charge: { actif: e.target.checked },
                      })
                    }
                    aria-label={`Compte actif : ${agent.nomComplet}`}
                    className="size-4 accent-slate-800"
                  />
                </td>
                <td className="px-2 py-1.5">
                  <div className="flex gap-1">
                    <BoutonIcone
                      titre="Réinitialiser le mot de passe"
                      onClick={() => reinitialisation.mutate(agent.id)}
                    >
                      <circle cx="8" cy="15" r="4" />
                      <path d="M10.8 12.2L20 3M18 5l2 2M15 8l2 2" />
                    </BoutonIcone>

                    {agent.aVerifier && (
                      <BoutonIcone
                        titre="Marquer comme vérifié"
                        teinte="emerald"
                        onClick={() =>
                          modification.mutate({
                            id: agent.id,
                            charge: { aVerifier: false },
                          })
                        }
                      >
                        <path d="M20 6L9 17l-5-5" />
                      </BoutonIcone>
                    )}

                    <BoutonIcone
                      titre="Supprimer définitivement ce compte"
                      teinte="rouge"
                      onClick={() => void supprimer(agent)}
                    >
                      <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6" />
                      <path d="M10 11v6M14 11v6" />
                    </BoutonIcone>
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>

        {agents.length === 0 && (
          <p className="py-8 text-center text-sm text-slate-500">
            Aucun compte ne correspond à la recherche.
          </p>
        )}
      </main>
    </div>
  )
}

/**
 * Action de ligne réduite à une icône : la page en porte trois par compte,
 * en toutes lettres elles occupaient plus de place que les données.
 */
function BoutonIcone({
  titre,
  onClick,
  children,
  teinte = 'neutre',
}: {
  titre: string
  onClick: () => void
  children: React.ReactNode
  teinte?: 'neutre' | 'emerald' | 'rouge'
}) {
  const styles = {
    neutre:
      'border-[var(--color-ligne)] text-[var(--color-encre-2)] hover:border-[var(--color-marque)] hover:text-[var(--color-marque)]',
    emerald:
      'border-emerald-300 text-emerald-700 hover:bg-emerald-50',
    rouge: 'border-red-200 text-red-700 hover:bg-red-50',
  }[teinte]

  return (
    <button
      type="button"
      onClick={onClick}
      title={titre}
      aria-label={titre}
      className={`grid size-8 shrink-0 place-items-center rounded-lg border bg-white transition ${styles}`}
    >
      <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth={2}
        strokeLinecap="round"
        strokeLinejoin="round"
        className="size-4"
      >
        {children}
      </svg>
    </button>
  )
}

/**
 * Champ modifiable en place dans le tableau.
 *
 * Validation à la sortie du champ ou à Entrée, annulation à Échap. Rien n'est
 * envoyé si la valeur n'a pas changé, pour ne pas écrire pour rien.
 */
function CelluleEditable({
  valeur,
  onValider,
  placeholder,
  largeur,
  type = 'text',
  gras = false,
}: {
  valeur: string
  onValider: (valeur: string) => void
  placeholder: string
  largeur: string
  type?: string
  gras?: boolean
}) {
  const [brouillon, setBrouillon] = useState(valeur)

  // La ligne est rechargée après enregistrement : on resynchronise.
  useEffect(() => {
    setBrouillon(valeur)
  }, [valeur])

  return (
    <input
      type={type}
      value={brouillon}
      placeholder={placeholder}
      onChange={(e) => setBrouillon(e.target.value)}
      onBlur={() => {
        const nettoye = brouillon.trim()

        if (nettoye === valeur) return

        onValider(nettoye)
      }}
      onKeyDown={(e) => {
        if (e.key === 'Enter') e.currentTarget.blur()

        if (e.key === 'Escape') {
          setBrouillon(valeur)
          e.currentTarget.blur()
        }
      }}
      className={`${largeur} rounded border border-transparent bg-transparent px-1.5 py-0.5 text-sm outline-none hover:border-slate-300 focus:border-slate-500 focus:bg-white ${
        gras ? 'font-medium' : 'text-slate-600'
      }`}
    />
  )
}

function Champ({
  etiquette,
  valeur,
  onChange,
  type = 'text',
  requis = false,
}: {
  etiquette: string
  valeur: string
  onChange: (valeur: string) => void
  type?: string
  requis?: boolean
}) {
  return (
    <label className="block text-xs font-medium text-slate-600">
      {etiquette}
      {requis && <span className="text-red-600"> *</span>}
      <input
        type={type}
        value={valeur}
        required={requis}
        onChange={(e) => onChange(e.target.value)}
        className="mt-1 w-full rounded border border-slate-300 px-2 py-1.5 text-sm outline-none focus:border-slate-500"
      />
    </label>
  )
}
