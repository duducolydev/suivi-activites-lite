# Déploiement sur le serveur Linux

Cible : **10.7.200.41**, à côté de `/opt/sisep` et `/opt/forum-ansd`.
Pile : **nginx + PHP-FPM + MySQL 8.4**, code récupéré par **git**.

Écrit pour la personne qui administre le serveur. Les commandes sont à lancer
en SSH sur la machine, pas sur le poste de développement.

---

## 1. Prérequis à installer une fois

Le serveur est sous **Ubuntu 26.04**, dont les dépôts fournissent tout ce qu'il
faut : PHP 8.5, Node.js 22, MySQL 8.4, Composer et nginx.

```bash
sudo apt update
sudo apt install -y git nginx unzip curl mysql-server \
  php8.5-fpm php8.5-cli php8.5-mysql php8.5-xml php8.5-mbstring \
  php8.5-zip php8.5-intl php8.5-gd php8.5-curl \
  composer nodejs npm
```

Vérifiez les versions. Les minimums sont **PHP 8.4** (exigé par Doctrine) et
**Node.js 22.12** (exigé par Vite et Vitest) :

```bash
php -v && node -v && composer --version && mysql --version
```

Le **port 80 est tenu par Docker** (`docker-proxy`), pour une autre application
du serveur. Celle-ci écoute donc sur le **port 8090** (le 8080 est pris lui aussi). Vérifiez qu'il est libre :

```bash
sudo ss -ltnp | grep ':8090 '      # ne doit rien afficher
```

S'il est pris, choisissez-en un autre et reportez-le dans les deux lignes
`listen` du vhost, à l'étape 6.

nginx est installé avec un site par défaut réglé sur le port 80 : il ne peut
pas démarrer tant qu'on ne l'a pas désactivé. L'étape 6 s'en charge.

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
sudo mkdir -p /opt/suivi_activites
sudo chown "$USER:$USER" /opt/suivi_activites

git clone https://github.com/duducolydev/suivi-activites-lite.git /opt/suivi_activites
cd /opt/suivi_activites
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
git clone git@github-suivi-di:duducolydev/suivi-activites-lite.git /opt/suivi_activites
```

---

## 4. La configuration locale

```bash
cd /opt/suivi_activites
cp deploiement/env.local.exemple api/.env.local
chmod 600 api/.env.local
nano api/.env.local
```

`chmod 600` protège les secrets pendant que vous les saisissez. Le script de
déploiement ouvre ensuite le fichier au seul groupe `www-data`, sans quoi
PHP-FPM ne pourrait pas le lire.

Renseignez `APP_SECRET`, `DATABASE_URL`, `ADMIN_PASSWORD` et
`IMPORT_MOT_DE_PASSE_PROVISOIRE`.

```bash
openssl rand -hex 32     # pour APP_SECRET
```

> `api/.env` est versionné et ses mots de passe sont donc **publics**. Le
> script de déploiement refuse de démarrer s'il les retrouve dans
> `.env.local`, ou si une variable y manque : c'est voulu, une instance au mot
> de passe connu serait ouverte à qui lit le dépôt.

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
droits et recharge PHP-FPM. Il demande votre mot de passe `sudo` pour ces deux
dernières étapes.

---

## 6. Le vhost nginx

```bash
sudo cp deploiement/nginx.conf /etc/nginx/sites-available/suivi-activites
sudo ln -s /etc/nginx/sites-available/suivi-activites /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default      # il réclame le port 80
sudo nginx -t && sudo systemctl restart nginx
```

Adaptez au besoin la copie dans `/etc/nginx/sites-available/`, pas celle du
dépôt : `listen`, `server_name`, les deux `root`, et la version du
socket PHP-FPM (`php8.5-fpm.sock`).

Vérifiez :

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://10.7.200.41:8090/            # 200
curl -s -o /dev/null -w '%{http_code}\n' http://10.7.200.41:8090/api/me      # 401
```

Un **401** sur `/api/me` est le bon résultat : l'API répond et refuse un
visiteur non connecté. Utilisez bien l'adresse déclarée dans `server_name` :
`localhost` peut tomber sur un autre site du serveur.

Si la page s'ouvre depuis le serveur mais pas depuis un poste de la division,
le pare-feu bloque sans doute le port :

```bash
sudo ufw status                  # « inactive » : rien à faire ici
sudo ufw allow 8090/tcp
```

---

## 7. Les déploiements suivants

```bash
cd /opt/suivi_activites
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

### Partager la liste des agents avec une autre application

`GET /api/partage/agents` renvoie le matricule, le nom, le prénom et le statut
(`actif` ou `inactif`) de tous les agents, en lecture seule. L'accès se fait par une clé, sans compte, et cette
clé n'ouvre rien d'autre. Tant qu'elle n'est pas définie, la route répond 401.

```bash
openssl rand -hex 32             # la clé, à transmettre par un canal privé
nano api/.env.local              # CLE_PARTAGE_AGENTS=<la clé>
```

La clé est prise en compte dès l'enregistrement. Vérifiez :

```bash
curl -H "Authorization: Bearer <la clé>" http://10.7.200.41:8090/api/partage/agents
```

```json
{"agents":[{"matricule":"0000","nom":"NOM","prenom":"Prénom","statut":"actif"}]}
```

Pour retrouver un agent par son matricule (404 si aucun agent ne le porte) :

```bash
curl -H "Authorization: Bearer <la clé>" http://10.7.200.41:8090/api/partage/agents/0000
```

```json
{"agent":{"matricule":"0000","nom":"NOM","prenom":"Prénom","statut":"actif"}}
```

Depuis un navigateur, ouvrez simplement l'une de ces adresses : une fenêtre
demande un identifiant (libre, par exemple `agents`) et un mot de passe, qui
est la clé.

`matricule` vaut `null` quand la fiche de l'agent n'en porte pas : complétez-la
depuis la page Agents. Pour révoquer l'accès, changez la clé ou videz-la.

> Le site est servi en HTTP : la clé circule en clair. N'utilisez cette route
> que depuis le réseau interne, et d'un serveur plutôt que d'un navigateur.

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
| `contient encore une valeur d'exemple` | Un mot de passe d'exemple, public, est resté dans `.env.local`. Changez-le. |
| `le dépôt contient des modifications locales` | Le script liste les fichiers en cause. Regardez-les, puis `git restore <fichier>` (modifié) ou `rm` (ajouté) s'ils sont à jeter. |
| 502 Bad Gateway | PHP-FPM ne tourne pas, ou le chemin du socket dans le vhost ne correspond pas à la version installée. `systemctl status php8.5-fpm`. |
| 500 sur `/api/...` | `sudo tail -n 50 /var/log/nginx/suivi-activites.error.log` : les erreurs de l'application y sont écrites. Causes courantes : base injoignable, `api/var` non inscriptible par `www-data`. |
| Page blanche, console 404 sur `/assets/...` | `web/dist` n'a pas été reconstruit, ou le `root` du vhost ne pointe pas dessus. |
| Mot de passe oublié, plus personne n'entre | `bin/console app:mot-de-passe <email> <nouveau>` depuis `api/`, avec `sudo -u www-data php`. |
