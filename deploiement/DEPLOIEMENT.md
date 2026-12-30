# Déploiement sur le serveur Linux

Cible : **10.7.200.41**, à côté de `/opt/sisep` et `/opt/forum-ansd`.
Pile : **nginx + PHP-FPM + MySQL 8**, code récupéré par **git**.

Écrit pour la personne qui administre le serveur. Les commandes sont à lancer
en SSH sur la machine, pas sur le poste de développement.

---

## 1. Prérequis à installer une fois

```bash
sudo apt update
sudo apt install -y git nginx mysql-server \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-xml php8.3-mbstring \
  php8.3-zip php8.3-intl php8.3-gd php8.3-curl \
  composer
```

Node.js 20 ou plus — le dépôt Debian est souvent trop ancien :

```bash
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs
```

Vérifiez les versions. **PHP 8.2 est le minimum** (contrainte de Symfony 7.4) :

```bash
php -v && node -v && composer --version
```

---

## 2. La base de données

```bash
sudo mysql
```

```sql
CREATE DATABASE suivi_activites_di
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER 'suivi_di'@'127.0.0.1'
  IDENTIFIED BY 'un_mot_de_passe_solide';

GRANT ALL PRIVILEGES ON suivi_activites_di.* TO 'suivi_di'@'127.0.0.1';
FLUSH PRIVILEGES;
```

> `utf8mb4` n'est pas optionnel : les intitulés du classeur contiennent des
> accents, des apostrophes typographiques et des flèches.

---

## 3. Récupérer le code

```bash
sudo mkdir -p /opt/suivi-activites
sudo chown "$USER:$USER" /opt/suivi-activites

git clone https://github.com/duducolydev/suivi-activites-lite.git /opt/suivi-activites
cd /opt/suivi-activites
```

Si le dépôt est privé, utilisez une **clé de déploiement** plutôt que votre
mot de passe GitHub :

```bash
ssh-keygen -t ed25519 -C "suivi-di@forum20ansansd" -f ~/.ssh/suivi_di -N ""
cat ~/.ssh/suivi_di.pub   # à coller dans Settings → Deploy keys du dépôt
```

```bash
# ~/.ssh/config
Host github-suivi-di
  HostName github.com
  User git
  IdentityFile ~/.ssh/suivi_di
```

```bash
git clone git@github-suivi-di:duducolydev/suivi-activites-lite.git /opt/suivi-activites
```

---

## 4. La configuration locale

```bash
cd /opt/suivi-activites
cp deploiement/env.local.exemple api/.env.local
chmod 600 api/.env.local
nano api/.env.local
```

Renseignez `APP_SECRET`, `DATABASE_URL`, `ADMIN_PASSWORD` et
`IMPORT_MOT_DE_PASSE_PROVISOIRE`.

```bash
openssl rand -hex 32     # pour APP_SECRET
```

> `api/.env` est versionné et ses mots de passe sont donc **publics**. Le
> script de déploiement refuse de démarrer s'il les retrouve dans
> `.env.local` : c'est voulu, une instance au mot de passe connu serait
> ouverte à qui lit le dépôt.

---

## 5. Premier déploiement

```bash
chmod +x deploiement/deployer.sh
./deploiement/deployer.sh --import
```

`--import` joue `app:import:bilan` : **35 comptes, 45 projets, 214 activités**
(159 actives, 55 archivées). Ne le passez qu'une fois — la commande est
relançable sans créer de doublon, mais il n'y a aucune raison de la rejouer.

Le script, dans l'ordre : vérifie la configuration, récupère la branche,
installe les dépendances PHP sans celles de développement, migre la base,
reconstruit le cache Symfony, construit le front avec `npm ci`, ajuste les
droits sur `api/var` et recharge PHP-FPM.

---

## 6. Le vhost nginx

```bash
sudo cp deploiement/nginx.conf /etc/nginx/sites-available/suivi-activites
sudo ln -s /etc/nginx/sites-available/suivi-activites /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

Adaptez dans le fichier : `server_name`, les deux `root`, et la version du
socket PHP-FPM (`php8.3-fpm.sock`).

Vérifiez :

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://localhost/            # 200
curl -s -o /dev/null -w '%{http_code}\n' http://localhost/api/me      # 401
```

Un **401** sur `/api/me` est le bon résultat : l'API répond et refuse un
visiteur non connecté.

---

## 7. Les déploiements suivants

```bash
cd /opt/suivi-activites
./deploiement/deployer.sh
```

C'est tout. Plus de copie de fichiers : le script récupère la branche `main`,
reconstruit et recharge.

| Option | Effet |
|---|---|
| `--branche recette` | Déploie une autre branche |
| `--sans-git` | Reconstruit l'état local sans rien récupérer |
| `--import` | Rejoue l'import du classeur (premier déploiement) |

Le script **refuse de déployer si le dépôt contient des modifications
locales** : ce qui tourne doit correspondre exactement à un commit. Si vous
avez corrigé un fichier directement sur le serveur, reportez la correction
dans le dépôt plutôt que de forcer.

---

## 8. Après la mise en ligne

Trois points hérités de l'import, à traiter avant d'ouvrir l'accès à la
division :

1. **Les 34 e-mails sont des placeholders** `prenom.nom@ansd.sn`, aucun n'est
   confirmé. Ils portent le drapeau « à vérifier » dans la page Agents.
2. **Les 34 comptes partagent le même mot de passe provisoire.** Réinitialisez
   chaque compte depuis la page Agents : le provisoire engendré s'affiche une
   seule fois et se dicte sans ambiguïté.
3. **Une identité reste à confirmer** : `Moustapha MBENGUE`, qui peut être
   Moustapha DIOP ou Mouhammed MBENGUE mal orthographié.

### Sauvegarde

```bash
# Dans une tâche cron quotidienne
mysqldump --single-transaction suivi_activites_di \
  | gzip > /var/sauvegardes/suivi-di-$(date +\%F).sql.gz
```

Le code n'a pas besoin d'être sauvegardé : il est dans git. La base, si.

### Dépannage

| Symptôme | Cause et remède |
|---|---|
| `api/.env.local est absent` | Reprenez l'étape 4. |
| `contient encore la valeur d'exemple` | Un mot de passe d'exemple, public, est resté dans `.env.local`. Changez-le. |
| `le dépôt contient des modifications locales` | `git status` sur le serveur, puis `git checkout -- .` si elles sont à jeter. |
| 502 Bad Gateway | PHP-FPM ne tourne pas, ou le chemin du socket dans le vhost ne correspond pas à la version installée. `systemctl status php8.3-fpm`. |
| 500 sur `/api/...` | `tail -n 50 api/var/log/prod.log`. Le plus souvent : `api/var` non inscriptible par `www-data`. |
| Page blanche, console 404 sur `/assets/...` | `web/dist` n'a pas été reconstruit, ou le `root` du vhost ne pointe pas dessus. |
| Mot de passe oublié, plus personne n'entre | `php bin/console app:mot-de-passe <email> <nouveau>` depuis `api/`. |
