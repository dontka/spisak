# Spisak

Application web de gestion des présences, des équipes et des opérations d’une ONG.

## Prérequis

- PHP 8.2 ou supérieur avec PDO MySQL
- MySQL 8 ou MariaDB
- Composer
- Apache/Laragon ou serveur PHP intégré

## Installation

```bash
composer install
copy .env.example .env
```

Créer la base `spisak`, puis renseigner les paramètres de connexion dans `.env`.

```bash
composer migrate
composer seed
```

Le script de migration n’utilise pas de transaction globale : MySQL effectue un commit implicite lors de l’exécution des instructions DDL comme `CREATE TABLE`.

Pour démarrer l’application en local :

```bash
php -S localhost:8110 -t public public/index.php
```

Ouvrir ensuite `http://localhost:8110`.

## Déploiement en production

Le document racine du serveur web doit être le dossier `public/`. Les dossiers `app/`, `database/`, `cron/`, `storage/` et le fichier `.env` ne doivent jamais être publiquement accessibles. Des fichiers `.htaccess` de protection sont également présents, mais la configuration du virtual host reste obligatoire. Si l’hébergeur impose la racine du projet comme document root, le `.htaccess` racine contient une compatibilité de secours pour servir les assets et les fichiers PWA ; cette configuration reste moins sûre et doit être remplacée par un document root pointant vers `public/` dès que possible.

Préparer le serveur :

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
cp .env.example .env
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Renseigner ensuite `.env` avec :

- `APP_ENV=production` et `APP_DEBUG=false` ;
- une `APP_KEY` aléatoire d’au moins 32 caractères ;
- une `APP_URL`, `WEBAUTHN_ORIGIN` et un domaine WebAuthn en HTTPS ;
- un compte MySQL dédié à l’application, sans utiliser `root` ;
- un serveur SMTP réel et une adresse d’expédition autorisée ;
- `APP_FORCE_HTTPS=true`.
- `SESSION_LIFETIME=315360000` pour conserver la session après la fermeture du navigateur ou de la PWA.

Exemple pour le domaine `afiazone.com` :

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://afiazone.com
APP_FORCE_HTTPS=true
APP_KEY=remplacer-par-une-cle-aleatoire-d-au-moins-32-caracteres

WEBAUTHN_RP_ID=afiazone.com
WEBAUTHN_ORIGIN=https://afiazone.com
```

Si l’application est publiée sur `www.afiazone.com`, choisissez une URL canonique et utilisez-la partout : `APP_URL` et `WEBAUTHN_ORIGIN` doivent reprendre l’origine exacte affichée par le navigateur. Le `WEBAUTHN_RP_ID` peut rester `afiazone.com` si le domaine couvre le sous-domaine `www`.

L’erreur `Variables manquantes : WEBAUTHN_RP_ID` signifie que cette ligne n’existe pas dans le `.env` du serveur. L’erreur `APP_DEBUG doit être false` signifie que `APP_DEBUG` vaut `true` ou n’est pas défini ; ajoutez explicitement `APP_DEBUG=false`. Après modification du `.env`, relancez la commande depuis le répertoire du projet :

```bash
composer check:production
```

Si l’erreur persiste malgré `APP_DEBUG=false` dans `.env`, vérifiez aussi les variables d’environnement définies dans le panneau de l’hébergeur. Une variable `APP_DEBUG=true` configurée au niveau du serveur peut remplacer la valeur du fichier `.env` ; supprimez-la ou remplacez-la par `false`, puis relancez la commande dans un nouveau terminal.

Si `composer migrate` affiche `Class "App\\Core\\Database" not found`, vérifiez que le fichier `app/Core/Database.php` a bien été téléversé sur le serveur, avec exactement cette casse (`Core` avec une majuscule). Depuis la racine du projet, régénérez ensuite l’autoload Composer :

```bash
composer dump-autoload --optimize
composer migrate
```

Sur Linux, les majuscules et minuscules sont sensibles. Les dossiers correspondant aux namespaces doivent donc respecter cette structure : `app/Core/`, `app/Controllers/` et `app/Services/`. Le fichier `composer.json` doit également contenir le mapping `"App\\\\": "app/"`. Si un fichier est absent du serveur, redéployez le dossier `app/` complet avant de relancer ces commandes.

Exécuter les contrôles et migrations depuis la ligne de commande, jamais depuis le navigateur :

```bash
composer check:production
composer migrate
composer seed
```

Le compte administrateur doit être créé avec un `ADMIN_PASSWORD` temporaire défini uniquement pendant le seed, puis ce mot de passe doit être changé après la première connexion. Ne versionnez jamais `.env`, les journaux, les exports ou les photos téléversées.

Planifier également `cron/close_attendance.php` après la fin de la journée de travail et mettre en place des sauvegardes chiffrées de la base de données et du stockage des fichiers.

Après chaque déploiement, vérifier que les fichiers PWA sont bien présents sur le serveur :

```bash
ls -l public/manifest.json public/sw.js public/offline.html public/assets/images/pwa-icon-192.png public/assets/images/pwa-icon-512.png
curl -I https://afiazone.com/manifest.json
curl -I https://afiazone.com/sw.js
```

Le manifeste doit répondre avec `200` et un type JSON (`application/manifest+json` ou `application/json`). Le service worker doit répondre avec `200` et un type JavaScript (`application/javascript` ou `text/javascript`). Si l'un de ces chemins renvoie une page HTML, un contenu vide ou un `404`, le navigateur ne proposera pas l'installation de Spisak. Dans ce cas, configurez le document root sur `.../spisak/public`, ou redéployez les fichiers `public/manifest.json`, `public/sw.js` et `public/offline.html` avec la règle correspondante du [`.htaccess` racine](.htaccess).

## Phase 2 — Authentification

Le seed crée les rôles, les permissions et le compte administrateur à partir de `ADMIN_EMAIL`, `ADMIN_PASSWORD` et `ADMIN_MATRICULE` dans `.env`. Si `ADMIN_PASSWORD` est vide, un mot de passe temporaire est généré et affiché une seule fois.

Routes principales :

- `/login`
- `/forgot-password`
- `/reset-password`
- `/dashboard`
- `/profile`
- `/admin/users`

Les formulaires POST sont protégés par CSRF et les actions sensibles sont enregistrées dans `audit_logs`.

### Mailpit avec Laragon

Configuration locale recommandée :

```dotenv
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_ENCRYPTION=none
```

L’interface Mailpit est généralement disponible sur `http://localhost:8025`. Le lien de réinitialisation est envoyé par e-mail et n’est pas affiché sur la page « Mot de passe oublié ».

### Passkeys / WebAuthn

Spisak prend en charge les passkeys via `web-auth/webauthn-lib`. Elles peuvent utiliser l’empreinte, Face ID, Windows Hello ou le verrouillage de l’appareil. Spisak ne reçoit jamais la donnée biométrique et conserve uniquement une clé publique.

En développement, le domaine et le port sont déduits de l’URL utilisée par le navigateur. Pour un domaine fixe ou la production :

```dotenv
WEBAUTHN_RP_ID=spisak.test
WEBAUTHN_RP_NAME=Spisak
WEBAUTHN_ORIGIN=https://spisak.test
```

L’enregistrement se fait depuis `/profile` et la connexion depuis `/login`. Le mot de passe reste disponible comme solution de secours.

Depuis `/profile`, chaque utilisateur peut également téléverser son image de profil au format JPG, PNG ou WebP (2 Mo maximum). L’image est redimensionnée, renommée de manière aléatoire et conservée hors du dossier public.

## Phase 3 — Référentiels et gestion du personnel

La migration `003_create_personnel_referentials.sql` ajoute le socle métier suivant :

- départements/services ;
- bureaux et bases avec coordonnées GPS et rayon de géofencing ;
- bailleurs ;
- projets avec code, bailleur, dates, budget d’heures et statut ;
- types de personnel : employé, volontaire, consultant, stagiaire et journalier ;
- employés avec identité, matricule, photo, sexe, poste, département, base, contrat, date d’embauche, responsable, e-mail, téléphone et statut ;
- la liste du personnel affiche la photo de profil lorsqu’elle existe, avec un avatar généré à partir des initiales sinon ;
- affectations employés-projets avec période, rôle et allocation en pourcentage, y compris plusieurs périodes historiques par projet ;
- horaires de travail par bureau ou catégorie, avec jours travaillés, pause et tolérance ;
- jours fériés applicables à tous les bureaux ou à une base spécifique ;
- liaison entre un compte utilisateur et un employé, avec unicité d’un compte par employé ;

### Liaison en masse des comptes

La route `/admin/users/bulk-link` permet de créer plusieurs comptes à partir d’employés actifs non liés. Le nom, le matricule et l’e-mail sont récupérés automatiquement de chaque fiche employé. Les employés sans e-mail valide sont signalés et ignorés ; les comptes déjà liés ne sont jamais écrasés. Le rôle et le mot de passe initial sont définis pour la sélection.

### Authentification par téléphone

Les comptes utilisateurs peuvent saisir un numéro national à 10 chiffres ou un numéro congolais international au format `+243XXXXXXXXX` (également `00243XXXXXXXXX`). Spisak convertit ces formats vers le format canonique national avant l’enregistrement dans `users.phone`. La connexion accepte l’e-mail, le matricule ou le téléphone dans l’un de ces formats ; lors d’une liaison employé-compte, le téléphone de la fiche employé est récupéré automatiquement.

### Routes Phase 3

- `/admin/referentials` : départements, bases, bailleurs et projets ;
- `/admin/employees` : liste, recherche, filtres et pagination ;
- `/admin/employees/create` : création d’un employé ;
- `/admin/employees/{id}/show` : dossier détaillé et affectations ;
- `/admin/employees/{id}/badge.pdf` : téléchargement du badge imprimable au format PDF ;
- `/admin/employees/{id}/badge.png` : téléchargement du badge imprimable au format PNG ;
- `/admin/employees/{id}/edit` : modification ;
- `/admin/employees/{id}/assign` : affectation à un projet ;
- `/admin/projects/{id}/assignments` : affectation et mise à jour du personnel d’un projet ;
- `/admin/employees/import` : import Excel `.xlsx` ou CSV.
- `/admin/referentials` : CRUD des horaires de travail et des jours fériés.

### Gestion des rôles, permissions et types

La route `/admin/access` est réservée aux comptes disposant de `users.view`. Elle regroupe :

- le CRUD des rôles utilisateurs, avec protection du rôle `super-admin` et contrôle des rôles encore utilisés ;
- le CRUD des permissions unitaires ;
- l’attribution des permissions à chaque rôle par une matrice de cases à cocher ;
- le CRUD des types de personnel (`personnel_types`), avec contrôle des types encore utilisés par des employés ;
- une pagination indépendante pour les rôles, permissions et types.

Les opérations d’écriture exigent `users.create`, `users.edit`, `personnel.create` ou `personnel.edit` selon l’action. Elles sont protégées par CSRF et journalisées dans `audit_logs`.

#### Nomenclature officielle des permissions

Le système utilise exclusivement les préfixes suivants :

- `dashboard.*` : tableau de bord ;
- `users.*` : comptes utilisateurs ;
- `personnel.*` : employés et référentiels ;
- `attendance.*` : présences, pointages et corrections ;
- `leave.*` : congés ;
- `audit.*` : journal d’audit ;
- `reports.*` : rapports et exports.

Le préfixe `employees.*` n’est pas utilisé. Toute nouvelle permission concernant une fiche employé ou un référentiel doit utiliser `personnel.*`.

### Import et export Excel

L’import accepte désormais les fichiers Excel natifs `.xlsx` ainsi que les fichiers CSV de 10 Mo maximum. Les colonnes obligatoires sont :

```text
matricule;first_name;last_name;job_title;personnel_type
EMP-001;Marie;KABILA;Assistante RH;employe
```

Les types acceptés sont `employe`, `volontaire`, `consultant`, `stagiaire` et `journalier`. Les erreurs sont retournées ligne par ligne sans interrompre les lignes valides.

Des fichiers de test prêts à ouvrir avec Excel sont disponibles dans [exemple-personnel.xlsx](./storage/imports/exemple-personnel.xlsx) et [exemple-personnel.csv](./storage/imports/exemple-personnel.csv).

Depuis `/admin/employees`, le bouton **Exporter .xlsx** génère un classeur Excel contenant le personnel, les types, départements, bases, statuts et coordonnées disponibles. Le bouton d’import accepte `.xlsx` et `.csv`.

Les photos sont contrôlées par MIME réel, limitées à 2 Mo, redimensionnées à 1 200 px maximum, renommées aléatoirement et stockées hors du dossier public dans `storage/uploads/employees`.

### Permissions Phase 3

- `personnel.view`
- `personnel.create`
- `personnel.edit`
- `personnel.import`

Ces permissions sont accordées aux rôles `super-admin` et `rh` par la migration.

## Suite prévue

Les badges employé sont disponibles depuis la fiche détaillée d’un employé (`/admin/employees/{id}/show`) et depuis les actions de la liste `/admin/employees`. Le bouton **Badge PDF** produit une carte A6 paysage imprimable ; le bouton **Badge PNG** produit une image haute résolution. Chaque badge contient l’identité, le matricule, la photo si elle existe et un QR personnel signé. La signature utilise `APP_KEY` ; cette valeur doit être remplacée par une clé aléatoire en production.

Le QR encode une URL d’identification signée par `APP_KEY`. La validation est effectuée côté serveur et nécessite la permission de pointage. Depuis la fiche employé, un administrateur disposant de `personnel.edit` peut révoquer le QR actuel ; la génération d’un nouveau badge crée alors un QR différent. Les QR de site sont générés depuis `/admin/attendance/site-qr`, avec une durée configurable entre 1 et 1 440 minutes et un périmètre au choix : bureau précis ou tous les bureaux.

La liaison compte–employé est disponible depuis `/admin/users/create` et `/admin/users/{id}/edit`. Les affectations sont historisées dans `employee_projects` ; une modification cible une affectation précise et le contrôle des 100 % ne considère que les périodes qui se chevauchent.

## Phase 5 — Tableau de bord

Le tableau de bord `/dashboard` fournit une vue opérationnelle adaptée au rôle et au périmètre de l’utilisateur connecté. Les filtres par période, date spécifique, bureau, département et projet sont appliqués aux indicateurs, graphiques, alertes et listes affichés. Le mode **Date spécifique** permet d’afficher les indicateurs et pointages d’une journée historique précise.

Il comprend :

- les indicateurs du jour : effectif actif, présents, absents, retards, congés et missions ;
- l’évolution des présences sur 7 ou 30 jours ;
- la répartition par statut, département et projet ;
- les alertes de retards répétés, fins de contrats proches et corrections de pointage en attente ;
- les actions rapides vers le pointage, le personnel et les rapports, selon les permissions ;
- le suivi administratif des projets actifs, des employés sans compte, des contrats arrivant à échéance et des corrections à valider ;
- le détail des 20 premiers pointages du jour, classés par priorité opérationnelle.

Les responsables voient uniquement les employés inclus dans leur périmètre : l’employé voit sa propre fiche, le superviseur son équipe, et les rôles de coordination, RH, audit et administration leur périmètre autorisé. Les actions et liens sensibles restent masqués ou protégés par les permissions correspondantes.

## Phase 6 — Rapports et exports

La route `/admin/reports` est accessible aux utilisateurs disposant de `reports.view`. L’export nécessite en plus `reports.export`. Chaque type de rapport est protégé par une permission dédiée : `reports.attendance`, `reports.individual`, `reports.project`, `reports.department`, `reports.absenteeism`, `reports.missions` et `reports.training`. Les résultats restent limités au périmètre de l’utilisateur (rôle, employé lié et supervision).

Rapports disponibles :

- journalier, hebdomadaire et mensuel ;
- individuel ;
- par projet et par département ;
- absentéisme ;
- missions ;
- formations (structure prête, en attente de données de formation).

Chaque rapport peut être consulté dans l’application ou exporté en CSV UTF-8 avec BOM, Excel `.xlsx` mis en forme ou PDF A4 paysage avec en-tête Spisak et pagination. Chaque export est enregistré dans `audit_logs` avec son type, son format et sa période.

## Phase 4 — Présences et pointages

Le guide utilisateur complet est disponible depuis [`/guide`](http://localhost/guide), y compris avant connexion. Il explique les parcours disponibles jusqu’à la Phase 4 et les limites des fonctionnalités encore prévues.

Les migrations `005_create_attendance_module.sql`, `007_qr_administration.sql` et `008_attendance_management_permission.sql` ajoutent les présences quotidiennes, les demandes de correction, les jetons QR temporaires, le mode GPS des bureaux et les paramètres administrables des QR. Le moteur `AttendanceService` calcule le statut, le retard, le départ anticipé et les minutes travaillées en tenant compte des horaires et jours fériés.

Routes disponibles :

- `/attendance` : pointage mobile de l’employé lié à son compte ;
- `/attendance/history` : historique individuel mensuel ;
- `/admin/attendance` : pointage manuel de masse avec filtres date, département, bureau et projet ;
- `/attendance/qr/employee/{id}` : validation du QR personnel présent sur le badge ;
- `/admin/attendance/site-qr` : génération d’un QR de site temporaire ;
- `/attendance/qr/site` : pointage via QR temporaire du site ;
- `/attendance` : le bouton **Scanner le QR du site** permet à l’employé d’ouvrir la caméra de son appareil et de scanner directement le QR affiché par le superviseur ;
- `/admin/employees/{id}/attendance` : historique d’un employé pour les responsables.

Dans `/attendance`, le bouton **Ouvrir le scanner** utilise la caméra arrière pour lire directement le QR du site. Les navigateurs qui ne fournissent pas l’API native `BarcodeDetector` utilisent automatiquement un lecteur QR de secours. Le lien lu est limité au domaine Spisak et le serveur effectue toujours la validation finale du token.

Les corrections de pointage sont demandées depuis l’historique individuel et traitées depuis `/admin/attendance`. Une approbation applique les heures demandées et recalcule automatiquement retard, départ anticipé et durée travaillée.

Lorsqu’un employé scanne un QR de site sans être connecté, Spisak conserve l’URL du QR pendant la connexion puis revient automatiquement vers l’autorisation du site. Un 403 lors du scan indique désormais précisément si le QR est expiré, si le compte n’est pas lié à une fiche employé active ou si le QR appartient à un autre bureau.

La position GPS est récupérée côté navigateur lorsque nécessaire, puis la distance est recalculée côté serveur avec la formule de Haversine. Le script `cron/close_attendance.php` marque les employés absents d’un jour travaillé et signale les départs oubliés.

## Phase 7 - PWA et mode hors-ligne

Spisak est installable depuis un navigateur compatible via [`manifest.json`](public/manifest.json). Le service worker [`sw.js`](public/sw.js) met en cache uniquement les ressources publiques et affiche [`offline.html`](public/offline.html) lorsque le réseau est indisponible ; les pages authentifiées et leurs données ne sont jamais conservées dans le cache. Le bouton d'installation n'est proposé que lorsque le navigateur déclenche `beforeinstallprompt` ; il n'est pas possible de forcer cette invite depuis JavaScript.

Sur `/attendance`, un pointage mobile effectué sans réseau est placé dans une file IndexedDB locale. Il est envoyé automatiquement au retour de la connexion, via Background Sync ou l'événement `online`. Le serveur conserve l'horodatage client, limite son écart à 24 heures dans le passé et 5 minutes dans le futur, et marque le pointage `synced_offline = 1` avec une revue `pending` visible dans le pointage de masse.

L'installation, le GPS et la synchronisation nécessitent HTTPS en production (localhost reste accepté pour le développement). Sur iPhone/iPad, Safari n'affiche pas toujours le bouton d'installation automatique : utilisez **Partager**, puis **Ajouter à l'écran d'accueil** ou **Ouvrir comme app web**. Les notifications Push ne sont pas activées dans cette phase.

#### Compatibilité des anciens téléphones

Les anciens WebView Android peuvent ne pas comprendre certains scripts JavaScript modernes et afficher un arrêt de l'application installée. Spisak détecte alors le navigateur et charge automatiquement [`app-legacy.js`](public/assets/js/app-legacy.js), une version de secours compatible avec les navigateurs plus anciens. Le logiciel reste utilisable en ligne, mais les fonctions PWA avancées (mode hors-ligne, installation automatique et scanner QR par caméra) nécessitent un navigateur/WebView prenant en charge les API correspondantes. Après une mise à jour, désinstallez puis réinstallez l'application pour supprimer l'ancien cache du service worker.

## Structure

- `public/` : seul dossier exposé par le serveur web ;
- `app/` : configuration, cœur MVC, contrôleurs et vues ;
- `database/` : migrations et seeds ;
- `storage/` : logs, uploads et exports hors webroot.
