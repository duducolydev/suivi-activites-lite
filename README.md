# Suivi des activités — Division Informatique (DSID / ANSD)

Application web qui remplace la « Fiche de diligences » de la Division
Informatique. Un écran principal, une grille qui se manipule comme une feuille
Excel : un utilisateur d'Excel doit la prendre en main sans formation.

Spécification : [docs/BRIEF-v1-simple.md](docs/BRIEF-v1-simple.md). Les
décisions qui prévalent sur la version initiale du brief sont rassemblées dans
sa **section 15** — lisez-la avant de modifier le comportement de l'application.

## État de la V1

Les six étapes du plan sont faites : socle et import, grille éditable, tâches,
export Excel, archivage et gestion des comptes, tests et documentation.

Sur les huit critères d'acceptation du §13, **sept sont couverts par des tests
automatisés**. Le huitième — critère 7, l'usage sur portable, tablette et
téléphone — n'a fait l'objet d'aucun travail spécifique : la barre d'outils se
replie et la grille défile horizontalement, mais rien n'a été adapté ni vérifié
pour les petits écrans. C'est le chantier restant avant une mise en service
où des agents consulteraient l'application depuis un téléphone.

---

## Démarrage rapide

```bash
./lancer.sh
```

C'est tout. Le script vérifie PHP et Node, installe les dépendances si besoin,
crée la base et joue l'import au premier lancement, libère les ports, démarre
les deux serveurs et ouvre le navigateur sur <http://localhost:5173>.
`Ctrl+C` arrête l'ensemble.

| Option | Effet |
|---|---|
| `--fresh` | Supprime la base et rejoue l'import avant de démarrer |
| `--no-browser` | Ne pas ouvrir le navigateur |
| `--stop` | Arrête les serveurs et quitte |
| `--port 8001` | Démarre l'API sur un autre port, quand 8000 est pris |

Journaux dans `var-logs/api.log` et `var-logs/web.log`.

> `lancer.sh` tient les serveurs **tant que son terminal reste ouvert**. Le
> fermer les arrête : c'est voulu, `Ctrl+C` doit tout éteindre proprement.
> Pour un poste qui doit rester disponible, lancez-le dans un terminal dédié
> ou passez par un service Windows.

Première connexion avec `ADMIN_EMAIL` / `ADMIN_PASSWORD` du `.env.local`.
L'application impose de changer ce mot de passe provisoire avant de donner
accès au reste : c'est voulu.

---

## Organisation du dépôt

```
api/        Symfony 7.4 LTS — API REST, Doctrine, import du classeur
web/        Vite + React 19 + TypeScript + AG Grid Community
docs/       Brief, classeur de référence, annuaire JSON, prototype
lancer.sh   Démarrage en une commande
```

| Couche | Choix |
|---|---|
| API | Symfony 7.4 LTS, contrôleurs à attributs, pas d'API Platform |
| Authentification | `json_login` + session par cookie |
| Autorisations | Voters, vérification **champ par champ** |
| Base | Doctrine ORM — MySQL 8 en production, SQLite en développement |
| Grille | AG Grid Community 36 |
| Export | ExcelJS, côté navigateur, en import dynamique |
| Dialogues | SweetAlert2, également en import dynamique |

---

## Installation manuelle

### Prérequis

- **PHP 8.2 minimum** (développé sur 8.4), extensions `pdo_mysql`,
  `pdo_sqlite`, `intl`, `mbstring`, `zip`, `gd`, `openssl`
- Composer
- Node.js 20 ou plus
- MySQL 8 en production

### Back

```bash
cd api
composer install
cp .env .env.local
```

Renseignez dans `.env.local` — **jamais dans `.env`, qui est versionné** :

```dotenv
APP_ENV=prod
APP_SECRET=<chaîne aléatoire de 32 caractères>
DATABASE_URL="mysql://utilisateur:motdepasse@127.0.0.1:3306/suivi_activites_di?serverVersion=8.0&charset=utf8mb4"
ADMIN_EMAIL=chef.division@ansd.sn
ADMIN_PASSWORD=<mot de passe initial, à changer à la première connexion>
IMPORT_MOT_DE_PASSE_PROVISOIRE=<provisoire commun aux comptes importés>
```

Puis :

```bash
php bin/console doctrine:migrations:migrate
php bin/console app:import:bilan
```

### Front

```bash
cd web
npm install
npm run build      # produit web/dist/
```

---

## L'import initial

`app:import:bilan` lit `docs/Bilan_Activités_DI_13Nov_2026.xlsx` et
`docs/donnees-initiales-DI.json`, et crée :

| | |
|---|---|
| **35 comptes** | 27 de l'annuaire, 7 trouvés dans le classeur, 1 administrateur |
| **45 projets** | 44 de la feuille S2, plus « S1 2026 » |
| **214 activités** | 159 actives (S2) et 55 archivées d'office (S1) |

La commande affiche un rapport : comptes hors annuaire, identités à confirmer,
dates illisibles, lignes ignorées. Elle est **relançable** — les activités déjà
présentes sont laissées intactes, ce qui permet de corriger la table d'alias
des noms (`App\Service\Import\NormalisateurResponsable`) puis de rejouer.
`--fresh` recrée le schéma avant d'importer.

Les règles de lecture du classeur sont décrites au **§12 du brief** et
verrouillées par `tests/Command/ImportBilanCommandTest.php`.

---

## Avant la mise en service

Trois points bloquants, tous issus de l'import :

1. **Les e-mails sont des placeholders** `prenom.nom@ansd.sn`. Aucun n'a été
   confirmé. Les 34 comptes portent le drapeau `a_verifier`, visible dans la
   page Agents.
2. **Les 34 comptes partagent le même mot de passe provisoire**, celui de
   `IMPORT_MOT_DE_PASSE_PROVISOIRE`. Utilisez la page Agents pour réinitialiser
   chaque compte individuellement : le provisoire généré est affiché une seule
   fois et peut être dicté sans ambiguïté.
3. **Une identité reste à confirmer** : `Moustapha MBENGUE`, qui peut être
   Moustapha DIOP ou Mouhammed MBENGUE mal orthographié. `Abdourahmane` n'a
   qu'un prénom.

---

## Déploiement en production

L'API et le front sont servis par le même hôte, pour rester en même origine :
le cookie de session fonctionne alors sans CORS.

```apache
<VirtualHost *:80>
    ServerName suivi-di.ansd.sn
    DocumentRoot /var/www/suivi-di/web/dist

    # Le front : une application monopage, tout retombe sur index.html
    <Directory /var/www/suivi-di/web/dist>
        AllowOverride None
        Require all granted
        FallbackResource /index.html
    </Directory>

    # L'API, servie par Symfony
    Alias /api /var/www/suivi-di/api/public/index.php
    <Directory /var/www/suivi-di/api/public>
        AllowOverride None
        Require all granted
        FallbackResource /index.php
    </Directory>
</VirtualHost>
```

Côté Symfony, en production :

```bash
cd api
composer install --no-dev --optimize-autoloader
php bin/console cache:clear --env=prod
php bin/console cache:warmup --env=prod
```

Les dossiers `api/var/cache` et `api/var/log` doivent être accessibles en
écriture au compte du serveur web.

---

## Tests

```bash
cd api && php bin/phpunit      # 117 tests : import, droits, tâches, archivage, comptes, authentification
cd web && npm test             # 60 tests : filtrage, regroupement, export Excel, panneaux
cd web && npm run build        # vérification des types + build
```

Les tests PHPUnit utilisent une base SQLite dédiée (`api/var/test.db`),
recréée avant chaque test. Rien à préparer.

Ce que la suite garantit, au-delà du détail :

- **le §12 en entier** — le test d'import lit le vrai classeur et vérifie les
  volumes, la fusion des variantes de noms, la propagation des cellules
  fusionnées, la bannière de section ignorée, la date illisible, et
  l'idempotence d'une seconde exécution ;
- **les droits champ par champ** — un agent reçoit 403 sur l'activité d'un
  collègue comme sur les dates de planification, et un PATCH mêlant un champ
  permis et un champ interdit est refusé en bloc ;
- **l'export** — structure réelle du classeur produit : volets figés, filtres
  automatiques, fusions de la colonne Projet, vraies dates Excel, couleurs.

---

## Points d'attention

### Choix structurants

- **AG Grid Community n'a ni regroupement de lignes, ni master/detail, ni menu
  contextuel** (fonctions Enterprise, payantes). Trois contournements en
  découlent : les groupes par projet et les checklists de tâches sont des
  lignes insérées dans les données et rendues en pleine largeur ; dès qu'un tri
  de colonne est actif, la grille passe en liste plate et un bandeau l'indique ;
  l'historique s'ouvre depuis une colonne d'actions épinglée à droite plutôt
  que par un clic droit. Une licence Enterprise supprimerait les trois.
- **Soft delete** : Doctrine n'en a pas en natif, contrairement à Eloquent. Un
  `SQLFilter` (`App\Doctrine\SoftDeleteFilter`) masque les activités supprimées
  et reste désactivable à la demande.
- **Journal des modifications** : écrit par un listener Doctrine `onFlush`, pas
  par les contrôleurs. Toute modification d'activité y passe, quel que soit le
  chemin emprunté. Les changements de responsables font exception : ils vivent
  dans une entité séparée et sont journalisés par `ActivityPatcher`.
- **Le motif n'est jamais obligatoire** (décision du §15). N'ajoutez pas de
  validation dessus sans relire l'argumentaire.

### Pièges rencontrés, et pourquoi le code est ainsi

- **Le serveur de développement de PHP est mono-thread.** `php -S` traite une
  connexion à la fois et n'a pas de workers sous Windows. Le proxy de Vite est
  donc configuré avec un agent sans keep-alive et `maxSockets: 1`
  ([web/vite.config.ts](web/vite.config.ts)) : sans cela, les requêtes que
  l'application lance en parallèle saturent le serveur, qui refuse les
  connexions suivantes — le proxy renvoie alors des 502 qui ressemblent à tort
  à un problème d'identifiants. Sans incidence en production.
- **`strictPort: true` côté Vite** : si le port 5173 est pris, Vite échoue au
  lieu de glisser sur 5174. On évite ainsi de regarder un serveur resté d'une
  session précédente en croyant voir le code à jour.
- **Barre de données de l'export** : la règle `dataBar` d'ExcelJS n'expose pas
  de couleur dans son typage TypeScript, alors que son générateur XML l'écrit.
  Sans couleur explicite, la balise `<color>` manque et Excel propose de
  « réparer » le classeur — la couleur est donc passée via un cast assumé,
  commenté dans [web/src/export/classeur.ts](web/src/export/classeur.ts).
- **`setUseSchemaEditorApi(true)` dans les tests** : sans lui, `SchemaTool`
  émet une dépréciation, et `failOnDeprecation` est actif dans
  `phpunit.dist.xml` — la suite sortirait en échec.
- **ExcelJS et SweetAlert2 sont chargés en import dynamique** : 927 ko et
  78 ko qui partent dans des fichiers séparés, téléchargés au premier export
  et à la première confirmation.
- **Pool de workers de Vitest fixé à `vmThreads`** : les pools `threads` et
  `forks` de Vitest 5.1.2 échouent sur ce poste — le worker démarre mais le
  contexte du runner n'est jamais posé, et le premier `describe` lève
  « Cannot read properties of undefined (reading 'config') », suites entières
  comprises. C'est un contournement, pas un diagnostic : si une mise à jour de
  Vitest règle la question, retirez `pool` de `vite.config.ts`.
- **`lancer.sh` ne tue que `php.exe` et `node.exe`.** Un port repris par un
  autre programme est signalé et le démarrage s'arrête, plutôt que de couper
  un service qui ne nous appartient pas — Docker Desktop occupe volontiers le
  port 8000.
- **N'installez pas de paquet npm pendant que le serveur Vite tourne.** Sous
  Windows, il verrouille les binaires natifs (`rolldown`, `lightningcss`,
  `@tailwindcss/oxide`) ; npm échoue à nettoyer et laisse `node_modules` dans
  un état incohérent. Arrêtez les serveurs (`./lancer.sh --stop`) d'abord.

---

## Dépannage

| Symptôme | Cause et remède |
|---|---|
| Mot de passe oublié, plus personne ne peut entrer | `php bin/console app:mot-de-passe <email> <nouveau>` depuis `api/`. La réinitialisation par la page Agents exige d'être connecté : cette commande est la porte de secours. |
| « Connexion impossible. Vérifiez que le serveur est démarré. » et `ERR_CONNECTION_REFUSED` dans la console | Les serveurs se sont arrêtés. Relancez `./lancer.sh`. |
| `php` ou `npm` ne répond rien en ligne de commande | Sur le poste de développement, des fichiers vides `C:\WINDOWS\system32\php` et `...\npm` masquent les vrais binaires. Supprimez-les, ou utilisez les chemins complets — c'est ce que fait `lancer.sh`. |
| « Le serveur de l'application ne répond pas » à la connexion | L'API n'écoute pas sur le port 8000. Vérifiez `var-logs/api.log`. |
| `symfony server:start` refuse de démarrer | Le CLI Symfony n'arrive pas à libérer son journal dans `%USERPROFILE%\.symfony5\log`. Supprimez le fichier, ou utilisez `php -S` comme le fait `lancer.sh`. |
| Le port 5173 est déjà pris | `./lancer.sh --stop`, puis relancez. |
| « le port 8000 (API) est occupé par… » | Un autre programme tient le port — Docker Desktop le prend volontiers. Le script refuse de le tuer. Lancez `./lancer.sh --port 8001`, ou libérez le port. |
| La grille affiche une liste plate sans les groupes | Un tri de colonne est actif. Retirez-le pour retrouver le regroupement par projet. |
| L'avancement d'une activité n'est plus modifiable | Elle a au moins une tâche : l'avancement est calculé. Supprimez toutes ses tâches pour reprendre la saisie manuelle. |
| Une activité archivée refuse toute modification | C'est voulu : les archives sont en lecture seule. Restaurez-la d'abord. |
