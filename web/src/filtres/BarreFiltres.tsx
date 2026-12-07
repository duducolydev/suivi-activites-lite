import type { Agent, Projet, StatutAffiche, VueGrille } from '../api/types'
import { STATUTS_AFFICHABLES } from '../api/types'
import { SelecteurMultiple } from '../composants/SelecteurMultiple'
import type { Filtres } from './useFiltres'

interface Props {
  filtres: Filtres
  modifier: <C extends keyof Filtres>(champ: C, valeur: Filtres[C]) => void
  reinitialiser: () => void
  nombreFiltresActifs: number
  projets: Projet[]
  agents: Agent[]
  vue: VueGrille
  onChangerVue: (vue: VueGrille) => void
}

/** Raccourcis de période demandés au §6. */
function periode(raccourci: 'mois' | 'trimestre' | 'annee'): [string, string] {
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

const VUES: Array<{ cle: VueGrille; libelle: string }> = [
  { cle: 'projet', libelle: 'Par projet' },
  { cle: 'agent', libelle: 'Par agent' },
  { cle: 'flat', libelle: 'Liste' },
]

const RACCOURCIS = [
  { cle: 'tout', libelle: 'Toutes dates' },
  { cle: 'mois', libelle: 'Ce mois' },
  { cle: 'trimestre', libelle: 'Ce trimestre' },
  { cle: 'annee', libelle: 'Cette année' },
] as const

export function BarreFiltres({
  filtres,
  modifier,
  reinitialiser,
  nombreFiltresActifs,
  projets,
  agents,
  vue,
  onChangerVue,
}: Props) {
  const periodePosee = Boolean(filtres.du || filtres.au)

  function appliquer(cle: (typeof RACCOURCIS)[number]['cle']) {
    if (cle === 'tout') {
      modifier('du', '')
      modifier('au', '')

      return
    }

    const [du, au] = periode(cle)
    modifier('du', du)
    modifier('au', au)
  }

  return (
    <div className="flex flex-wrap items-center gap-2 px-7 pt-2.5 pb-2">
      {/* Sélecteur de vue, dans l'esprit d'un segmented control. */}
      <div className="inline-flex rounded-[10px] bg-[#edf1f7] p-[3px]">
        {VUES.map((entree) => (
          <button
            key={entree.cle}
            type="button"
            onClick={() => onChangerVue(entree.cle)}
            aria-pressed={vue === entree.cle}
            className={`rounded-lg px-3.5 py-1.5 text-[13px] font-medium transition ${
              vue === entree.cle
                ? 'bg-white text-[var(--color-encre)] shadow-sm'
                : 'text-[var(--color-encre-2)]'
            }`}
          >
            {entree.libelle}
          </button>
        ))}
      </div>

      <div className="w-40">
        <SelecteurMultiple<StatutAffiche>
          etiquette="Statut"
          options={STATUTS_AFFICHABLES.map((s) => ({ valeur: s, libelle: s }))}
          selection={filtres.statuts}
          onChange={(v) => modifier('statuts', v)}
        />
      </div>

      <div className="w-44">
        <SelecteurMultiple<number>
          etiquette="Agent"
          options={agents.map((a) => ({
            valeur: a.id,
            libelle: a.nomComplet,
            note: a.aVerifier ? 'à vérifier' : undefined,
          }))}
          selection={filtres.agents}
          onChange={(v) => modifier('agents', v)}
        />
      </div>

      <div className="w-44">
        <SelecteurMultiple<number>
          etiquette="Projet"
          options={projets.map((p) => ({ valeur: p.id, libelle: p.nom }))}
          selection={filtres.projets}
          onChange={(v) => modifier('projets', v)}
        />
      </div>

      <div className="flex gap-1.5">
        {RACCOURCIS.map((raccourci) => {
          const actif =
            raccourci.cle === 'tout'
              ? !periodePosee
              : periodePosee && estPeriode(filtres, raccourci.cle)

          return (
            <button
              key={raccourci.cle}
              type="button"
              onClick={() => appliquer(raccourci.cle)}
              aria-pressed={actif}
              className={`h-[30px] rounded-lg border px-2.5 text-xs transition ${
                actif
                  ? 'border-[var(--color-encre)] bg-[var(--color-encre)] text-white'
                  : 'border-[var(--color-ligne)] bg-white text-[var(--color-encre-2)] hover:bg-[#fbfcfa]'
              }`}
            >
              {raccourci.libelle}
            </button>
          )
        })}
      </div>

      <div className="flex-1" />

      <label className="bascule flex cursor-pointer items-center gap-2 text-[13px] text-[var(--color-encre-2)] select-none">
        <input
          type="checkbox"
          checked={filtres.mesActivites}
          onChange={(e) => modifier('mesActivites', e.target.checked)}
        />
        <span className="piste" />
        Mes activités
      </label>

      <label
        className="bascule flex cursor-pointer items-center gap-2 text-[13px] text-[var(--color-encre-2)] select-none"
        title="193 des 214 activités arrivent sans échéance : les exclure viderait la grille."
      >
        <input
          type="checkbox"
          checked={filtres.sansEcheance}
          onChange={(e) => modifier('sansEcheance', e.target.checked)}
        />
        <span className="piste" />
        Sans échéance
      </label>

      {nombreFiltresActifs > 0 && (
        <button
          type="button"
          onClick={reinitialiser}
          className="rounded-lg px-2.5 py-1.5 text-[13px] text-[var(--color-encre-2)] underline-offset-2 hover:underline"
        >
          Réinitialiser ({nombreFiltresActifs})
        </button>
      )}
    </div>
  )
}

/** Le raccourci est-il celui qui correspond à la période posée ? */
function estPeriode(
  filtres: Filtres,
  cle: 'mois' | 'trimestre' | 'annee',
): boolean {
  const [du, au] = periode(cle)

  return filtres.du === du && filtres.au === au
}
