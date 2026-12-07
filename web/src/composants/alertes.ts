import type { SweetAlertOptions } from 'sweetalert2'

/**
 * Boîtes de dialogue de l'application, montées sur SweetAlert2.
 *
 * Tout passe par ici pour que les confirmations se ressemblent : mêmes
 * couleurs que la grille, mêmes libellés en français, bouton d'annulation
 * toujours à gauche et mis en avant quand l'action est destructrice.
 *
 * La bibliothèque est chargée à la demande : elle pèse une centaine de
 * kilo-octets et ne sert qu'au moment où l'on confirme quelque chose.
 */
async function swal() {
  return (await import('sweetalert2')).default
}

const BASE: SweetAlertOptions = {
  buttonsStyling: false,
  reverseButtons: true,
  focusCancel: true,
  customClass: {
    popup: 'rounded-lg',
    title: 'text-base font-semibold text-slate-900',
    htmlContainer: 'text-sm text-slate-600',
    confirmButton:
      'rounded-md bg-slate-900 px-4 py-1.5 text-sm font-medium text-white hover:bg-slate-800 ml-2',
    cancelButton:
      'rounded-md border border-slate-300 px-4 py-1.5 text-sm text-slate-700 hover:bg-slate-50',
    denyButton:
      'rounded-md border border-slate-300 px-4 py-1.5 text-sm text-slate-700 hover:bg-slate-50 mr-2',
  },
}

const ROUGE =
  'rounded-md bg-red-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-red-700 ml-2'

/** Échappe le texte repris des données avant de le poser dans du HTML. */
export function echapper(valeur: string): string {
  const element = document.createElement('div')
  element.textContent = valeur

  return element.innerHTML
}

interface OptionsConfirmation {
  titre: string
  texte?: string
  html?: string
  confirmer?: string
  annuler?: string
  destructif?: boolean
}

export async function confirmer({
  titre,
  texte,
  html,
  confirmer: libelleConfirmer = 'Confirmer',
  annuler = 'Annuler',
  destructif = false,
}: OptionsConfirmation): Promise<boolean> {
  const Swal = await swal()
  const resultat = await Swal.fire({
    ...BASE,
    title: titre,
    text: texte,
    html,
    icon: destructif ? 'warning' : 'question',
    showCancelButton: true,
    confirmButtonText: libelleConfirmer,
    cancelButtonText: annuler,
    customClass: {
      ...BASE.customClass,
      ...(destructif ? { confirmButton: ROUGE } : {}),
    },
  })

  return resultat.isConfirmed === true
}

/**
 * Confirmation à trois issues, pour les cas où refuser n'est pas la seule
 * alternative : supprimer, faire autre chose, ou renoncer.
 */
export async function confirmerOuDevier({
  titre,
  html,
  confirmer: libelleConfirmer,
  devier,
}: {
  titre: string
  html: string
  confirmer: string
  devier: string
}): Promise<'confirme' | 'devie' | 'annule'> {
  const Swal = await swal()
  const resultat = await Swal.fire({
    ...BASE,
    title: titre,
    html,
    icon: 'warning',
    showCancelButton: true,
    showDenyButton: true,
    confirmButtonText: libelleConfirmer,
    denyButtonText: devier,
    cancelButtonText: 'Annuler',
    customClass: { ...BASE.customClass, confirmButton: ROUGE },
  })

  if (resultat.isConfirmed) return 'confirme'
  if (resultat.isDenied) return 'devie'

  return 'annule'
}

export async function informer(titre: string, texte?: string): Promise<void> {
  const Swal = await swal()
  await Swal.fire({
    ...BASE,
    title: titre,
    text: texte,
    icon: 'success',
    showCancelButton: false,
    confirmButtonText: 'Fermer',
  })
}

export async function alerterErreur(titre: string, texte?: string): Promise<void> {
  const Swal = await swal()
  await Swal.fire({
    ...BASE,
    title: titre,
    text: texte,
    icon: 'error',
    showCancelButton: false,
    confirmButtonText: 'Fermer',
  })
}

/**
 * Mot de passe provisoire : il n'est montré qu'une fois, la boîte reste donc
 * ouverte tant qu'on ne la ferme pas et propose de copier.
 */
export async function afficherMotDePasse(
  nomComplet: string,
  motDePasse: string,
): Promise<void> {
  const Swal = await swal()

  const resultat = await Swal.fire({
    ...BASE,
    title: 'Mot de passe provisoire',
    html: `
      <p class="mb-3">Pour <strong>${echapper(nomComplet)}</strong> :</p>
      <p class="rounded bg-slate-100 px-3 py-2 font-mono text-base tracking-wide text-slate-900">${echapper(motDePasse)}</p>
      <p class="mt-3 text-xs text-amber-700">
        Notez-le maintenant : il ne sera plus jamais affiché.
      </p>`,
    icon: 'info',
    showCancelButton: true,
    confirmButtonText: 'Copier',
    cancelButtonText: 'Fermer',
    // On ne referme pas par inadvertance une information non reproductible.
    allowOutsideClick: false,
  })

  if (!resultat.isConfirmed) return

  try {
    await navigator.clipboard.writeText(motDePasse)

    await Swal.fire({
      ...BASE,
      title: 'Copié',
      icon: 'success',
      timer: 1200,
      showConfirmButton: false,
    })
  } catch {
    // Presse-papiers refusé par le navigateur : le mot de passe reste
    // lisible, l'utilisateur le recopie à la main.
  }
}
