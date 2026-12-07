import { useEffect, useState, type FormEvent, type KeyboardEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../api/client'
import type { Activite, StatutAffiche, Tache } from '../api/types'
import { statutAffiche } from '../api/types'
import { confirmer } from '../composants/alertes'
import { couleurAgent, initiales } from './cellules'

const CLASSE_STATUT: Record<StatutAffiche, string> = {
  'Non démarré': 'p-attente',
  'En cours': 'p-cours',
  Terminé: 'p-fait',
  'À renseigner': 'p-attente',
  'En retard': 'p-retard',
}

const DATE_HEURE = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'short',
  timeStyle: 'short',
})

function formaterDate(iso: string | null): string {
  if (!iso) return '—'

  const [annee, mois, jour] = iso.split('-')

  return `${jour}/${mois}/${annee}`
}

export interface ActionsTaches {
  ajouter: (activite: Activite, intitule: string) => void
  basculerFait: (tache: Tache, fait: boolean) => void
  renommer: (tache: Tache, intitule: string) => void
  changerEcheance: (tache: Tache, echeance: string | null) => void
  changerAssigne: (tache: Tache, assigneId: number | null) => void
  supprimer: (tache: Tache) => void
}

interface Props {
  activite: Activite | null
  onFermer: () => void
  taches: ActionsTaches
}

/**
 * Tiroir de détail d'une activité (charte « Clair premium »).
 *
 * C'est aussi l'endroit où se gèrent les tâches : la checklist du §5 y tient
 * mieux que dans une ligne dépliée sous la grille, et l'historique du §8 la
 * suit immédiatement.
 */
export function TiroirActivite({ activite, onFermer, taches }: Props) {
  const [nouvelle, setNouvelle] = useState('')

  useEffect(() => {
    if (!activite) return

    setNouvelle('')

    const auClavier = (evenement: globalThis.KeyboardEvent) => {
      if (evenement.key === 'Escape') onFermer()
    }

    document.addEventListener('keydown', auClavier)

    return () => document.removeEventListener('keydown', auClavier)
  }, [activite, onFermer])

  const journal = useQuery({
    queryKey: ['journal', activite?.id],
    queryFn: () => api.journal(activite?.id ?? 0),
    enabled: activite !== null,
    staleTime: 0,
  })

  const ouvert = activite !== null
  const modifiable = (activite?.peutGererTaches ?? false) && !activite?.archivee
  const total = activite?.taches.length ?? 0
  const faites = activite?.nbTachesFaites ?? 0

  function ajouter(evenement: FormEvent) {
    evenement.preventDefault()

    const intitule = nouvelle.trim()

    if (intitule === '' || !activite) return

    taches.ajouter(activite, intitule)
    setNouvelle('')
  }

  return (
    <>
      <div
        className={`fixed inset-0 z-20 bg-[rgba(18,33,59,.22)] backdrop-blur-[2px] transition-opacity ${
          ouvert ? 'opacity-100' : 'pointer-events-none opacity-0'
        }`}
        onClick={onFermer}
        aria-hidden
      />

      <aside
        className={`fixed inset-y-0 right-0 z-21 flex w-[520px] max-w-full flex-col bg-white shadow-[-20px_0_50px_rgba(18,33,59,.15)] transition-transform duration-300 ${
          ouvert ? 'translate-x-0' : 'translate-x-full'
        }`}
        role="dialog"
        aria-modal={ouvert}
        aria-label="Détail de l'activité"
      >
        {activite && (
          <>
            <header className="relative border-b border-[var(--color-ligne-2)] px-6 pt-5.5 pb-4">
              <button
                type="button"
                onClick={onFermer}
                aria-label="Fermer"
                className="absolute top-4 right-4 grid size-9 place-items-center rounded-[10px] border border-[var(--color-ligne)] text-[var(--color-encre-2)] hover:bg-[#fbfcfa]"
              >
                ✕
              </button>

              <div className="text-xs font-semibold tracking-wide text-[var(--color-marque)] uppercase">
                {activite.projet}
              </div>
              <h2 className="titre-serif mt-1.5 mb-2.5 pr-12 text-[22px] leading-tight">
                {activite.intitule}
              </h2>
              <div className="flex flex-wrap items-center gap-2">
                <span
                  className={`pastille ${CLASSE_STATUT[statutAffiche(activite)]}`}
                >
                  {statutAffiche(activite)}
                </span>
                <span className="text-[var(--color-encre-3)]">
                  {activite.avancement} % réalisé
                </span>
                {activite.archivee && (
                  <span className="pastille p-archive">Archivée</span>
                )}
              </div>
            </header>

            <div className="min-h-0 flex-1 overflow-auto px-6 py-4">
              <dl className="mb-5 grid grid-cols-[120px_1fr] gap-x-3.5 gap-y-3 text-[13.5px]">
                <dt className="text-[var(--color-encre-3)]">Responsables</dt>
                <dd className="m-0">
                  {activite.responsables.length === 0 ? (
                    <span className="text-[var(--color-encre-3)]">—</span>
                  ) : (
                    <span className="flex flex-wrap items-center gap-2">
                      <span className="avatars">
                        {activite.responsables.map((agent) => (
                          <span
                            key={agent.id}
                            className="avatar"
                            style={{
                              background: couleurAgent(agent.nomComplet),
                            }}
                            title={agent.nomComplet}
                          >
                            {initiales(agent.nomComplet)}
                          </span>
                        ))}
                      </span>
                      {activite.responsables.map((a) => a.nomComplet).join(', ')}
                    </span>
                  )}
                </dd>

                <dt className="text-[var(--color-encre-3)]">Appui</dt>
                <dd className="m-0">
                  {activite.appuis.length
                    ? activite.appuis.map((a) => a.nomComplet).join(', ')
                    : '—'}
                </dd>

                <dt className="text-[var(--color-encre-3)]">Supervision</dt>
                <dd className="m-0">{activite.superviseur ?? '—'}</dd>

                <dt className="text-[var(--color-encre-3)]">Période</dt>
                <dd className="m-0 tabular-nums">
                  {formaterDate(activite.dateDebut)} →{' '}
                  {formaterDate(activite.dateFin)}
                </dd>

                <dt className="text-[var(--color-encre-3)]">Échéance</dt>
                <dd className="m-0 tabular-nums">
                  {formaterDate(activite.echeance)}
                </dd>

                <dt className="text-[var(--color-encre-3)]">Avancement</dt>
                <dd className="m-0">
                  <span className="flex items-center gap-2">
                    <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-[var(--color-ligne-2)]">
                      <span
                        className="block h-full rounded-full bg-[var(--color-marque-2)]"
                        style={{ width: `${activite.avancement}%` }}
                      />
                    </span>
                    <span className="tabular-nums">{activite.avancement}%</span>
                  </span>
                  {activite.avancementCalcule && (
                    <small className="text-xs text-[var(--color-encre-3)]">
                      calculé à partir des tâches
                    </small>
                  )}
                </dd>
              </dl>

              <Section titre="Tâches">
                {total > 0 && (
                  <span className="normal-case tabular-nums">
                    {faites}/{total} faite{faites > 1 ? 's' : ''}
                  </span>
                )}
              </Section>

              {total === 0 && (
                <p className="mb-2 text-[var(--color-encre-3)]">
                  Aucune tâche — c'est facultatif. Dès qu'il y en a une,
                  l'avancement est calculé automatiquement.
                </p>
              )}

              {activite.taches.map((tache) => (
                <LigneTache
                  key={tache.id}
                  tache={tache}
                  activite={activite}
                  modifiable={modifiable}
                  taches={taches}
                />
              ))}

              {modifiable && (
                <form onSubmit={ajouter} className="mt-2 flex gap-2">
                  <input
                    value={nouvelle}
                    onChange={(e) => setNouvelle(e.target.value)}
                    placeholder="Ajouter une tâche, puis Entrée"
                    aria-label="Nouvelle tâche"
                    className="h-[38px] flex-1 rounded-[9px] border border-[var(--color-ligne)] px-3 outline-none focus:border-[var(--color-marque)]"
                  />
                  <button
                    type="submit"
                    disabled={nouvelle.trim() === ''}
                    className="inline-flex h-[38px] items-center rounded-[10px] border border-[var(--color-ligne)] bg-white px-4 font-medium text-[var(--color-encre)] hover:bg-[#fbfcfa] disabled:opacity-50"
                  >
                    Ajouter
                  </button>
                </form>
              )}

              <Section titre="Observations" />
              <div className="rounded-[10px] border border-[var(--color-ligne-2)] bg-[#fafbf8] px-3.5 py-3 leading-relaxed whitespace-pre-line text-[var(--color-encre-2)]">
                {activite.observations || 'Aucune observation saisie.'}
              </div>

              {activite.motif && (
                <>
                  <Section titre="Motif" />
                  <div className="rounded-[10px] border border-[var(--color-ligne-2)] bg-[#fafbf8] px-3.5 py-3 text-[var(--color-encre-2)]">
                    {activite.motif}
                  </div>
                </>
              )}

              <Section titre="Activité récente" />
              {journal.isLoading && (
                <p className="text-[var(--color-encre-3)]">Chargement…</p>
              )}
              {!journal.isLoading && (journal.data ?? []).length === 0 && (
                <p className="text-[var(--color-encre-3)]">
                  Aucune modification depuis l'import.
                </p>
              )}
              {(journal.data ?? []).length > 0 && (
                <div className="ml-1.5 border-l-2 border-[var(--color-ligne)] pl-4">
                  {(journal.data ?? []).map((ligne) => (
                    <div
                      key={ligne.id}
                      className="relative pb-3.5 text-[13px] text-[var(--color-encre-2)]"
                    >
                      <span
                        className="absolute top-1 -left-[22px] size-2.5 rounded-full border-2 border-[var(--color-marque-2)] bg-white"
                        aria-hidden
                      />
                      <span className="font-medium">{ligne.champ}</span>
                      {' : '}
                      <span className="text-[var(--color-encre-3)] line-through">
                        {ligne.ancienneValeur ?? '—'}
                      </span>
                      {' → '}
                      <span className="text-[var(--color-encre)]">
                        {ligne.nouvelleValeur ?? '—'}
                      </span>
                      <small className="block text-xs text-[var(--color-encre-3)]">
                        {ligne.par ?? 'système'} ·{' '}
                        {DATE_HEURE.format(new Date(ligne.le))}
                      </small>
                    </div>
                  ))}
                </div>
              )}
            </div>

            <footer className="flex items-center justify-between gap-3 border-t border-[var(--color-ligne-2)] px-6 py-3.5">
              <span className="text-xs text-[var(--color-encre-3)]">
                Chaque modification est enregistrée aussitôt.
              </span>
              <button
                type="button"
                onClick={onFermer}
                className="inline-flex h-10 items-center rounded-[10px] border border-[var(--color-marque)] bg-[var(--color-marque)] px-4 font-medium text-white hover:bg-[var(--color-marque-2)]"
              >
                Fermer
              </button>
            </footer>
          </>
        )}
      </aside>
    </>
  )
}

function LigneTache({
  tache,
  activite,
  modifiable,
  taches,
}: {
  tache: Tache
  activite: Activite
  modifiable: boolean
  taches: ActionsTaches
}) {
  const [intitule, setIntitule] = useState(tache.intitule)
  const [detaille, setDetaille] = useState(false)

  useEffect(() => {
    setIntitule(tache.intitule)
  }, [tache.intitule])

  function valider() {
    const nettoye = intitule.trim()

    if (nettoye === '' || nettoye === tache.intitule) {
      setIntitule(tache.intitule)

      return
    }

    taches.renommer(tache, nettoye)
  }

  function auClavier(evenement: KeyboardEvent<HTMLInputElement>) {
    if (evenement.key === 'Enter') evenement.currentTarget.blur()

    if (evenement.key === 'Escape') {
      setIntitule(tache.intitule)
      evenement.currentTarget.blur()
    }
  }

  async function demanderSuppression() {
    const confirme = await confirmer({
      titre: 'Supprimer cette tâche ?',
      texte: tache.intitule,
      confirmer: 'Supprimer',
      destructif: true,
    })

    if (confirme) taches.supprimer(tache)
  }

  return (
    <div className="mb-1.5 rounded-[9px] border border-[var(--color-ligne-2)] px-2.5 py-2">
      <div className="flex items-center gap-2.5">
        <input
          type="checkbox"
          checked={tache.fait}
          disabled={!modifiable}
          onChange={(e) => taches.basculerFait(tache, e.target.checked)}
          aria-label={`Tâche faite : ${tache.intitule}`}
          className="size-4 accent-[var(--color-marque)]"
        />

        <input
          value={intitule}
          disabled={!modifiable}
          onChange={(e) => setIntitule(e.target.value)}
          onBlur={valider}
          onKeyDown={auClavier}
          aria-label="Intitulé de la tâche"
          className={`min-w-0 flex-1 rounded border border-transparent bg-transparent px-1.5 py-0.5 outline-none disabled:bg-transparent ${
            tache.fait
              ? 'text-[var(--color-encre-3)] line-through'
              : 'text-[var(--color-encre)]'
          } ${modifiable ? 'hover:border-[var(--color-ligne)] focus:border-[var(--color-marque)] focus:bg-white' : ''}`}
        />

        {modifiable && (
          <>
            <button
              type="button"
              onClick={() => setDetaille((d) => !d)}
              title="Échéance et assigné"
              aria-expanded={detaille}
              className="shrink-0 rounded px-1.5 py-0.5 text-xs text-[var(--color-encre-3)] hover:bg-[var(--color-ligne-2)]"
            >
              {detaille ? '▾' : '⋯'}
            </button>
            <button
              type="button"
              onClick={() => void demanderSuppression()}
              aria-label={`Supprimer la tâche ${tache.intitule}`}
              title="Supprimer"
              className="shrink-0 rounded px-1.5 py-0.5 text-[var(--color-encre-3)] hover:bg-[var(--color-retard-bg)] hover:text-[var(--color-retard)]"
            >
              🗑
            </button>
          </>
        )}
      </div>

      {(detaille || tache.echeance || tache.assigne) && (
        <div className="mt-1.5 flex flex-wrap items-center gap-2 pl-6.5 text-xs text-[var(--color-encre-3)]">
          <label className="flex items-center gap-1">
            Échéance
            <input
              type="date"
              value={tache.echeance ?? ''}
              disabled={!modifiable}
              onChange={(e) =>
                taches.changerEcheance(tache, e.target.value || null)
              }
              className="rounded border border-transparent bg-transparent px-1 py-0.5 outline-none hover:border-[var(--color-ligne)] focus:border-[var(--color-marque)] focus:bg-white"
            />
          </label>

          <label className="flex items-center gap-1">
            Assignée à
            <select
              value={tache.assigne?.id ?? ''}
              disabled={!modifiable || activite.agentsAssignables.length === 0}
              onChange={(e) =>
                taches.changerAssigne(
                  tache,
                  e.target.value ? Number(e.target.value) : null,
                )
              }
              className="rounded border border-transparent bg-transparent px-1 py-0.5 outline-none hover:border-[var(--color-ligne)] focus:border-[var(--color-marque)] focus:bg-white"
            >
              <option value="">
                {activite.agentsAssignables.length === 0
                  ? 'aucun agent sur l’activité'
                  : 'personne'}
              </option>
              {activite.agentsAssignables.map((agent) => (
                <option key={agent.id} value={agent.id}>
                  {agent.nomComplet}
                </option>
              ))}
            </select>
          </label>
        </div>
      )}
    </div>
  )
}

function Section({
  titre,
  children,
}: {
  titre: string
  children?: React.ReactNode
}) {
  return (
    <div className="mt-5 mb-2.5 flex items-center gap-2 text-[11.5px] font-semibold tracking-wide text-[var(--color-encre-3)] uppercase">
      {titre}
      {children}
    </div>
  )
}
