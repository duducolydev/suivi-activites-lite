import type { StatutAffiche } from '../api/types'

interface Compteurs {
  total: number
  enCours: number
  enRetard: number
  terminees: number
  aRenseigner: number
  nonDemarrees: number
}

interface Props {
  compteurs: Compteurs
  avancementMoyen: number
  nombreProjets: number
  nombreArchivees: number
  statutsActifs: StatutAffiche[]
  enRetardActif: boolean
  onChoisirStatut: (statut: StatutAffiche) => void
  onBasculerRetard: () => void
  onToutMontrer: () => void
}

/** Anneau de progression de la carte principale. */
function Anneau({ pourcentage }: { pourcentage: number }) {
  const rayon = 20
  const circonference = 2 * Math.PI * rayon

  return (
    <svg
      width="54"
      height="54"
      viewBox="0 0 68 68"
      className="shrink-0"
      aria-hidden
    >
      <circle
        cx="34"
        cy="34"
        r={rayon}
        fill="none"
        stroke="rgba(255,255,255,.15)"
        strokeWidth="7"
      />
      <circle
        cx="34"
        cy="34"
        r={rayon}
        fill="none"
        stroke="var(--color-accent)"
        strokeWidth="7"
        strokeLinecap="round"
        strokeDasharray={`${(circonference * pourcentage) / 100} ${circonference}`}
        transform="rotate(-90 34 34)"
      />
      <text
        x="34"
        y="39"
        textAnchor="middle"
        fill="#fff"
        fontSize="15"
        fontWeight="700"
      >
        {pourcentage}%
      </text>
    </svg>
  )
}

/**
 * Bandeau de compteurs cliquables (§4.3), repris de la charte.
 *
 * Chaque carte est un filtre : cliquer « En retard » filtre la grille, et
 * la carte reste surlignée tant que le filtre est posé.
 */
export function CartesKpi({
  compteurs,
  avancementMoyen,
  nombreProjets,
  nombreArchivees,
  statutsActifs,
  enRetardActif,
  onChoisirStatut,
  onBasculerRetard,
  onToutMontrer,
}: Props) {
  const estSeul = (statut: StatutAffiche) =>
    statutsActifs.length === 1 && statutsActifs[0] === statut

  const cartes: Array<{
    libelle: string
    valeur: number
    couleur: string
    note: string
    actif: boolean
    onClick: () => void
  }> = [
    {
      libelle: 'En cours',
      valeur: compteurs.enCours,
      couleur: 'var(--color-cours)',
      note: 'travaux engagés',
      actif: estSeul('En cours'),
      onClick: () => onChoisirStatut('En cours'),
    },
    {
      libelle: 'En retard',
      valeur: compteurs.enRetard,
      couleur: 'var(--color-retard)',
      note: 'échéance dépassée',
      actif: enRetardActif,
      onClick: onBasculerRetard,
    },
    {
      libelle: 'Terminé',
      valeur: compteurs.terminees,
      couleur: 'var(--color-fait)',
      note: 'à archiver',
      actif: estSeul('Terminé'),
      onClick: () => onChoisirStatut('Terminé'),
    },
    {
      libelle: 'Non démarré',
      valeur: compteurs.nonDemarrees,
      couleur: 'var(--color-attente)',
      note:
        compteurs.aRenseigner > 0
          ? `${compteurs.aRenseigner} à renseigner`
          : 'rien d’engagé',
      actif: estSeul('Non démarré'),
      onClick: () => onChoisirStatut('Non démarré'),
    },
  ]

  const total = Math.max(1, compteurs.total)

  return (
    <section className="grid grid-cols-2 gap-2.5 px-7 lg:grid-cols-[1.35fr_repeat(4,1fr)]">
      <button
        type="button"
        onClick={onToutMontrer}
        className="flex items-center gap-3 rounded-[var(--radius-carte)] bg-gradient-to-br from-[var(--color-marque)] to-[var(--color-sombre)] px-4 py-2.5 text-left text-white"
      >
        <Anneau pourcentage={avancementMoyen} />
        <span className="min-w-0">
          <span className="block text-xs font-medium text-[#c0d7f7]">
            Avancement global
          </span>
          <span className="block text-xl font-bold tracking-tight tabular-nums">
            {compteurs.total}{' '}
            <span className="text-[13px] font-medium text-[#c0d7f7]">
              activité{compteurs.total > 1 ? 's' : ''}
            </span>
          </span>
          <span className="block truncate text-xs text-[#c0d7f7]">
            {nombreProjets} projet{nombreProjets > 1 ? 's' : ''} ·{' '}
            {nombreArchivees} archivée{nombreArchivees > 1 ? 's' : ''}
          </span>
        </span>
      </button>

      {cartes.map((carte) => (
        <button
          key={carte.libelle}
          type="button"
          onClick={carte.onClick}
          aria-pressed={carte.actif}
          className={`relative overflow-hidden rounded-[var(--radius-carte)] border bg-[var(--color-surface)] px-4 py-2.5 text-left shadow-[var(--shadow-carte)] transition hover:-translate-y-px ${
            carte.actif
              ? 'border-[var(--color-marque)] outline-2 -outline-offset-1 outline-[var(--color-marque)]'
              : 'border-[var(--color-ligne)] hover:border-[#d5dbd4]'
          }`}
        >
          <span className="flex items-center gap-2 text-xs font-medium text-[var(--color-encre-3)]">
            <i
              className="size-2 rounded-full"
              style={{ background: carte.couleur }}
            />
            {carte.libelle}
          </span>
          <span className="block text-xl font-bold tracking-tight tabular-nums">
            {carte.valeur}
          </span>
          <span className="block text-xs text-[var(--color-encre-3)]">
            {carte.note}
          </span>
          <span className="mt-1.5 flex h-1 overflow-hidden rounded-full bg-[var(--color-ligne-2)]">
            <i
              className="block h-full rounded-full"
              style={{
                width: `${(carte.valeur / total) * 100}%`,
                background: carte.couleur,
              }}
            />
          </span>
        </button>
      ))}
    </section>
  )
}
