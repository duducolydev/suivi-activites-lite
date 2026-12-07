import { useEffect, useMemo, useState } from 'react'
import type { Activite, Agent, Projet, StatutAffiche } from '../api/types'
import { STATUTS_AFFICHABLES } from '../api/types'
import { SelecteurMultiple } from '../composants/SelecteurMultiple'
import type { Filtres } from '../filtres/useFiltres'
import { construireClasseur, telecharger } from './classeur'
import {
  nomFichier,
  optionsDepuisFiltres,
  selectionner,
  type OptionsExport,
} from './options'

interface Props {
  ouvert: boolean
  onFermer: () => void
  filtres: Filtres
  activites: Activite[]
  projets: Projet[]
  agents: Agent[]
}

function periodeRaccourci(
  raccourci: 'mois' | 'trimestre' | 'annee',
): [string, string] {
  const maintenant = new Date()
  const annee = maintenant.getFullYear()
  const mois = maintenant.getMonth()
  const iso = (d: Date): string =>
    [
      d.getFullYear(),
      String(d.getMonth() + 1).padStart(2, '0'),
      String(d.getDate()).padStart(2, '0'),
    ].join('-')

  if (raccourci === 'mois') {
    return [iso(new Date(annee, mois, 1)), iso(new Date(annee, mois + 1, 0))]
  }

  if (raccourci === 'trimestre') {
    const debut = Math.floor(mois / 3) * 3

    return [iso(new Date(annee, debut, 1)), iso(new Date(annee, debut + 3, 0))]
  }

  return [iso(new Date(annee, 0, 1)), iso(new Date(annee, 11, 31))]
}

export function DialogueExport({
  ouvert,
  onFermer,
  filtres,
  activites,
  projets,
  agents,
}: Props) {
  const [options, setOptions] = useState<OptionsExport>(() =>
    optionsDepuisFiltres(filtres),
  )
  const [enCours, setEnCours] = useState(false)
  const [erreur, setErreur] = useState<string | null>(null)

  // À chaque ouverture, on repart des filtres affichés (§6).
  useEffect(() => {
    if (ouvert) {
      setOptions(optionsDepuisFiltres(filtres))
      setErreur(null)
    }
  }, [ouvert, filtres])

  useEffect(() => {
    if (!ouvert) return

    const auClavier = (evenement: KeyboardEvent) => {
      if (evenement.key === 'Escape') onFermer()
    }

    document.addEventListener('keydown', auClavier)

    return () => document.removeEventListener('keydown', auClavier)
  }, [ouvert, onFermer])

  const selection = useMemo(
    () => selectionner(activites, options),
    [activites, options],
  )

  const nbTaches = useMemo(
    () => selection.reduce((somme, a) => somme + a.taches.length, 0),
    [selection],
  )

  if (!ouvert) return null

  const modifier = <C extends keyof OptionsExport>(
    champ: C,
    valeur: OptionsExport[C],
  ) => setOptions((precedentes) => ({ ...precedentes, [champ]: valeur }))

  async function exporter() {
    setEnCours(true)
    setErreur(null)

    try {
      const classeur = await construireClasseur(selection, {
        options,
        nomsProjets: new Map(projets.map((p) => [p.id, p.nom])),
        nomsAgents: new Map(agents.map((a) => [a.id, a.nomComplet])),
      })

      await telecharger(classeur, nomFichier(options))
      onFermer()
    } catch (cause) {
      console.error(cause)
      setErreur(
        "Le fichier n'a pas pu être généré. Réessayez, et signalez-le si cela se reproduit.",
      )
    } finally {
      setEnCours(false)
    }
  }

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="titre-export"
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) onFermer()
      }}
    >
      <div className="max-h-full w-full max-w-2xl overflow-auto rounded-lg bg-white shadow-xl">
        <header className="flex items-start justify-between border-b border-slate-200 px-5 py-3">
          <div>
            <h2 id="titre-export" className="text-base font-semibold text-slate-900">
              Exporter en Excel
            </h2>
            <p className="text-xs text-slate-500">
              Pré-rempli avec les filtres affichés. Ce qui sort du fichier est
              exactement ce que vous demandez ici.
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

        <div className="space-y-4 px-5 py-4">
          <section>
            <h3 className="mb-1.5 text-xs font-semibold tracking-wide text-slate-500 uppercase">
              Période (sur l'échéance)
            </h3>
            <div className="flex flex-wrap items-center gap-2">
              <input
                type="date"
                value={options.du}
                onChange={(e) => modifier('du', e.target.value)}
                aria-label="Du"
                className="rounded border border-slate-300 px-2 py-1 text-sm"
              />
              <span className="text-slate-400">→</span>
              <input
                type="date"
                value={options.au}
                onChange={(e) => modifier('au', e.target.value)}
                aria-label="Au"
                className="rounded border border-slate-300 px-2 py-1 text-sm"
              />
              {(['mois', 'trimestre', 'annee'] as const).map((raccourci) => (
                <button
                  key={raccourci}
                  type="button"
                  onClick={() => {
                    const [du, au] = periodeRaccourci(raccourci)
                    setOptions((p) => ({ ...p, du, au }))
                  }}
                  className="rounded border border-slate-200 px-2 py-1 text-xs text-slate-600 hover:bg-slate-50"
                >
                  {raccourci === 'mois'
                    ? 'Ce mois'
                    : raccourci === 'trimestre'
                      ? 'Ce trimestre'
                      : 'Cette année'}
                </button>
              ))}
              {(options.du || options.au) && (
                <button
                  type="button"
                  onClick={() => setOptions((p) => ({ ...p, du: '', au: '' }))}
                  className="text-xs text-slate-500 underline-offset-2 hover:underline"
                >
                  Toute la période
                </button>
              )}
            </div>
            <label className="mt-2 flex cursor-pointer items-center gap-1.5 text-xs text-slate-600">
              <input
                type="checkbox"
                checked={options.sansEcheance}
                onChange={(e) => modifier('sansEcheance', e.target.checked)}
                className="size-3.5 accent-slate-800"
              />
              Inclure les activités sans échéance
              <span className="text-slate-400">
                (la plupart des lignes du classeur d'origine)
              </span>
            </label>
          </section>

          <section className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <SelecteurMultiple<StatutAffiche>
              etiquette="Statuts"
              options={STATUTS_AFFICHABLES.map((s) => ({ valeur: s, libelle: s }))}
              selection={options.statuts}
              onChange={(v) => modifier('statuts', v)}
            />
            <SelecteurMultiple<number>
              etiquette="Agents"
              options={agents.map((a) => ({
                valeur: a.id,
                libelle: a.nomComplet,
              }))}
              selection={options.agents}
              onChange={(v) => modifier('agents', v)}
            />
            <SelecteurMultiple<number>
              etiquette="Projets"
              options={projets.map((p) => ({ valeur: p.id, libelle: p.nom }))}
              selection={options.projets}
              onChange={(v) => modifier('projets', v)}
            />
          </section>

          <section>
            <h3 className="mb-1.5 text-xs font-semibold tracking-wide text-slate-500 uppercase">
              Inclure
            </h3>
            <div className="flex flex-wrap gap-4">
              <label className="flex cursor-pointer items-center gap-1.5 text-sm text-slate-700">
                <input
                  type="checkbox"
                  checked={options.inclureTaches}
                  onChange={(e) => modifier('inclureTaches', e.target.checked)}
                  className="size-3.5 accent-slate-800"
                />
                Les tâches
                <span className="text-xs text-slate-400">
                  (une ligne par tâche, en retrait)
                </span>
              </label>
              <label className="flex cursor-pointer items-center gap-1.5 text-sm text-slate-700">
                <input
                  type="checkbox"
                  checked={options.enRetard}
                  onChange={(e) => modifier('enRetard', e.target.checked)}
                  className="size-3.5 accent-red-700"
                />
                Uniquement les activités en retard
              </label>
              <label className="flex cursor-pointer items-center gap-1.5 text-sm text-slate-700">
                <input
                  type="checkbox"
                  checked={options.mesActivites}
                  onChange={(e) => modifier('mesActivites', e.target.checked)}
                  className="size-3.5 accent-slate-800"
                />
                Uniquement mes activités
              </label>
            </div>
            {options.inclureArchivees && (
              <p className="mt-2 rounded bg-amber-50 px-2 py-1 text-xs text-amber-800">
                Vous êtes sur les archives : l'export portera sur les activités
                archivées.
              </p>
            )}
          </section>

          <p className="rounded-md bg-slate-100 px-3 py-2 text-sm text-slate-700">
            <strong className="tabular-nums">{selection.length}</strong> activité
            {selection.length > 1 ? 's' : ''} seront exportées
            {options.inclureTaches && nbTaches > 0 && (
              <>
                , avec <strong className="tabular-nums">{nbTaches}</strong> tâche
                {nbTaches > 1 ? 's' : ''}
              </>
            )}
            .
          </p>

          {erreur && (
            <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">
              {erreur}
            </p>
          )}
        </div>

        <footer className="flex items-center justify-between gap-3 border-t border-slate-200 px-5 py-3">
          <span className="truncate text-xs text-slate-400">
            {nomFichier(options)}
          </span>
          <div className="flex shrink-0 gap-2">
            <button
              type="button"
              onClick={onFermer}
              className="rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50"
            >
              Annuler
            </button>
            <button
              type="button"
              onClick={() => void exporter()}
              disabled={enCours || selection.length === 0}
              className="rounded-md bg-slate-900 px-4 py-1.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
            >
              {enCours ? 'Génération…' : 'Exporter'}
            </button>
          </div>
        </footer>
      </div>
    </div>
  )
}
