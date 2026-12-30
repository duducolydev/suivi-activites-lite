#!/usr/bin/env bash
#
# Lance l'application de suivi des activités DI.
#
#   ./lancer.sh              démarre l'API et le front, ouvre le navigateur
#   ./lancer.sh --fresh      recrée la base et rejoue l'import avant de démarrer
#   ./lancer.sh --no-browser ne pas ouvrir le navigateur
#   ./lancer.sh --stop       arrête les serveurs et quitte
#   ./lancer.sh --port 8001  impose le port de l'API (sinon : port libre suivant)
#
# Ctrl+C arrête proprement les deux serveurs.

set -uo pipefail

RACINE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
API="$RACINE/api"
WEB="$RACINE/web"
# Surchargeables : le port 8000 est souvent pris (Docker Desktop, entre
# autres). API_PORT est transmis à Vite, qui y dirige son proxy.
PORT_API="${API_PORT:-8000}"
PORT_WEB="${WEB_PORT:-5173}"
URL="http://localhost:$PORT_WEB"
LOGS="$RACINE/var-logs"

FRESH=0
OUVRIR=1
STOP_SEULEMENT=0
BESOIN_PORT=0
# Un port choisi à la main n'est pas négociable : on échoue plutôt que de
# démarrer ailleurs que là où l'utilisateur l'attend.
PORT_IMPOSE=0

for argument in "$@"; do
  if [ "$BESOIN_PORT" -eq 1 ]; then
    PORT_API="$argument"
    PORT_IMPOSE=1
    BESOIN_PORT=0
    continue
  fi

  case "$argument" in
    --fresh) FRESH=1 ;;
    --no-browser) OUVRIR=0 ;;
    --stop) STOP_SEULEMENT=1 ;;
    --port=*) PORT_API="${argument#*=}"; PORT_IMPOSE=1 ;;
    --port) BESOIN_PORT=1 ;;
    -h | --help)
      sed -n '3,11p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
      exit 0
      ;;
    *)
      echo "Option inconnue : $argument (essayez --help)" >&2
      exit 2
      ;;
  esac
done

# ----------------------------------------------------------------------------
# Affichage
# ----------------------------------------------------------------------------

if [ -t 1 ]; then
  GRAS=$'\033[1m'; VERT=$'\033[32m'; ROUGE=$'\033[31m'; JAUNE=$'\033[33m'; FIN=$'\033[0m'
else
  GRAS=''; VERT=''; ROUGE=''; JAUNE=''; FIN=''
fi

etape() { printf '%s==>%s %s\n' "$GRAS" "$FIN" "$1"; }
ok() { printf '    %s✓%s %s\n' "$VERT" "$FIN" "$1"; }
alerte() { printf '    %s!%s %s\n' "$JAUNE" "$FIN" "$1"; }
echouer() { printf '%sErreur :%s %s\n' "$ROUGE" "$FIN" "$1" >&2; exit 1; }

# ----------------------------------------------------------------------------
# Binaires
#
# Sur ce poste, deux fichiers vides C:\WINDOWS\system32\php et ...\npm masquent
# les vrais exécutables sur le PATH. On cherche donc les chemins connus avant
# de se rabattre sur le PATH.
# ----------------------------------------------------------------------------

trouver_binaire() {
  local nom="$1"; shift

  for candidat in "$@"; do
    if [ -x "$candidat" ]; then
      printf '%s' "$candidat"
      return 0
    fi
  done

  local depuis_path
  depuis_path="$(command -v "$nom" 2>/dev/null)" || true

  # Un fichier de taille nulle est un leurre, pas un exécutable.
  if [ -n "$depuis_path" ] && [ -s "$depuis_path" ]; then
    printf '%s' "$depuis_path"
    return 0
  fi

  return 1
}

PHP="$(trouver_binaire php \
  "/c/xampp/php/php.exe" \
  "/c/Program Files/PHP/php.exe" \
  "/usr/bin/php")" || echouer "PHP introuvable. Installez PHP 8.2+ ou corrigez le PATH."

NPM="$(trouver_binaire npm \
  "/c/Program Files/nodejs/npm.cmd" \
  "/usr/bin/npm")" || echouer "npm introuvable. Installez Node.js 20+."

# ----------------------------------------------------------------------------
# Arrêt des serveurs
# ----------------------------------------------------------------------------

est_windows() {
  case "$(uname -s 2>/dev/null)" in
    MINGW* | MSYS* | CYGWIN*) return 0 ;;
    *) return 1 ;;
  esac
}

# Processus que ce script a le droit d'arrêter. Tout le reste est signalé,
# jamais tué : sans ce garde-fou, un port repris par Docker Desktop ou par un
# autre service se solderait par l'arrêt de ce service.
NOTRES="php.exe node.exe"

nom_du_processus() {
  local pid="$1"

  if est_windows; then
    tasklist //FI "PID eq $pid" //FO CSV //NH 2>/dev/null \
      | head -1 | cut -d, -f1 | tr -d '"'
  else
    ps -p "$pid" -o comm= 2>/dev/null
  fi
}

# Numéros des processus qui écoutent sur un port.
pids_du_port() {
  local port="$1"

  if est_windows; then
    # Sans « -p tcp » : ce filtre masque les écouteurs IPv6, or Vite se lie à
    # [::1] et passerait inaperçu.
    netstat -ano 2>/dev/null \
      | grep -E "LISTENING" \
      | grep -E "[:.]$port[[:space:]]" \
      | awk '{print $NF}' | sort -u
  else
    lsof -ti tcp:"$port" 2>/dev/null || true
  fi
}

# Renseigné par liberer_port quand un port est tenu par un tiers.
PORT_OCCUPE_PAR=""

liberer_port() {
  local port="$1"
  PORT_OCCUPE_PAR=""

  for pid in $(pids_du_port "$port"); do
    [ "$pid" = "0" ] && continue

    local nom
    nom="$(nom_du_processus "$pid")"

    case " $NOTRES " in
      *" $nom "*)
        if est_windows; then
          taskkill //F //T //PID "$pid" >/dev/null 2>&1
        else
          kill -9 "$pid" >/dev/null 2>&1
        fi

        alerte "$nom (PID $pid) arrêté — port $port"
        ;;
      *)
        PORT_OCCUPE_PAR="${nom:-processus $pid} (PID $pid)"
        alerte "port $port tenu par $PORT_OCCUPE_PAR — laissé tranquille"
        ;;
    esac
  done
}

# Choisit un port utilisable à partir de celui demandé.
#
# Nos propres serveurs sont arrêtés pour reprendre leur port. Un port tenu par
# un tiers — Docker Desktop occupe volontiers le 8000 — n'est jamais libéré de
# force : on glisse simplement au suivant. Sauf si le port a été demandé
# explicitement, auquel cas on s'arrête plutôt que de démarrer ailleurs que
# là où l'utilisateur l'attend.
#
# Renseigne la variable nommée en 3e argument.
choisir_port() {
  local port="$1" role="$2" variable="$3"
  local essais=0

  while [ "$essais" -lt 12 ]; do
    liberer_port "$port"

    if [ -z "$PORT_OCCUPE_PAR" ]; then
      printf -v "$variable" '%s' "$port"

      if [ "$essais" -gt 0 ]; then
        alerte "$role : repli sur le port $port"
      fi

      return 0
    fi

    if [ "$PORT_IMPOSE" -eq 1 ]; then
      echouer "$(printf 'le port %s (%s) est occupé par %s.\n    Choisissez un autre port, ou libérez celui-ci.' \
        "$port" "$role" "$PORT_OCCUPE_PAR")"
    fi

    port=$((port + 1))
    essais=$((essais + 1))
  done

  echouer "aucun port libre pour $role à partir de $1."
}

PID_API=""
PID_WEB=""

nettoyer() {
  trap - EXIT INT TERM
  echo
  etape "Arrêt des serveurs"

  for pid in "$PID_API" "$PID_WEB"; do
    [ -n "$pid" ] && kill "$pid" >/dev/null 2>&1
  done

  # npm lance node dans un processus fils : tuer le port est plus fiable.
  liberer_port "$PORT_API"
  liberer_port "$PORT_WEB"

  ok "terminé"
  exit 0
}

if [ "$STOP_SEULEMENT" -eq 1 ]; then
  etape "Arrêt des serveurs"
  liberer_port "$PORT_API"
  liberer_port "$PORT_WEB"
  ok "terminé"
  exit 0
fi

# ----------------------------------------------------------------------------
# Préparation
# ----------------------------------------------------------------------------

etape "Vérification de l'environnement"

[ -d "$API" ] || echouer "dossier api/ introuvable dans $RACINE"
[ -d "$WEB" ] || echouer "dossier web/ introuvable dans $RACINE"

VERSION_PHP="$("$PHP" -r 'echo PHP_VERSION;' 2>/dev/null)"
ok "PHP $VERSION_PHP — $PHP"

if ! "$PHP" -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'; then
  echouer "PHP 8.2 minimum est requis (Symfony 7.4). Version trouvée : $VERSION_PHP"
fi

ok "npm $("$NPM" -v 2>/dev/null) — $NPM"

if [ ! -d "$API/vendor" ]; then
  etape "Installation des dépendances PHP (première fois, patientez)"
  (cd "$API" && composer install --no-interaction) || echouer "composer install a échoué"
fi

if [ ! -d "$WEB/node_modules" ]; then
  etape "Installation des dépendances front (première fois, patientez)"
  (cd "$WEB" && "$NPM" install --no-fund --no-audit) || echouer "npm install a échoué"
fi

BASE="$API/var/data_dev.db"

if [ "$FRESH" -eq 1 ]; then
  etape "Reconstruction de la base"
  rm -f "$BASE"
fi

if [ ! -f "$BASE" ]; then
  etape "Création de la base et import du classeur"
  (cd "$API" && "$PHP" bin/console doctrine:migrations:migrate --no-interaction) \
    || echouer "la migration a échoué"
  (cd "$API" && "$PHP" bin/console app:import:bilan --no-interaction) \
    || echouer "l'import a échoué"
  ok "35 comptes, 45 projets, 214 activités"
fi

mkdir -p "$LOGS"

etape "Libération des ports $PORT_API et $PORT_WEB"
choisir_port "$PORT_API" "API" PORT_API
choisir_port "$PORT_WEB" "front" PORT_WEB
URL="http://localhost:$PORT_WEB"

# ----------------------------------------------------------------------------
# Démarrage
# ----------------------------------------------------------------------------

trap nettoyer EXIT INT TERM

etape "Démarrage de l'API sur le port $PORT_API"
(cd "$API" && "$PHP" -S "127.0.0.1:$PORT_API" -t public public/index.php) \
  > "$LOGS/api.log" 2>&1 &
PID_API=$!

etape "Démarrage du front sur le port $PORT_WEB"
(cd "$WEB" && API_PORT="$PORT_API" "$NPM" run dev -- --port "$PORT_WEB")   > "$LOGS/web.log" 2>&1 &
PID_WEB=$!

# On attend que les deux répondent plutôt que de dormir une durée arbitraire.
attendre() {
  local url="$1" nom="$2" essais=60

  while [ "$essais" -gt 0 ]; do
    if curl -s -o /dev/null --max-time 2 "$url"; then
      ok "$nom prêt"
      return 0
    fi

    essais=$((essais - 1))
    sleep 1
  done

  return 1
}

attendre "http://127.0.0.1:$PORT_API/api/me" "API" \
  || echouer "l'API n'a pas démarré. Voir $LOGS/api.log"
attendre "$URL" "front" \
  || echouer "le serveur Vite n'a pas démarré. Voir $LOGS/web.log"

# ----------------------------------------------------------------------------
# C'est prêt
# ----------------------------------------------------------------------------

cat <<FIN_MESSAGE

${GRAS}Suivi des activités DI — DSID / ANSD${FIN}

  ${GRAS}$URL${FIN}

  Gestionnaire   admin@ansd.sn         ChangerCeMotDePasse2026
  Agent          doudou.coly@ansd.sn   Ansd2026Provisoire

  L'application demande de changer le mot de passe provisoire
  à la première connexion : c'est normal (10 caractères minimum).

  Journaux : $LOGS/api.log et $LOGS/web.log
  ${GRAS}Ctrl+C${FIN} pour arrêter les deux serveurs.

FIN_MESSAGE

if [ "$OUVRIR" -eq 1 ]; then
  if est_windows; then
    cmd //c start "" "$URL" >/dev/null 2>&1 &
  elif command -v xdg-open >/dev/null 2>&1; then
    xdg-open "$URL" >/dev/null 2>&1 &
  elif command -v open >/dev/null 2>&1; then
    open "$URL" >/dev/null 2>&1 &
  fi
fi

# Reste au premier plan : Ctrl+C déclenche le trap.
wait
