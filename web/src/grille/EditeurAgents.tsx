import {
  useCallback,
  useEffect,
  useRef,
  useState,
  type KeyboardEvent,
} from 'react'
import type { CustomCellEditorProps } from 'ag-grid-react'
import type { Agent, AgentResume } from '../api/types'

interface Params extends CustomCellEditorProps {
  agents: Agent[]
}

/**
 * Multi-sélection d'agents pour les colonnes Responsables et Appui (§4.1).
 *
 * La valeur manipulée reste une liste d'AgentResume, comme celle que renvoie
 * l'API ; useEnregistrement la convertit en liste d'identifiants au moment du
 * PATCH.
 */
export function EditeurAgents({
  value,
  onValueChange,
  stopEditing,
  agents,
}: Params) {
  const [selection, setSelection] = useState<AgentResume[]>(
    () => (value as AgentResume[] | undefined) ?? [],
  )
  const [recherche, setRecherche] = useState('')
  const conteneur = useRef<HTMLDivElement>(null)
  const champ = useRef<HTMLInputElement>(null)

  useEffect(() => {
    champ.current?.focus()
  }, [])

  const valider = useCallback(() => {
    onValueChange(selection)
    stopEditing()
  }, [onValueChange, selection, stopEditing])

  // AG Grid ferme l'éditeur au clic extérieur sans repasser par valider() :
  // on pousse donc la valeur à chaque changement.
  useEffect(() => {
    onValueChange(selection)
  }, [selection, onValueChange])

  const basculer = (agent: Agent) => {
    setSelection((precedente) =>
      precedente.some((a) => a.id === agent.id)
        ? precedente.filter((a) => a.id !== agent.id)
        : [...precedente, { id: agent.id, nomComplet: agent.nomComplet }],
    )
  }

  const auClavier = (evenement: KeyboardEvent) => {
    if (evenement.key === 'Enter') {
      evenement.preventDefault()
      valider()
    }

    if (evenement.key === 'Escape') {
      evenement.preventDefault()
      // Restaure la valeur d'origine avant de refermer.
      onValueChange((value as AgentResume[] | undefined) ?? [])
      stopEditing(true)
    }
  }

  const visibles = recherche
    ? agents.filter((a) =>
        a.nomComplet.toLowerCase().includes(recherche.toLowerCase()),
      )
    : agents

  return (
    <div
      ref={conteneur}
      onKeyDown={auClavier}
      className="w-72 rounded-md border border-slate-300 bg-white p-1 shadow-lg"
    >
      <input
        ref={champ}
        type="search"
        value={recherche}
        onChange={(e) => setRecherche(e.target.value)}
        placeholder="Filtrer les agents…"
        className="mb-1 w-full rounded border border-slate-300 px-2 py-1 text-sm outline-none focus:border-slate-500"
      />

      <div className="flex items-center justify-between px-1 pb-1 text-xs text-slate-500">
        <span>
          {selection.length === 0
            ? 'Aucun agent'
            : `${selection.length} sélectionné${selection.length > 1 ? 's' : ''}`}
        </span>
        <span className="flex gap-2">
          {selection.length > 0 && (
            <button
              type="button"
              onClick={() => setSelection([])}
              className="underline-offset-2 hover:underline"
            >
              Tout retirer
            </button>
          )}
          <button
            type="button"
            onClick={valider}
            className="font-medium text-slate-800 underline-offset-2 hover:underline"
          >
            Valider
          </button>
        </span>
      </div>

      <div className="max-h-56 overflow-auto">
        {visibles.length === 0 && (
          <p className="px-2 py-1.5 text-sm text-slate-400">Aucun résultat</p>
        )}

        {visibles.map((agent) => (
          <label
            key={agent.id}
            className="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm hover:bg-slate-100"
          >
            <input
              type="checkbox"
              checked={selection.some((a) => a.id === agent.id)}
              onChange={() => basculer(agent)}
              className="size-3.5 accent-slate-800"
            />
            <span className="truncate">{agent.nomComplet}</span>
            {agent.aVerifier && (
              <span
                className="ml-auto shrink-0 text-[10px] text-amber-600"
                title="Compte importé dont l’identité reste à confirmer"
              >
                à vérifier
              </span>
            )}
          </label>
        ))}
      </div>
    </div>
  )
}

/**
 * Rend l'éditeur utilisable par AG Grid, qui instancie les composants sans
 * leur passer de props applicatives : la liste d'agents arrive donc par
 * `cellEditorParams`.
 */
export function editeurAgentsAvec(agents: Agent[]) {
  return function Editeur(props: CustomCellEditorProps) {
    return <EditeurAgents {...props} agents={agents} />
  }
}
