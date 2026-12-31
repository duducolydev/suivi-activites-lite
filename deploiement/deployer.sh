#!/usr/bin/env bash
#
# Déploiement du Suivi des activités DI sur le serveur Linux.
#
# À exécuter SUR LE SERVEUR, depuis la racine du dépôt :
#
#   cd /opt/suivi_activites && ./deploiement/deployer.sh
#
# Il récupère le code depuis git, reconstruit, migre la base et recharge
# PHP-FPM. Il ne touche jamais à api/.env.local, qui porte les secrets.
#
# Options :
#   --branche <nom>   déploie une autre branche que main
#   --sans-git        ne récupère rien, reconstruit l'état local
#   --import          joue app:import:bilan après les migrations
#                     (premier déploiement seulement)

set -euo pipefail

RACINE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
API="$RACINE/api"
WEB="$RACINE/web"

BRANCHE="main"
AVEC_GIT=1
AVEC_IMPORT=0

while [ "$#" -gt 0 ]; do
  case "$1" in
    --branche) BRANCHE="${2:?--branche attend un nom}"; shift 2 ;;
    --sans-git) AVEC_GIT=0; shift ;;
    --import) AVEC_IMPORT=1; shift ;;
    -h | --help) sed -n '3,17p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 0 ;;
    *) echo "Option inconnue : $1" >&2; exit 2 ;;
  esac
done

if [ -t 1 ]; then
  GRAS=$'\033[1m'; VERT=$'\033[32m'; ROUGE=$'\033[31m'; JAUNE=$'\033[33m'; FIN=$'\033[0m'
else
  GRAS=''; VERT=''; ROUGE=''; JAUNE=''; FIN=''
fi

etape() { printf '%s==>%s %s\n' "$GRAS" "$FIN" "$1"; }
ok() { printf '    %s✓%s %s\n' "$VERT" "$FIN" "$1"; }
alerte() { printf '    %s!%s %s\n' "$JAUNE" "$FIN" "$1"; }
echouer() { printf '%sÉchec :%s %s\n' "$ROUGE" "$FIN" "$1" >&2; exit 1; }

# ---------------------------------------------------------------------------
# Garde-fous : mieux vaut refuser de déployer que publier une instance ouverte
# ---------------------------------------------------------------------------

etape "Vérification de la configuration"

[ -f "$API/.env.local" ] || echouer "$(cat <<'MSG'
api/.env.local est absent.
    Ce fichier porte les secrets et n'est jamais dans git. Créez-le à partir
    de deploiement/env.local.exemple, puis relancez.
MSG
)"

# Lit une variable de .env.local, guillemets retirés.
valeur() {
  sed -n "s/^$1=//p" "$API/.env.local" | tail -1 | tr -d '\r' | sed -E "s/^(['\"])(.*)\1\$/\2/"
}

[ "$(valeur APP_ENV)" = "prod" ] || echouer "api/.env.local doit contenir APP_ENV=prod."

# Une variable oubliée ici ne provoque aucune erreur : Symfony reprend celle
# de api/.env, versionné, donc connue de quiconque lit le dépôt. On exige
# donc qu'elles soient présentes, et différentes de tout exemple publié.
for variable in APP_SECRET DATABASE_URL ADMIN_PASSWORD IMPORT_MOT_DE_PASSE_PROVISOIRE; do
  contenu="$(valeur "$variable")"

  [ -n "$contenu" ] || echouer "$variable est absent ou vide dans api/.env.local."

  case "$contenu" in
    *a_definir_ici* | *a_remplacer* | *MOT_DE_PASSE_BASE* | *ChangeMe* | \
      *ChangerCeMotDePasse2026* | *Ansd2026Provisoire*)
      echouer "$variable contient encore une valeur d'exemple.
    Elle est publiée dans le dépôt : changez-la avant de déployer."
      ;;
  esac
done

case "$(valeur DATABASE_URL)" in
  mysql://*) ;;
  *) echouer "DATABASE_URL doit pointer sur MySQL (mysql://...)." ;;
esac

secret="$(valeur APP_SECRET)"
[ "${#secret}" -ge 32 ] || echouer "APP_SECRET doit faire au moins 32 caractères.
    Engendrez-le : openssl rand -hex 32"

for nom in ADMIN_PASSWORD IMPORT_MOT_DE_PASSE_PROVISOIRE; do
  mdp="$(valeur "$nom")"
  [ "${#mdp}" -ge 10 ] || echouer "$nom doit faire au moins 10 caractères."
done

# Facultative : vide ou absente, le partage des agents reste fermé.
cle_partage="$(valeur CLE_PARTAGE_AGENTS)"
[ -z "$cle_partage" ] || [ "${#cle_partage}" -ge 32 ] \
  || echouer "CLE_PARTAGE_AGENTS doit faire au moins 32 caractères.
    Engendrez-la : openssl rand -hex 32"

ok "api/.env.local présent et renseigné"

# Le serveur peut porter plusieurs versions de PHP pour ses autres
# applications : on vise la 8.4 sans changer celle qui est active par défaut.
PHP="${PHP:-$(command -v php8.4 || command -v php || true)}"
[ -n "$PHP" ] || echouer "PHP est introuvable."

COMPOSER="$(command -v composer || true)"
[ -n "$COMPOSER" ] || echouer "composer est introuvable."

for outil in node npm git; do
  command -v "$outil" >/dev/null 2>&1 || echouer "$outil est introuvable."
done

"$PHP" -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);' \
  || echouer "PHP 8.4 minimum est requis (Doctrine). Version : $("$PHP" -r 'echo PHP_VERSION;')"

node -e 'const [a, b] = process.versions.node.split(".").map(Number); process.exit(a > 22 || (a === 22 && b >= 12) ? 0 : 1)' \
  || echouer "Node 22.12 minimum est requis (Vite 8, Vitest 5). Version : $(node -v)"

ok "PHP $("$PHP" -r 'echo PHP_VERSION;') · Node $(node -v)"

UTILISATEUR_WEB="${UTILISATEUR_WEB:-www-data}"
id -u "$UTILISATEUR_WEB" >/dev/null 2>&1 \
  || echouer "l'utilisateur $UTILISATEUR_WEB n'existe pas. Indiquez celui de PHP-FPM :
    UTILISATEUR_WEB=<nom> ./deploiement/deployer.sh"

en_root() {
  if [ "$(id -u)" -eq 0 ]; then "$@"; else sudo "$@"; fi
}

# ---------------------------------------------------------------------------
# Récupération du code
# ---------------------------------------------------------------------------

if [ "$AVEC_GIT" -eq 1 ]; then
  etape "Récupération de la branche $BRANCHE"

  cd "$RACINE"

  if [ -n "$(git status --porcelain)" ]; then
    git status --short >&2
    echouer "$(cat <<'MSG'
le dépôt contient des modifications locales.
    Un déploiement doit partir d'un état propre, pour que ce qui tourne
    corresponde exactement à un commit. Les fichiers en cause sont listés
    ci-dessus : « M » modifié, « ?? » ajouté. Regardez-les avant de les
    écarter : « git diff », puis « git restore <fichier> » ou « rm ».
MSG
)"
  fi

  # Le remote ne s'appelle pas forcément « origin » : on prend celui que
  # suit la branche, sinon le premier déclaré.
  DEPOT="$(git config --get "branch.$BRANCHE.remote" 2>/dev/null || true)"
  [ -n "$DEPOT" ] || DEPOT="$(git remote | head -1)"
  [ -n "$DEPOT" ] || echouer "aucun remote git n'est configuré sur ce dépôt."

  git fetch --prune "$DEPOT"
  git checkout "$BRANCHE"
  git reset --hard "$DEPOT/$BRANCHE"

  ok "$DEPOT/$BRANCHE — $(git log -1 --format='%h %s (%an, %ar)')"
else
  alerte "récupération git ignorée (--sans-git)"
fi

# ---------------------------------------------------------------------------
# Back
# ---------------------------------------------------------------------------

etape "Droits"

# PHP-FPM doit lire les secrets, les autres comptes du serveur non.
en_root chown "$(id -un):$UTILISATEUR_WEB" "$API/.env.local"
en_root chmod 640 "$API/.env.local"

# api/var appartient au serveur web entre deux déploiements. On le reprend le
# temps de reconstruire le cache, et on le rend quoi qu'il arrive : un échec
# en cours de route ne doit pas laisser le site sans dossier inscriptible.
rendre_var() { en_root chown -R "$UTILISATEUR_WEB:$UTILISATEUR_WEB" "$API/var"; }

mkdir -p "$API/var"
trap rendre_var EXIT
en_root chown -R "$(id -un)" "$API/var"
ok "api/.env.local lisible par $UTILISATEUR_WEB, api/var repris pour la durée du déploiement"

etape "Dépendances PHP"
cd "$API"
"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress
ok "vendor à jour"

etape "Base de données"
"$PHP" bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
ok "migrations appliquées"

if [ "$AVEC_IMPORT" -eq 1 ]; then
  etape "Import initial du classeur"
  "$PHP" bin/console app:import:bilan --no-interaction
fi

etape "Cache Symfony"
"$PHP" bin/console cache:clear --env=prod --no-debug
"$PHP" bin/console cache:warmup --env=prod --no-debug
ok "cache reconstruit"

# ---------------------------------------------------------------------------
# Front
# ---------------------------------------------------------------------------

etape "Construction du front"
cd "$WEB"

# `npm ci` et non `npm install` : il respecte package-lock.json à la lettre,
# donc le serveur reçoit exactement les versions testées.
npm ci --no-audit --no-fund
npm run build

[ -f "$WEB/dist/index.html" ] || echouer "le build n'a pas produit web/dist/index.html."
ok "web/dist reconstruit ($(du -sh "$WEB/dist" | cut -f1))"

# ---------------------------------------------------------------------------
# Rechargement
# ---------------------------------------------------------------------------

etape "Mise en service"
rendre_var
ok "api/var rendu à $UTILISATEUR_WEB"

# Le service qui correspond au PHP employé, pas le premier trouvé.
SERVICE_FPM="${SERVICE_FPM:-php$("$PHP" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')-fpm}"

if en_root systemctl reload "$SERVICE_FPM"; then
  ok "$SERVICE_FPM rechargé"
else
  alerte "$SERVICE_FPM non rechargé : l'ancien code peut rester en mémoire. Rechargez-le à la main."
fi

printf '\n%sDéploiement terminé.%s\n' "$GRAS" "$FIN"
printf '  Commit   : %s\n' "$(cd "$RACINE" && git log -1 --format='%h %s')"
printf '  Vérifiez : curl -s -o /dev/null -w "%%{http_code}\\n" http://10.7.200.41:8090/api/me   (401 attendu)\n\n'
