import { useState, type FormEvent } from 'react'
import { ApiError } from '../api/client'
import { useAuth } from '../auth/AuthContext'
import logoAnsd from '../assets/logo-ansd.png'

export function LoginPage() {
  const { connexion } = useAuth()
  const [email, setEmail] = useState('')
  const [motDePasse, setMotDePasse] = useState('')
  const [erreur, setErreur] = useState<string | null>(null)
  const [envoi, setEnvoi] = useState(false)

  async function soumettre(evenement: FormEvent) {
    evenement.preventDefault()
    setErreur(null)
    setEnvoi(true)

    try {
      // Un copier-coller d'identifiant traîne souvent une espace : elle ferait
      // échouer la recherche du compte et on chercherait le problème ailleurs.
      await connexion(email.trim(), motDePasse)
    } catch (cause) {
      setErreur(
        cause instanceof ApiError
          ? cause.message
          : 'Connexion impossible. Vérifiez que le serveur est démarré.',
      )
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <main className="grid min-h-full bg-white lg:grid-cols-[minmax(380px,0.92fr)_1.08fr]">
      <section className="relative hidden min-h-full flex-col justify-between overflow-hidden bg-[var(--color-sombre)] px-12 py-10 text-white lg:flex xl:px-16">
        <div
          className="pointer-events-none absolute -top-44 -left-36 size-[500px] rounded-full border border-white/10"
          aria-hidden
        >
          <div className="absolute inset-10 rounded-full border border-white/10" />
          <div className="absolute inset-24 rounded-full border border-white/10" />
        </div>
        <div
          className="pointer-events-none absolute right-[-140px] bottom-[-190px] size-[470px] rounded-full bg-[radial-gradient(circle,rgba(52,120,200,.42),rgba(52,120,200,0)_68%)]"
          aria-hidden
        />

        <div className="relative z-10 flex items-center gap-3.5">
          <span className="grid h-12 w-[72px] place-items-center rounded-xl bg-white px-2 py-1 shadow-[0_4px_14px_rgba(0,0,0,.12)]">
            <img src={logoAnsd} alt="ANSD" className="max-h-full max-w-full object-contain" />
          </span>
          <div>
            <p className="m-0 text-sm font-semibold tracking-wide">Suivi des activités</p>
            <p className="m-0 mt-0.5 text-[11px] tracking-[0.16em] text-white/55 uppercase">
              Division informatique
            </p>
          </div>
        </div>

        <div className="relative z-10 max-w-xl py-12">
          <span className="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/[0.06] px-3 py-1.5 text-[11px] font-medium tracking-wide text-white/75">
            <span className="size-1.5 rounded-full bg-[var(--color-accent)]" />
            DSID · Espace de pilotage
          </span>
          <h1 className="titre-serif mt-7 mb-5 max-w-lg text-[42px] leading-[1.13] tracking-[-0.8px] text-white xl:text-[50px]">
            Chaque action compte. Suivez le progrès.
          </h1>
          <p className="max-w-md text-[15px] leading-7 text-white/65">
            Un espace de travail partagé pour suivre les activités, coordonner
            les équipes et garder le cap sur les priorités.
          </p>

          <div className="mt-12 max-w-md rounded-2xl border border-white/12 bg-white/[0.07] p-5 shadow-[0_24px_70px_rgba(0,0,0,.18)] backdrop-blur-sm">
            <div className="flex items-center justify-between">
              <span className="text-xs font-medium text-white/70">
                Avancement des activités
              </span>
              <span className="rounded-full bg-[var(--color-accent)]/15 px-2.5 py-1 text-[10px] font-semibold text-[#d4e5ff]">
                EN DIRECT
              </span>
            </div>
            <div className="mt-5 flex items-end gap-3">
              <span className="titre-serif text-[38px] leading-none">Suivi</span>
              <span className="pb-1 text-xs text-white/50">
                clair, simple, partagé
              </span>
            </div>
            <div className="mt-5 flex h-10 items-end gap-1.5" aria-hidden>
              {[30, 48, 40, 64, 52, 78, 60, 88, 72, 100, 82, 94].map(
                (hauteur, index) => (
                  <span
                    key={index}
                    className={`flex-1 rounded-t-sm ${
                      index === 9 ? 'bg-[var(--color-accent)]' : 'bg-white/25'
                    }`}
                    style={{ height: `${hauteur}%` }}
                  />
                ),
              )}
            </div>
          </div>
        </div>

        <p className="relative z-10 m-0 text-xs text-white/45">
          Direction des systèmes d’information et de la digitalisation
        </p>
      </section>

      <section className="flex min-h-full flex-col justify-between bg-[var(--color-fond)] px-6 py-7 sm:px-10 lg:bg-white lg:px-14 xl:px-20">
        <div className="flex items-center gap-2.5 lg:invisible">
          <span className="grid h-10 w-[60px] place-items-center rounded-lg border border-[var(--color-ligne)] bg-white px-1.5 py-1">
            <img src={logoAnsd} alt="ANSD" className="max-h-full max-w-full object-contain" />
          </span>
          <span className="text-xs font-semibold tracking-wide text-[var(--color-encre)]">
            Suivi des activités
          </span>
        </div>

        <div className="mx-auto flex w-full max-w-[420px] flex-1 flex-col justify-center py-10">
          <div className="mb-9">
            <p className="mb-3 text-[11px] font-semibold tracking-[0.16em] text-[var(--color-marque)] uppercase">
              Bienvenue
            </p>
            <h2 className="titre-serif m-0 text-[34px] leading-tight text-[var(--color-encre)] sm:text-[38px]">
              Heureux de vous revoir.
            </h2>
            <p className="mt-3 mb-0 text-sm leading-6 text-[var(--color-encre-3)]">
              Connectez-vous pour accéder à votre espace de suivi des activités.
            </p>
          </div>

          <form onSubmit={soumettre}>
            <label
              htmlFor="login-email"
              className="mb-2 block text-[13px] font-medium text-[var(--color-encre)]"
            >
              Adresse e-mail
            </label>
            <input
              id="login-email"
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              required
              autoComplete="username"
              autoFocus
              placeholder="nom@ansd.sn"
              className="h-[50px] w-full rounded-[10px] border border-[var(--color-ligne)] bg-white px-3.5 text-sm text-[var(--color-encre)] outline-none transition placeholder:text-[#a7b0aa] hover:border-[#cbd4cd] focus:border-[var(--color-marque)] focus:ring-4 focus:ring-[var(--color-marque)]/10"
            />

            <label
              htmlFor="login-password"
              className="mt-5 mb-2 block text-[13px] font-medium text-[var(--color-encre)]"
            >
              Mot de passe
            </label>
            <input
              id="login-password"
              type="password"
              value={motDePasse}
              onChange={(e) => setMotDePasse(e.target.value)}
              required
              autoComplete="current-password"
              className="h-[50px] w-full rounded-[10px] border border-[var(--color-ligne)] bg-white px-3.5 text-sm text-[var(--color-encre)] outline-none transition hover:border-[#cbd4cd] focus:border-[var(--color-marque)] focus:ring-4 focus:ring-[var(--color-marque)]/10"
            />

            {erreur && (
              <p
                role="alert"
                className="mt-4 rounded-[10px] border border-[#f3c9c5] bg-[var(--color-retard-bg)] px-3.5 py-3 text-sm text-[var(--color-retard)]"
              >
                {erreur}
              </p>
            )}

            <button
              type="submit"
              disabled={envoi}
              className="mt-7 inline-flex h-[50px] w-full items-center justify-center gap-2 rounded-[10px] bg-[var(--color-marque)] px-4 text-sm font-semibold text-white shadow-[0_5px_14px_rgba(36,87,166,.19)] transition hover:bg-[var(--color-marque-2)] hover:shadow-[0_7px_18px_rgba(36,87,166,.24)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--color-marque)] disabled:cursor-wait disabled:opacity-65"
            >
              {envoi ? (
                <>
                  <span className="size-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                  Connexion…
                </>
              ) : (
                <>
                  Se connecter
                  <span aria-hidden>→</span>
                </>
              )}
            </button>

            <div className="mt-6 flex items-start gap-2.5 rounded-[10px] bg-[#f5f8fc] px-3.5 py-3 text-xs leading-5 text-[var(--color-encre-3)]">
              <span className="mt-0.5 text-[var(--color-marque)]" aria-hidden>
                ●
              </span>
              <p className="m-0">
                Les comptes sont créés par le chef de division. Il n'y a pas
                d'inscription libre.
              </p>
            </div>
          </form>
        </div>

        <footer className="mx-auto flex w-full max-w-[420px] items-center justify-between gap-4 text-[11px] text-[var(--color-encre-3)]">
          <span>© ANSD · DSID</span>
          <span className="flex items-center gap-1.5">
            <svg
              viewBox="0 0 16 16"
              fill="none"
              className="size-3.5"
              aria-hidden
            >
              <rect
                x="3"
                y="7"
                width="10"
                height="7"
                rx="1.5"
                stroke="currentColor"
                strokeWidth="1.3"
              />
              <path
                d="M5.2 7V4.8a2.8 2.8 0 0 1 5.6 0V7"
                stroke="currentColor"
                strokeWidth="1.3"
                strokeLinecap="round"
              />
            </svg>
            Connexion sécurisée
          </span>
        </footer>
      </section>
    </main>
  )
}
