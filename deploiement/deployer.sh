#!/usr/bin/env bash
#
# Déploiement du Suivi des activités DI sur le serveur Linux.
#
# À exécuter SUR LE SERVEUR, depuis la racine du dépôt :
#
#   cd /opt/suivi-activites && ./deploiement/deployer.sh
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
    -h | --help) sed -n '3,20p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 0 ;;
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

# `.env` est versionné : ses valeurs sont des exemples publics. Les retrouver
# en production signifierait un compte administrateur au mot de passe connu.
for defaut in 'ChangerCeMotDePasse2026' 'Ansd2026Provisoire'; do
  if grep -q "$defaut" "$API/.env.local"; then
    echouer "api/.env.local contient encore la valeur d'exemple « $defaut ».
    Elle est publiée dans le dépôt : changez-la avant de déployer."
  fi
done

grep -qE '^APP_ENV=prod' "$API/.env.local" \
  || echouer "api/.env.local doit contenir APP_ENV=prod."

grep -qE '^DATABASE_URL=.*mysql://' "$API/.env.local" \
  || echouer "api/.env.local doit pointer DATABASE_URL sur MySQL."

grep -qE '^APP_SECRET=.{32,}' "$API/.env.local" \
  || echouer "APP_SECRET doit faire au moins 32 caractères.
    Engendrez-le : openssl rand -hex 32"

ok "api/.env.local présent et renseigné"

for outil in php composer node npm git; do
  command -v "$outil" >/dev/null 2>&1 || echouer "$outil est introuvable."
done

php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' \
  || echouer "PHP 8.2 minimum est requis (Symfony 7.4). Version : $(php -r 'echo PHP_VERSION;')"

ok "PHP $(php -r 'echo PHP_VERSION;') · Node $(node -v) · $(composer --version | cut -d' ' -f1-3)"

# ---------------------------------------------------------------------------
# Récupération du code
# ---------------------------------------------------------------------------

if [ "$AVEC_GIT" -eq 1 ]; then
  etape "Récupération de la branche $BRANCHE"

  cd "$RACINE"

  if [ -n "$(git status --porcelain)" ]; then
    echouer "$(cat <<'MSG'
le dépôt contient des modifications locales.
    Un déploiement doit partir d'un état propre, pour que ce qui tourne
    corresponde exactement à un commit. Inspectez « git status », puis
    « git checkout -- . » si ces modifications sont à jeter.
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

etape "Dépendances PHP"
cd "$API"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
ok "vendor à jour"

etape "Base de données"
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
ok "migrations appliquées"

if [ "$AVEC_IMPORT" -eq 1 ]; then
  etape "Import initial du classeur"
  php bin/console app:import:bilan --no-interaction
fi

etape "Cache Symfony"
php bin/console cache:clear --env=prod --no-debug
php bin/console cache:warmup --env=prod --no-debug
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
# Droits et rechargement
# ---------------------------------------------------------------------------

etape "Droits sur les dossiers inscriptibles"
UTILISATEUR_WEB="${UTILISATEUR_WEB:-www-data}"

if id -u "$UTILISATEUR_WEB" >/dev/null 2>&1; then
  if [ "$(id -u)" -eq 0 ] || command -v sudo >/dev/null 2>&1; then
    ${SUDO:-sudo} chown -R "$UTILISATEUR_WEB:$UTILISATEUR_WEB" "$API/var"
    ok "api/var appartient à $UTILISATEUR_WEB"
  else
    alerte "droits non modifiés : ni root ni sudo"
  fi
else
  alerte "utilisateur $UTILISATEUR_WEB inconnu : droits non modifiés"
fi

etape "Rechargement de PHP-FPM"
SERVICE_FPM="${SERVICE_FPM:-$(systemctl list-units --type=service --no-legend 'php*-fpm.service' 2>/dev/null | awk '{print $1}' | head -1)}"

if [ -n "$SERVICE_FPM" ]; then
  ${SUDO:-sudo} systemctl reload "$SERVICE_FPM" && ok "$SERVICE_FPM rechargé"
else
  alerte "service PHP-FPM introuvable : rechargez-le à la main"
fi

printf '\n%sDéploiement terminé.%s\n' "$GRAS" "$FIN"
printf '  Commit   : %s\n' "$(cd "$RACINE" && git log -1 --format='%h %s')"
printf '  Vérifiez : curl -s -o /dev/null -w "%%{http_code}\\n" http://localhost/api/me   (401 attendu)\n\n'
