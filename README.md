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

Le document racine du serveur web doit être le dossier `public/`. Les dossiers `app/`, `database/`, `cron/`, `storage/` et le fichier `.env` ne doivent jamais être publiquement accessibles. Des fichiers `.htaccess` de protection sont également présents, mais la configuration du virtual host reste obligatoire.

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

Exécuter les contrôles et migrations depuis la ligne de commande, jamais depuis le navigateur :

```bash
composer check:production
composer migrate
composer seed
```

Le compte administrateur doit être créé avec un `ADMIN_PASSWORD` temporaire défini uniquement pendant le seed, puis ce mot de passe doit être changé après la première connexion. Ne versionnez jamais `.env`, les journaux, les exports ou les photos téléversées.

Planifier également `cron/close_attendance.php` après la fin de la journée de travail et mettre en place des sauvegardes chiffrées de la base de données et du stockage des fichiers.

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

Les comptes utilisateurs peuvent enregistrer un numéro composé de 10 chiffres dans `users.phone`. La connexion accepte l’e-mail, le matricule ou ce numéro de téléphone. Le numéro est normalisé et unique ; lors d’une liaison employé-compte, le téléphone de la fiche employé est récupéré automatiquement.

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

Le QR encode une URL d’identification préparée pour le futur pointage QR. La validation du jeton devra être appliquée par le module de présences lors de l’implémentation de la Phase 4.

La liaison compte–employé est disponible depuis `/admin/users/create` et `/admin/users/{id}/edit`. Les affectations sont historisées dans `employee_projects` ; une modification cible une affectation précise et le contrôle des 100 % ne considère que les périodes qui se chevauchent.

## Phase 4 — Présences et pointages

Le guide utilisateur complet est disponible depuis [`/guide`](http://localhost/guide), y compris avant connexion. Il explique les parcours disponibles jusqu’à la Phase 4 et les limites des fonctionnalités encore prévues.

La migration `005_create_attendance_module.sql` ajoute les présences quotidiennes, les demandes de correction, les jetons QR temporaires et le mode GPS des bureaux. Le moteur `AttendanceService` calcule le statut, le retard, le départ anticipé et les minutes travaillées en tenant compte des horaires et jours fériés.

Routes disponibles :

- `/attendance` : pointage mobile de l’employé lié à son compte ;
- `/attendance/history` : historique individuel mensuel ;
- `/admin/attendance` : pointage manuel de masse avec filtres date, département, bureau et projet ;
- `/attendance/qr/employee/{id}` : validation du QR personnel présent sur le badge ;
- `/admin/attendance/site-qr` : génération d’un QR de site temporaire ;
- `/attendance/qr/site` : pointage via QR temporaire du site ;
- `/admin/employees/{id}/attendance` : historique d’un employé pour les responsables.

Les corrections de pointage sont demandées depuis l’historique individuel et traitées depuis `/admin/attendance`. Une approbation applique les heures demandées et recalcule automatiquement retard, départ anticipé et durée travaillée.

La position GPS est récupérée côté navigateur lorsque nécessaire, puis la distance est recalculée côté serveur avec la formule de Haversine. Le script `cron/close_attendance.php` marque les employés absents d’un jour travaillé et signale les départs oubliés.

## Structure

- `public/` : seul dossier exposé par le serveur web ;
- `app/` : configuration, cœur MVC, contrôleurs et vues ;
- `database/` : migrations et seeds ;
- `storage/` : logs, uploads et exports hors webroot.
