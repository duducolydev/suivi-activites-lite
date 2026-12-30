# Brief Claude Code — Suivi des activités DI · **Version 1 (simple)**

> À placer à la racine du dépôt (ou à copier dans `CLAUDE.md`).
> **Source de données de référence : `Bilan_Activités_DI_13Nov_2026.xlsx`** — feuille `Bilan DI 2026 S2` (159 activités, 44 projets) et feuille `Bilan DI 2026 S1` (55 activités). Elle remplace `donnees-initiales-DI.json` (fiche de février 2025), conservé uniquement comme historique et comme source de l'annuaire des 27 agents et de l'organigramme. `prototype-reference.html` sert de référence fonctionnelle.
> La version complète (organigramme, rôles et permissions paramétrables, Kanban…) est décrite dans `BRIEF-claude-code.md`. Elle viendra **plus tard** : **ne pas l'implémenter maintenant**, mais ne rien faire qui l'empêche.

---

## 1. Objectif

Une application web **très simple** qui **ressemble à une feuille Excel**. Elle remplace la « Fiche de diligences » de la Division Informatique (DSID / ANSD) et permet :

1. aux **agents** de renseigner l'**état d'avancement** de leurs activités (statut, %, observations) ;
2. aux agents d'ajouter des **tâches** à leurs activités, **s'ils le souhaitent** (facultatif) ;
3. d'**exporter** en Excel avec des **filtres** : période, statuts, agents, projets ;
4. d'**archiver** les activités terminées.

Principe directeur : **un seul écran principal, une grille**. Un utilisateur d'Excel doit le prendre en main sans formation.

Langue : **français** (dates `jj/mm/aaaa`, fuseau `Africa/Dakar`).

---

## 2. Stack

| Couche | Choix |
|---|---|
| Front | **React 19** + Vite 8 + TypeScript (le brief disait React 18 ; l'échafaudage Vite installe React 19, qui est la version courante et que supporte AG Grid 36) |
| Grille | **AG Grid Community 36** : édition dans les cellules, tri, filtres de colonne, lignes groupées par projet, sélection multiple, navigation au clavier comme dans Excel. Modules enregistrés explicitement (`AllCommunityModule`), thème via la Theming API, locale `@ag-grid-community/locale` |
| Données | TanStack Query |
| UI autour de la grille | **Tailwind CSS 4** via le plugin Vite (+ quelques composants shadcn/ui : boutons, dialogues, toasts) |
| Export | **ExcelJS**, côté navigateur, à partir des données filtrées. Mise en forme calquée sur la feuille `Bilan DI 2026 S2` |
| Back | **Symfony 7.4 LTS** (API REST, contrôleurs à attributs) + `security-bundle` : authentification `json_login`, **session par cookie** |
| Autorisations | **Voters** Symfony + `#[IsGranted]`, vérification **champ par champ** |
| BD | MySQL 8 via **Doctrine ORM** + `doctrine-migrations-bundle` (SQLite accepté en développement) |
| Lecture du classeur | `phpoffice/phpspreadsheet` |

Rester minimal : pas de Redux, pas de websocket. Un rafraîchissement automatique toutes les 60 s, plus au retour sur l'onglet, suffit.

**Pas d'API Platform.** Une douzaine d'endpoints écrits à la main donnent un contrôle exact sur les droits champ par champ du `PATCH`, ce qui est précisément le point délicat de cette appli. PHP 8.2 minimum (contrainte de Symfony 7.4).

---

## 3. Utilisateurs et droits (2 rôles seulement)

| | **Agent** | **Gestionnaire** (chef de division ou de bureau, admin) |
|---|---|---|
| Se connecter | ✓ | ✓ |
| Voir toutes les activités (lecture) | ✓ | ✓ |
| Modifier **statut, avancement, échéance, motif, observations** | Seulement les activités dont il est **responsable ou en appui** | Toutes |
| Ajouter / modifier / supprimer des **tâches** | Sur ses activités | Toutes |
| Créer, modifier l'intitulé, le projet, les dates de **début** et de **fin**, les responsables | ✗ | ✓ |
| Archiver / restaurer | ✗ | ✓ |
| Gérer les agents (ajouter, désactiver, réinitialiser un mot de passe) | ✗ | ✓ |
| Exporter | ✓ | ✓ |

- Droits **vérifiés côté serveur** par un **Voter** `ActivityVoter` dont l'attribut porte le champ visé (`EDIT_STATUT`, `EDIT_ECHEANCE`, `EDIT_DATES`…). Le front se contente de griser les cellules non modifiables.
- **Connexion** : e-mail + mot de passe, via l'authenticator `json_login` de Symfony et une **session par cookie** (`SameSite=Lax`, front servi par le proxy Vite en développement pour rester en même origine). Les comptes sont créés par un gestionnaire, avec un mot de passe provisoire à changer à la première connexion : un `EventSubscriber` sur `kernel.request` refuse tout appel autre que `change-password` tant que `must_change_password` est vrai. Pas d'inscription libre. Un compte gestionnaire initial est créé à partir du `.env.local`.

---

## 4. L'écran principal : la grille

### 4.1 Colonnes (même ordre que la fiche Excel)

| Colonne | Modifiable par | Éditeur |
|---|---|---|
| ☐ (sélection) | — | case à cocher |
| **Projet** | Gestionnaire | liste avec saisie libre |
| **Activité** | Gestionnaire | texte multiligne |
| **Responsables** | Gestionnaire | multi-sélection d'agents |
| **Appui** | Gestionnaire | multi-sélection d'agents |
| **Date début** | Gestionnaire | sélecteur de date |
| **Date fin** | Gestionnaire | sélecteur de date (fin de la fenêtre planifiée) |
| **Échéance** | Agent concerné / Gestionnaire | sélecteur de date. **Vide sur la plupart des lignes à l'import** : on la laisse vide, chacun peut la renseigner sur ses activités |
| **Statut** | Agent concerné / Gestionnaire | liste : `Non démarré`, `En cours`, `Terminé`, `À renseigner` |
| **Avancement %** | Agent concerné / Gestionnaire | nombre de 0 à 100 avec barre visuelle. Une saisie manuelle à 100 % passe le statut à `Terminé`. **Calculé automatiquement** s'il y a des tâches (voir §5) |
| **Motif** | Agent concerné / Gestionnaire | texte libre : justification d'un retard ou d'un blocage. **Jamais obligatoire** — décision du §15 |
| **Observations** | Agent concerné / Gestionnaire | texte multiligne |
| **Supervision** | Gestionnaire | texte |
| **Tâches** | — | compteur « 2/5 », clic = déplier |
| **Mis à jour** | — | date et auteur de la dernière modification |

### 4.2 Comportement « Excel »
- **Lignes groupées par projet**, repliables, avec le nombre d'activités, l'avancement moyen et le nombre de retards sur la ligne de groupe.
  > **Le regroupement de lignes d'AG Grid est une fonction Enterprise**, payante, alors que le brief impose Community. Il est donc **émulé** : une ligne de synthèse est insérée dans les données avant chaque bloc et rendue en pleine largeur (`isFullWidthRow`). Conséquence assumée : dès qu'un **tri de colonne** est actif, les groupes sont retirés et la grille passe en liste plate — AG Grid trierait sinon les lignes de synthèse avec les activités. Un bandeau l'explique à l'utilisateur. Même contrainte pour les sous-lignes de tâches du §5 : le master/detail est aussi Enterprise.
- Édition par **double-clic, Entrée ou F2**. Validation avec Entrée ou Tab, annulation avec Échap. Navigation aux flèches.
- **Enregistrement automatique** de chaque cellule modifiée (PATCH du champ seul), avec un indicateur discret « Enregistré ✓ » ou « Erreur ». En cas d'erreur, la valeur précédente est restaurée.
- **Coloration** :
  - pastille de couleur par statut ;
  - ligne en **rouge clair** si l'activité est **en retard** : date dépassée et statut différent de `Terminé`. La date de référence est l'`echeance` si elle est renseignée, sinon la `date_fin`. Une activité sans aucune des deux n'est jamais en retard ;
  - cellules non modifiables pour l'utilisateur sur fond légèrement gris.
- Filtre et tri sur **chaque en-tête de colonne**, comme les filtres automatiques d'Excel.
- Première colonne et en-tête **figés**. Largeurs de colonnes ajustables, mémorisées dans le navigateur.
- **Bouton « Mes activités »** (bascule) : n'affiche que les activités où l'utilisateur est responsable ou en appui. Activé par défaut pour un agent.

### 4.3 Barre au-dessus de la grille
- Champ **Recherche** (recherche dans tout le texte).
- Filtres rapides : **Période** (du / au, sur l'échéance), **Statuts** (multi), **Agents** (multi), **Projets** (multi), case **En retard**.
- Bouton **Réinitialiser les filtres**.
- Bouton **Exporter** (§6).
- Pour un gestionnaire, en plus : **+ Activité**, **Archiver la sélection**, **Archiver les terminées affichées**.
- À droite : compteurs cliquables — **Total · En cours · En retard · Terminées · Archivées**.

Les filtres sont conservés dans l'URL : une vue filtrée se partage par lien.

---

## 5. Tâches (facultatives)

- Chaque ligne d'activité peut se **déplier** pour afficher ses tâches, présentées comme une petite checklist. On déplie en cliquant sur le compteur de la colonne **Tâches** (« 2/5 », ou « + » quand il n'y en a aucune).
  > Le master/detail d'AG Grid étant une fonction **Enterprise**, la checklist est rendue comme les lignes de groupe : une ligne insérée dans les données, affichée en **pleine largeur** sous l'activité, dont la hauteur s'adapte au nombre de tâches.
- Une tâche contient :
  - une case **Fait** ;
  - un **intitulé** ;
  - une **échéance** (facultative) ;
  - un **assigné** (facultatif, choisi parmi les responsables ou l'appui de l'activité).
- **Ajout rapide** : une ligne vide « + Ajouter une tâche » en bas, qu'on valide avec Entrée. On supprime une tâche avec une icône de corbeille, après confirmation.
- **Règle d'avancement** :
  - si l'activité a **au moins une tâche**, l'avancement = % de tâches faites, et la cellule Avancement devient non modifiable (infobulle « calculé à partir des tâches ») ;
  - sans tâche, l'avancement reste saisi à la main.
- Quand toutes les tâches sont cochées, afficher une **suggestion** discrète « Passer l'activité en Terminé ? ». La checklist ne change pas le statut automatiquement.
- L'avancement calculé est **écrit en base** (`activities.avancement`), pas seulement recalculé à la lecture : l'export et le journal restent cohérents. Un changement de tâche met donc aussi à jour `updated_at` et `updated_by` de l'activité.
- L'**assigné** est validé côté serveur : confier une tâche à quelqu'un qui n'est ni responsable ni en appui de l'activité est refusé (`422`).

---

## 6. Export Excel

Un clic sur **Exporter** ouvre une boîte de dialogue, **pré-remplie avec les filtres actuels** :
- **Période** : du / au, appliquée à l'**échéance**. Options : *inclure les activités sans échéance*, et raccourcis *Ce mois*, *Ce trimestre*, *Cette année*.
- **Statuts** (multi-sélection, tous par défaut).
- **Agents** (multi-sélection) : activités où l'agent est responsable **ou** en appui.
- **Projets** (multi-sélection).
- **Inclure** : ☐ activités archivées ☐ tâches (une ligne par tâche, en retrait sous son activité).
- Aperçu : « 128 activités seront exportées ».

Fichier `.xlsx` généré (ExcelJS) :
- nom : `Suivi_activites_DI_<du>_<au>_<date d'export>.xlsx` ;
- **titre** en première ligne : « PLANIFICATION DES ACTIVITÉS DE LA DIVISION INFORMATIQUE (DI/DSID) », avec un rappel des filtres et de la date d'export ;
- colonnes : Projet · Activité · Responsables · Appui · **Début · Fin** · Échéance · Statut · Avancement % · Motif · Observations · Supervision · Dernière mise à jour. Début et Fin ont été ajoutées à la liste d'origine : le classeur de référence les porte, les omettre perdrait de l'information déjà saisie ;
- **cellules Projet fusionnées** comme dans la fiche d'origine (la fusion englobe les lignes de tâches du bloc), en-tête en gras sur fond sombre, **en-tête et colonne Projet figés**, filtres automatiques activés, lignes en retard en rouge clair avec texte rouge sombre, **pastilles de statut colorées** aux mêmes teintes que la grille, dates au format date Excel (pas en texte), avancement en **proportion** (0,75 affiché « 75 % », donc calculable en formule) avec barre de données, bordures fines et bandes alternées ;
- **seconde feuille « Synthèse »** : nombre d'activités par statut et par agent.

L'export porte exactement sur les activités qui correspondent aux filtres choisis : ce qui sort du fichier = ce qu'on a demandé.

---

## 7. Archivage

- Réservé aux **gestionnaires** : archiver une activité (menu de ligne), une **sélection**, ou **toutes les activités terminées affichées** (avec confirmation : « Archiver 42 activités terminées ? »).
- Une activité archivée **disparaît de la grille principale**. Un onglet ou une bascule **Archives** affiche la même grille en lecture seule, avec les mêmes filtres et l'export.
- Depuis les Archives, le gestionnaire peut **Restaurer**.
- Chaque activité archivée garde `archived_at` et `archived_by`. Rien n'est supprimé physiquement : la suppression d'une activité est un soft delete, réservé au gestionnaire.

---

## 8. Historique (léger)

- Chaque modification enregistre une ligne de journal : qui, quand, le champ, l'ancienne valeur et la nouvelle valeur. Implémenté par un **listener Doctrine `onFlush`** qui lit le changeset de l'`UnitOfWork` : le journal est alimenté automatiquement, sans que chaque contrôleur ait à y penser.
- Dans la grille, la colonne **Mis à jour** affiche la dernière modification. L'historique complet s'ouvre depuis la **colonne d'actions épinglée à droite** (icône horloge).
  > Le brief prévoyait un clic droit, mais le **menu contextuel d'AG Grid est une fonction Enterprise** : c'est la troisième après le regroupement de lignes et le master/detail. D'où le bouton dédié.

---

## 9. Gestion des agents (écran secondaire, gestionnaires)

Accessible par le bouton **« Gérer les agents »** de l'en-tête. Petite grille : prénom, nom, e-mail, matricule, fonction, rôle (Agent / Gestionnaire), actif. **Tous ces champs se modifient directement dans le tableau** — indispensable, puisque les 34 e-mails issus de l'import sont des placeholders à corriger.

- **Ajouter** un agent. Un mot de passe provisoire de 12 caractères est engendré et affiché **une seule fois**, dans une boîte qui propose de le copier. Il évite `0/O` et `1/l/I` pour pouvoir être dicté sans ambiguïté.
- **Réinitialiser** un mot de passe, selon le même principe.
- **Désactiver** un agent : il ne peut plus se connecter, mais ses activités et son historique sont conservés. C'est la voie recommandée.
- **Supprimer** définitivement un compte (ajouté le 02/12/2026) :
  - un compte **sans aucune trace** — créé par erreur, doublon de l'import — part après une simple confirmation ;
  - un compte **qui a travaillé** déclenche un second dialogue qui **énumère ce qui sera perdu** (activités dont il est responsable, lignes d'historique à son nom, tâches assignées…) et propose la désactivation en alternative. L'API refuse ce cas en `409` tant que `?force=1` n'est pas passé ;
  - impossible de supprimer **son propre compte**, ni le **dernier gestionnaire actif** : on ne se coupe pas l'accès à l'administration.

> Après une suppression forcée, les activités de la personne survivent mais se retrouvent **sans responsable**, et son nom disparaît du journal. C'est la raison d'être du garde-fou.

---

## 10. Modèle de données

```
users(id, nom, prenom, email UNIQUE, matricule VARCHAR NULL UNIQUE, password, fonction NULL,
      role ENUM('agent','gestionnaire'), actif BOOL DEFAULT 1, must_change_password BOOL DEFAULT 1,
      a_verifier BOOL DEFAULT 0, timestamps)

projects(id, nom UNIQUE, timestamps)

activities(id, project_id FK, intitule TEXT,
           date_debut DATE NULL, date_fin DATE NULL, echeance DATE NULL,
           statut ENUM('Non démarré','En cours','Terminé','À renseigner'),
           avancement TINYINT DEFAULT 0, motif VARCHAR NULL, observations TEXT NULL, superviseur VARCHAR NULL,
           source_import VARCHAR NULL, responsable_brut VARCHAR NULL,
           archived_at DATETIME NULL, archived_by FK NULL, updated_by FK NULL, timestamps, deleted_at)

activity_user(activity_id, user_id, role ENUM('responsable','appui'))

tasks(id, activity_id FK, intitule, fait BOOL DEFAULT 0, echeance DATE NULL, assignee_id FK NULL,
      ordre INT, created_by FK, timestamps)

activity_logs(id, activity_id FK, user_id FK, champ, ancienne_valeur TEXT NULL, nouvelle_valeur TEXT NULL, created_at)
```

> - `date_fin` est la fin de la fenêtre planifiée (colonne « date de fin » du classeur) ; `echeance` est la date courte de la colonne « Échéance », renseignée sur **21 lignes** de S2 seulement. **Les deux coexistent, ne pas les fusionner.** La détection du retard et le filtre Période portent sur `echeance`, et à défaut sur `date_fin`.
> - `source_import` vaut `S2 2026` ou `S1 2026` : trace la feuille d'origine.
> - `responsable_brut` conserve le texte exact de la colonne Responsable du classeur (`Aminata NGOM & Moussa & Papa Babacar`), pour pouvoir contrôler la normalisation après coup.
> - Ce schéma est la **cible en base**. Les entités Doctrine sont en PascalCase (`User`, `Activity`, `ActivityUser`, `Task`, `ActivityLog`) mais les tables gardent ces noms en snake_case, via `#[ORM\Table(name: ...)]`.
> - **Pas d'`ENUM` MySQL** : `statut` et `activity_user.role` sont des colonnes `VARCHAR` adossées à des **enums PHP 8.1** (`StatutActivite`, `RoleAssignation`) déclarés avec `enumType:`. On change la liste des statuts sans migration de type.
> - **Doctrine n'a pas de soft delete intégré**, contrairement à Eloquent. `deleted_at` est accompagné d'un `SQLFilter` Doctrine activé par défaut et désactivable explicitement. Pas de dépendance à Gedmo.
> - `created_at` / `updated_at` sont remplis par des **lifecycle callbacks** (`#[ORM\PrePersist]`, `#[ORM\PreUpdate]`).
> - Pour préparer la version 2 : ajouter dès maintenant une colonne `org_unit_id NULL` dans `users` et dans `activities`, sans l'utiliser.

---

## 11. API

```
POST   /api/auth/login   POST /api/auth/logout   POST /api/auth/change-password
GET    /api/me
GET    /api/activities?q=&du=&au=&sans_echeance=1&statuts[]=&agents[]=&projets[]=&late=1&mine=1&archived=0|1
POST   /api/activities                     (gestionnaire)
PATCH  /api/activities/{id}                (un ou plusieurs champs ; droits vérifiés champ par champ)
DELETE /api/activities/{id}                (gestionnaire, soft delete)
POST   /api/activities/archive   {ids[]}   POST /api/activities/restore {ids[]}   (gestionnaire)
GET    /api/activities/{id}/logs
GET    /api/activities/{id}/tasks   POST /api/activities/{id}/tasks
PATCH  /api/tasks/{id}   DELETE /api/tasks/{id}
GET    /api/projects   GET /api/users   POST|PATCH /api/users/{id}   (gestion : gestionnaire)
```

Routes déclarées en **attributs** sur les contrôleurs, préfixe `/api`. Les charges utiles entrantes passent par des **DTO** avec `#[MapRequestPayload]`, ce qui renvoie un `422` et la liste des champs fautifs sans code de validation à écrire. Les réponses sortent par le **Serializer** avec des groupes (`activity:list`, `activity:detail`).

Un seul `GET /api/activities` renvoie toutes les données nécessaires à la grille : responsables, appui, compteur de tâches. ~160 lignes actives : pas besoin de pagination côté serveur. Le filtrage et l'export se font côté client. Les filtres de l'API servent aux autres usages.

---

## 12. Import initial

Une **commande console** `php bin/console app:import:bilan` lit **deux sources**. Elle est idempotente et relançable (`--fresh` pour repartir d'une base vide), afin de pouvoir corriger la normalisation sans tout reconstruire. Les fixtures Doctrine ne servent qu'aux tests.

### 12.1 `Bilan_Activités_DI_13Nov_2026.xlsx`, feuille `Bilan DI 2026 S2` → 159 activités actives

- **Projets** : colonne A, en **cellules fusionnées**. Propager la valeur sur toute la plage fusionnée. 44 projets distincts.
- La **ligne 151** (« ENQUÊTES ET AUTRES ACTIVITES EN COURS ») est une **bannière de section**, pas une activité : l'ignorer. Pour les 10 lignes suivantes, la colonne A porte le nom de l'enquête : la traiter comme un projet.
- **Dates** : « date de début » → `date_debut`, « date de fin » → `date_fin`, « Échéance » → `echeance`. Cellules vides → `NULL`. La ligne *Enquete peche* contient `?????` en date de fin : importer `NULL`.
- **Statut** : `Terminé` (72) / `En cours` (55) / `Non démarré` (32), repris tels quels. Une ligne sans statut devient `À renseigner`.
- **Avancement** : 0, sauf `Terminé` → 100. Le classeur ne porte aucun pourcentage.
- `motif` et `superviseur` restent vides : les colonnes n'existent plus dans le classeur.

### 12.2 Feuille `Bilan DI 2026 S1` → 55 activités, **archivées d'office**

Importées avec `archived_at` = date du seed et `archived_by` = compte gestionnaire initial. La feuille n'a pas de colonne Projet : rattacher ces lignes au projet **« S1 2026 »**. Elle n'a pas de colonne Échéance non plus (`echeance` = `NULL`). Son « N° d'ordre » repart à 1 à chaque bloc de statut : ne pas s'en servir comme identifiant.

### 12.3 `donnees-initiales-DI.json` → l'annuaire seulement

Les 27 agents et la clé `organigramme`. **Les 272 activités de la fiche de février 2025 ne sont pas importées.**

### 12.4 Normalisation de la colonne `Responsable`

C'est du texte libre. Règles, dans l'ordre :

1. Extraire puis retirer le **matricule** entre crochets — `Assiétou DIAGNE [1525]`, `Cheikh Souleymane BADIANE [P5071 ]` — vers `users.matricule`, espaces superflus supprimés.
2. Découper sur `/`, `&`, `,`, ` - `, ` et ` et sur les parenthèses : `Abdou Sarr (Moustapha, Abdoul et Jean Paul Moussa)` donne 4 personnes. **La première citée est `responsable`, les suivantes sont en `appui`** — le classeur n'a plus de colonne Appui.
3. Comparer sans accents ni casse à l'annuaire. **206 références** se résolvent ainsi, dont ces variantes à mapper explicitement :

| Dans le classeur | Compte |
|---|---|
| `Doudoud Coly`, `Doudou Coly`, `Doudou` | Doudou COLY |
| `Mouhamed MBENGUE`, `Mouhamed Mbengue` | Mouhammed MBENGUE |
| `PAPA BABACAR DIOP`, `Papa Babacar` | Pape Babacar DIOP |
| `Badiane` | Cheikh Souleymane BADIANE |
| `Baye Demba` | Baye Demba DIACK |
| `Houleye DIALLO`, `Houlematou` | Houleymatou DIALLO |
| `Abdoul` · `Aminata` · `Moussa` · `Massogui` · `Moustapha` · `Ndeye Anta` | Abdoul NDIAYE · Aminata NGOM · Moussa SOUNG · Massogui CISSE · Moustapha DIOP · Ndeye Anta GUEYE |

4. **`BARI`, `BTDE`, `BDSI`** sont des bureaux, pas des personnes : reporter le sigle dans les observations et laisser l'activité sans responsable. Une seule ligne concernée (*Correction VULNERABILITES / PHP, KENEL*).
5. **7 personnes absentes de l'annuaire** → créer un compte `agent` avec `a_verifier = 1` : **Houleymatou DIALLO** (6 activités), **Maimouna Dia** (2), **Bouna DRAME**, **Jean Paul Moussa**, **Moustapha MBENGUE**, **Aliou B NGOM**, **Abdourahmane**. Soit **34 comptes** au total. `Moustapha MBENGUE` est à confirmer en priorité : ce peut être Moustapha DIOP ou Mouhammed MBENGUE mal orthographié.

### 12.5 Rôles, e-mails, nom et prénom

- Les 5 chefs de l'`organigramme` reçoivent `gestionnaire` : Oumar FALL (DSID), Bourama MANE (DI), Baye Demba DIACK (BDSI), Massogui CISSE (BTDE), Moussa SOUNG (BARI). Les 29 autres sont `agent`.
- E-mails : `prenom.nom@ansd.sn`, **tous marqués `a_verifier`**. Mots de passe provisoires, `must_change_password = 1`.
- L'annuaire ne donne qu'un champ complet (« Abdou DEME »). Règle de découpage : les mots **entièrement en majuscules** forment le nom de famille, le reste le prénom — « Cheikh Souleymane BADIANE » → prénom *Cheikh Souleymane*, nom *BADIANE*. Pour les entrées sans majuscules (« Maimouna Dia »), le dernier mot est le nom.

### 12.6 Ce qui est normal dans les données

- **La colonne Échéance n'est remplie que sur 21 lignes** de S2 : 193 des 214 activités arrivent sans échéance. On laisse les autres vides ; chacun peut renseigner celle de ses activités.
- **13 activités sans responsable** (les 9 lignes du projet SENGEC, *Suivi des indicateurs OCB*, *EDS*, la ligne *Correction VULNERABILITES* dont la cellule ne contient que des sigles de bureau, et 1 ligne de S1) : seul un gestionnaire pourra les modifier jusqu'à ce qu'un responsable y soit rattaché.
- **201 rattachements en responsable et 18 en appui.** L'appui est rare, puisqu'il ne ressort que des cellules citant plusieurs personnes.
- Des activités de S1 **réapparaissent** dans S2 (ODOO, DATA4NOW, CENTIF…). C'est voulu : S1 est l'archive du 1er semestre, S2 la photo courante. **Ne pas dédoublonner.**
- Les libellés contiennent des **retours à la ligne** et des listes à puces (`DATA4NOW (Accès publique)` suivi de `- inteface de…`) : les conserver tels quels, la colonne Activité est multiligne.
- Le projet **RGE-2** apparaît à deux endroits de S2 (lignes 112 et 157) : un seul projet, deux groupes de lignes.
- Des **fautes de frappe** dans les libellés et les noms (`Doudoud`, `plateorme`, `Formaion`, `receuillir`) : reprises telles quelles, pas de correction automatique.

---

## 13. Critères d'acceptation

1. Un agent connecté modifie le statut et l'avancement d'une de ses activités directement dans la grille, sans ouvrir de formulaire. La valeur est enregistrée et toujours là après rechargement.
2. Un agent **ne peut pas** modifier une activité qui n'est pas la sienne, ni dans l'interface ni par un appel API direct (`403`, test).
3. Une `date_fin` antérieure à la `date_debut`, un avancement hors de 0-100, ou un statut hors liste est refusé côté serveur (`422`), avec un message clair. Un agent qui tente de modifier une `date_debut` ou une `date_fin` reçoit `403`, même sur ses propres activités.
4. Un agent ajoute 4 tâches à son activité et en coche 3 : l'avancement affiche 75 % et la cellule n'est plus modifiable. S'il supprime toutes les tâches, la saisie manuelle redevient possible.
5. Un export filtré (période + statut `En cours` + 1 agent + 1 projet) produit un `.xlsx` qui contient **exactement** les activités correspondantes, avec cellules Projet fusionnées, vraies dates Excel et feuille Synthèse.
6. Archiver les terminées affichées les fait disparaître de la grille. Elles apparaissent dans Archives et peuvent être restaurées.
7. La grille reste utilisable sur un portable (≥ 1280 px) et lisible sur tablette. Sur téléphone, il suffit de pouvoir utiliser « Mes activités » et changer un statut.
8. `app:import:bilan` importe **35 comptes** (27 de l'annuaire + 7 trouvés dans le classeur + le compte administrateur du `.env`), **45 projets** (44 de S2 + « S1 2026 ») et **214 activités** sans erreur : 159 actives et 55 archivées. Aucune référence de la colonne Responsable ne reste non résolue, et `responsable_brut` permet de le vérifier ligne par ligne. La commande est **relançable** : une seconde exécution ne crée aucun doublon.

---

## 14. Plan de travail

1. **Socle** : Symfony 7.4 + security-bundle + entités et migrations Doctrine + commande d'import, React + Vite + AG Grid, connexion.
2. **Grille** : affichage groupé par projet, édition des cellules avec enregistrement automatique, droits, retards, filtres, « Mes activités ».
3. **Tâches** : sous-lignes, ajout rapide, avancement automatique.
4. **Export** : boîte de dialogue de filtres, ExcelJS avec mise en forme proche de la fiche et feuille Synthèse.
5. **Archivage + historique + page Agents**.
6. **Tests** (**PHPUnit** + `WebTestCase` pour les droits et la validation, Vitest pour l'export et le calcul d'avancement) et README d'installation.

Avant chaque étape : présenter un court plan, puis implémenter. En cas de doute sur une règle métier, **poser la question** au lieu de supposer.

---

## 15. Décisions arrêtées le 01/12/2026

Ces choix **prévalent** sur les sections d'origine ci-dessus.

1. **Source de données** : le classeur `Bilan_Activités_DI_13Nov_2026.xlsx` est la référence. Feuille S2 active, feuille S1 importée puis archivée, fiche JSON de février 2025 abandonnée sauf pour l'annuaire des agents.
2. **Statuts** : `Non démarré`, `En cours`, `Terminé`, `À renseigner`. `En attente` et `Abandonné` ne sont pas implémentés ; ils pourront être ajoutés plus tard sans migration de données.
3. **Dates** : un agent renseigne l'**échéance** de ses activités ; les dates de **début** et de **fin** restent réservées au gestionnaire. Les échéances vides le restent à l'import.
4. **Comptes manquants** : les 7 personnes présentes dans le classeur mais absentes de l'annuaire reçoivent un compte marqué `a_verifier`.
5. **AG Grid reste en Community.** Trois fonctions du brief sont Enterprise : le regroupement de lignes, le master/detail et le menu contextuel. Les groupes par projet et les checklists de tâches sont donc des lignes insérées dans les données et rendues en pleine largeur (§4.2 et §5), et l'historique s'ouvre depuis une colonne d'actions au lieu d'un clic droit (§8). Passer en Enterprise supprimerait ces contournements mais suppose une licence payante : à arbitrer si le confort d'usage le justifie.
6. **Back en Symfony 7.4 LTS**, pas Laravel : Doctrine ORM à la place d'Eloquent, Voters à la place des Policies, `json_login` à la place de Sanctum, PHPUnit à la place de Pest. Choix de la LTS plutôt que de la 8.1 courante, qui n'est maintenue que 8 mois ; la 7.4 reçoit des correctifs jusqu'en novembre 2028. Le front React / Vite / AG Grid / ExcelJS est inchangé.

### Le motif reste facultatif — tranché le 01/12/2026

La règle « motif obligatoire » du brief d'origine se déclenchait sur `En attente` et `Abandonné`, deux statuts qui n'existent plus. **Décision : le motif est un champ libre, jamais obligatoire.** Aucune validation ne le réclame, quel que soit le statut ou le retard.

La règle envisagée — l'exiger sur une activité en retard — aurait bloqué l'enregistrement sur les 35 lignes déjà en retard à l'import, dont la plupart le sont depuis des mois. Elle aurait transformé une simple mise à jour de statut en corvée, et poussé à saisir n'importe quoi pour passer outre. Si le besoin d'une justification systématique revient, il vaudra mieux le traiter par un rappel visuel dans la grille que par un refus d'enregistrement.
