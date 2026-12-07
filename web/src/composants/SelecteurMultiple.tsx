import { useEffect, useId, useRef, useState } from 'react'

interface Option<V> {
  valeur: V
  libelle: string
  note?: string
}

interface Props<V> {
  etiquette: string
  options: Array<Option<V>>
  selection: V[]
  onChange: (selection: V[]) => void
  /** Au-delà de ce nombre d'options, un champ de recherche apparaît. */
  seuilRecherche?: number
}

/**
 * Sélection multiple compacte, dans l'esprit des filtres automatiques d'Excel.
 */
export function SelecteurMultiple<V extends string | number>({
  etiquette,
  options,
  selection,
  onChange,
  seuilRecherche = 8,
}: Props<V>) {
  const [ouvert, setOuvert] = useState(false)
  const [recherche, setRecherche] = useState('')
  const conteneur = useRef<HTMLDivElement>(null)
  const identifiant = useId()

  useEffect(() => {
    if (!ouvert) return

    const auClic = (evenement: MouseEvent) => {
      if (!conteneur.current?.contains(evenement.target as Node)) {
        setOuvert(false)
      }
    }

    const auClavier = (evenement: KeyboardEvent) => {
      if (evenement.key === 'Escape') setOuvert(false)
    }

    document.addEventListener('mousedown', auClic)
    document.addEventListener('keydown', auClavier)

    return () => {
      document.removeEventListener('mousedown', auClic)
      document.removeEventListener('keydown', auClavier)
    }
  }, [ouvert])

  const basculer = (valeur: V) => {
    onChange(
      selection.includes(valeur)
        ? selection.filter((v) => v !== valeur)
        : [...selection, valeur],
    )
  }

  const visibles = recherche
    ? options.filter((o) =>
        o.libelle.toLowerCase().includes(recherche.toLowerCase()),
      )
    : options

  const resume =
    selection.length === 0
      ? 'Tous'
      : selection.length === 1
        ? (options.find((o) => o.valeur === selection[0])?.libelle ?? '1')
        : `${selection.length} sélectionnés`

  return (
    <div ref={conteneur} className="relative">
      <button
        type="button"
        onClick={() => setOuvert((o) => !o)}
        aria-expanded={ouvert}
        aria-controls={identifiant}
        className={`flex w-full items-center justify-between gap-2 rounded-md border px-2.5 py-1.5 text-left text-sm ${
          selection.length
            ? 'border-slate-400 bg-slate-50 font-medium text-slate-900'
            : 'border-slate-300 bg-white text-slate-600'
        }`}
      >
        <span className="truncate">
          <span className="text-xs text-slate-500">{etiquette} · </span>
          {resume}
        </span>
        <span className="shrink-0 text-slate-400" aria-hidden>
          ▾
        </span>
      </button>

      {ouvert && (
        <div
          id={identifiant}
          className="absolute z-30 mt-1 max-h-72 w-64 overflow-auto rounded-md border border-slate-200 bg-white p-1 shadow-lg"
        >
          {options.length > seuilRecherche && (
            <input
              type="search"
              value={recherche}
              onChange={(e) => setRecherche(e.target.value)}
              placeholder="Filtrer…"
              autoFocus
              className="mb-1 w-full rounded border border-slate-300 px-2 py-1 text-sm outline-none focus:border-slate-500"
            />
          )}

          {selection.length > 0 && (
            <button
              type="button"
              onClick={() => onChange([])}
              className="mb-1 w-full rounded px-2 py-1 text-left text-xs text-slate-500 hover:bg-slate-100"
            >
              Tout décocher
            </button>
          )}

          {visibles.length === 0 && (
            <p className="px-2 py-1.5 text-sm text-slate-400">Aucun résultat</p>
          )}

          {visibles.map((option) => (
            <label
              key={String(option.valeur)}
              className="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-sm hover:bg-slate-100"
            >
              <input
                type="checkbox"
                checked={selection.includes(option.valeur)}
                onChange={() => basculer(option.valeur)}
                className="size-3.5 accent-slate-800"
              />
              <span className="truncate">{option.libelle}</span>
              {option.note && (
                <span className="ml-auto shrink-0 text-xs text-slate-400">
                  {option.note}
                </span>
              )}
            </label>
          ))}
        </div>
      )}
    </div>
  )
}
