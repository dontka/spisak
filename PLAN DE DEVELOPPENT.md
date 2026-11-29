# 📋 Plan de développement — HR ONG Manager ave comme nom : Spisak

**Système de gestion des présences d'une ONG** (application web + PWA)

| | |
|---|---|
| **Stack** | PHP 8.2+ natif (sans framework) · MySQL 8 / MariaDB · Bootstrap 5.3 · JavaScript · PWA |
| **Bibliothèques** | Chart.js · DomPDF · PhpSpreadsheet · PHPMailer · Leaflet + OpenStreetMap · html5-qrcode · endroid/qr-code |

---

## Table des matières

1. [Vision et objectifs](#1-vision-et-objectifs)
2. [Périmètre fonctionnel et priorisation](#2-périmètre-fonctionnel-et-priorisation)
3. [Architecture technique](#3-architecture-technique)
4. [Conception de la base de données](#4-conception-de-la-base-de-données)
5. [Plan de développement par phases](#5-plan-de-développement-par-phases)
6. [Planning global](#6-planning-global)
7. [Sécurité](#7-sécurité)


---

## 1. Vision et objectifs

### 1.1 Objectif général
Fournir à l'ONG une application web accessible depuis un ordinateur ou un smartphone (PWA) pour **suivre, contrôler et analyser la présence** du personnel, des participants aux réunions/formations et des agents en mission.

### 1.2 Objectifs spécifiques
- Centraliser les informations du personnel (employés, volontaires, consultants, stagiaires, journaliers).
- Enregistrer les présences par plusieurs modes : manuel, QR Code, GPS, mobile (RFID et biométrie en option).
- Gérer absences, congés et missions de terrain (une mission ≠ une absence).
- Associer les heures prestées aux **projets** et aux **bailleurs**.
- Produire des rapports exportables (PDF, Excel, CSV) pour les RH, le MEAL et les bailleurs.
- Garantir la sécurité, la traçabilité et le fonctionnement même avec une connexion instable.

### 1.3 Utilisateurs cibles

| Profil | Besoin principal |
|---|---|
| Super administrateur | Configurer et contrôler tout le système |
| Responsable RH | Gérer personnel, présences, congés |
| Coordinateur | Superviser plusieurs équipes |
| Chef de projet | Suivre le personnel de son projet |
| Superviseur terrain | Pointer et valider les présences sur le terrain |
| Employé | Pointer, demander un congé, consulter son historique |
| Auditeur | Consulter rapports et historiques (lecture seule) |

---

## 2. Périmètre fonctionnel et priorisation

Méthode **MoSCoW** appliquée aux 10 modules de la présentation.

| # | Module | Priorité | Version |
|---|---|---|---|
| 9 | Utilisateurs et permissions | **Must** | MVP |
| 2 | Gestion du personnel | **Must** | MVP |
| 7 | Projets et départements | **Must** | MVP |
| 3 | Présences et pointages (manuel, QR, mobile) | **Must** | MVP |
| 4 | Absences et congés | **Must** | MVP |
| 1 | Tableau de bord | **Must** | MVP (basique) |
| 5 | Missions de terrain | Should | V1 |
| 6 | Réunions, formations, ateliers | Should | V1 |
| 8 | Rapports et statistiques (exports) | Should | V1 |
| 10 | Notifications et alertes | Should | V1 |
| — | PWA (installation + mode hors-ligne) | Should | V1 |
| 3 | Pointage GPS (géorepérage) | Could | V1 |
| 3 | Badge RFID / biométrique | Could | V2 (si justifié et légalement autorisé) |

> **Livraisons :** **MVP** (≈ semaine 10) → **V1** (≈ semaine 20) → **V2** (évolutions).

---

## 3. Architecture technique

### 3.1 Choix d'architecture
PHP natif organisé en **MVC léger** avec un point d'entrée unique (*front controller*), afin de garder un code propre sans framework.

```
Navigateur / PWA  ──►  public/index.php (front controller)
                          │
                          ├── Router ──► Controller ──► Service (règles métier)
                          │                                │
                          │                                └──► Model (PDO + requêtes préparées)
                          └── View (Bootstrap + templates PHP)
                                                           │
                                                      MySQL (InnoDB, utf8mb4)
```

### 3.2 Structure des dossiers

```
hr-ong-manager/
├── public/                     # Seul dossier exposé par le serveur web
│   ├── index.php               # Front controller
│   ├── .htaccess               # Réécriture d'URL
│   ├── manifest.json           # PWA
│   ├── sw.js                   # Service Worker
│   └── assets/
│       ├── css/
│       ├── js/
│       ├── img/
│       └── vendor/             # Bootstrap, Chart.js, Leaflet, html5-qrcode
├── app/
│   ├── config/                 # config.php, routes.php, permissions.php
│   ├── core/                   # Router, Database, Auth, Csrf, View, Validator, Flash, Mailer
│   ├── controllers/
│   ├── models/
│   ├── services/               # AttendanceService, LeaveService, ReportService...
│   ├── helpers/                # dates, formats, geo (haversine), qr
│   └── views/
│       ├── layouts/            # main.php, auth.php
│       ├── partials/           # navbar, sidebar, flash, pagination
│       └── modules/            # dashboard, employees, attendance, leaves...
├── database/
│   ├── migrations/             # 001_create_users.sql, 002_...
│   └── seeds/                  # Rôles, permissions, types de congés, admin
├── cron/                       # Tâches planifiées (alertes, rapports, clôture)
├── storage/
│   ├── uploads/                # Photos, justificatifs (hors webroot)
│   ├── exports/
│   └── logs/
├── tests/
├── vendor/                     # Composer
├── .env                        # Paramètres sensibles (hors Git)
├── .env.example
├── composer.json
└── README.md
```

### 3.3 Conventions de code
- **PHP 8.2+**, `declare(strict_types=1);`, PSR-12, autoload PSR-4 via Composer.
- **PDO uniquement**, requêtes préparées systématiques.
- Fuseau horaire par défaut : `Africa/Lubumbashi`.
- Dates stockées en UTC ou en heure locale de façon **cohérente** (à décider dès la phase 0, puis ne plus changer).
- Git : branches `main` / `develop` / `feature/*`, commits explicites.
- Interface en **français** (prévoir un fichier de traductions pour une éventuelle version anglaise).

### 3.4 Exemple de configuration (socle)

```php
<?php
// app/core/Database.php
declare(strict_types=1);

namespace App\Core;

use PDO;

final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=utf8mb4',
                $_ENV['DB_HOST'], $_ENV['DB_NAME']
            );
            self::$pdo = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASS'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        }
        return self::$pdo;
    }
}
```

---

## 4. Conception de la base de données

### 4.1 Modèle conceptuel simplifié

```mermaid
erDiagram
    ROLES ||--o{ USERS : "possède"
    EMPLOYEES ||--o| USERS : "a un compte"
    DEPARTMENTS ||--o{ EMPLOYEES : "regroupe"
    OFFICES ||--o{ EMPLOYEES : "affecte"
    EMPLOYEES ||--o{ EMPLOYEE_PROJECTS : "participe"
    PROJECTS ||--o{ EMPLOYEE_PROJECTS : "mobilise"
    DONORS ||--o{ PROJECTS : "finance"
    EMPLOYEES ||--o{ ATTENDANCES : "pointe"
    EMPLOYEES ||--o{ LEAVE_REQUESTS : "demande"
    LEAVE_TYPES ||--o{ LEAVE_REQUESTS : "catégorise"
    PROJECTS ||--o{ MISSIONS : "justifie"
    MISSIONS ||--o{ MISSION_MEMBERS : "implique"
    EMPLOYEES ||--o{ MISSION_MEMBERS : "participe"
    EVENTS ||--o{ EVENT_PARTICIPANTS : "accueille"
    EMPLOYEES ||--o{ NOTIFICATIONS : "reçoit"
```

### 4.2 Liste des tables

| Groupe | Tables |
|---|---|
| Accès | `roles`, `permissions`, `role_permissions`, `users`, `login_attempts` |
| Référentiels | `departments`, `offices`, `donors`, `projects`, `holidays`, `work_schedules` |
| Personnel | `employees`, `employee_projects`, `contracts` |
| Présences | `attendances`, `attendance_corrections`, `break_logs` |
| Congés | `leave_types`, `leave_balances`, `leave_requests`, `leave_attachments` |
| Missions | `missions`, `mission_members`, `mission_reports` |
| Activités | `events`, `event_participants`, `external_participants` |
| Système | `notifications`, `audit_logs`, `settings`, `qr_tokens` |

### 4.3 Tables clés (SQL de référence)

```sql
CREATE TABLE employees (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  matricule       VARCHAR(30)  NOT NULL UNIQUE,
  nom             VARCHAR(80)  NOT NULL,
  postnom         VARCHAR(80),
  prenom          VARCHAR(80),
  sexe            ENUM('M','F') NULL,
  photo           VARCHAR(255) NULL,
  poste           VARCHAR(120) NOT NULL,
  department_id   INT UNSIGNED NOT NULL,
  office_id       INT UNSIGNED NOT NULL,
  manager_id      INT UNSIGNED NULL,                -- responsable hiérarchique
  type_personnel  ENUM('employe','volontaire','consultant','stagiaire','journalier') NOT NULL,
  type_contrat    VARCHAR(50)  NULL,
  date_embauche   DATE         NOT NULL,
  date_fin_contrat DATE        NULL,
  email           VARCHAR(150) NULL,
  telephone       VARCHAR(30)  NULL,
  statut          ENUM('actif','suspendu','sorti') NOT NULL DEFAULT 'actif',
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (department_id) REFERENCES departments(id),
  FOREIGN KEY (office_id)     REFERENCES offices(id),
  FOREIGN KEY (manager_id)    REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE attendances (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_id     INT UNSIGNED NOT NULL,
  work_date       DATE NOT NULL,
  check_in        DATETIME NULL,
  check_out       DATETIME NULL,
  mode_in         ENUM('manuel','qr','gps','mobile','rfid','biometrique') NULL,
  mode_out        ENUM('manuel','qr','gps','mobile','rfid','biometrique') NULL,
  lat_in          DECIMAL(10,7) NULL,
  lng_in          DECIMAL(10,7) NULL,
  lat_out         DECIMAL(10,7) NULL,
  lng_out         DECIMAL(10,7) NULL,
  project_id      INT UNSIGNED NULL,
  worked_minutes  INT UNSIGNED NOT NULL DEFAULT 0,
  late_minutes    INT UNSIGNED NOT NULL DEFAULT 0,
  early_leave_minutes INT UNSIGNED NOT NULL DEFAULT 0,
  status          ENUM('present','retard','absent','conge','mission','ferie','repos') NOT NULL,
  recorded_by     INT UNSIGNED NULL,                -- user ayant saisi (mode manuel)
  synced_offline  TINYINT(1) NOT NULL DEFAULT 0,    -- pointage fait hors-ligne
  note            VARCHAR(255) NULL,
  UNIQUE KEY uq_emp_day (employee_id, work_date),
  FOREIGN KEY (employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE leave_requests (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_id   INT UNSIGNED NOT NULL,
  leave_type_id INT UNSIGNED NOT NULL,
  date_debut    DATE NOT NULL,
  date_fin      DATE NOT NULL,
  nb_jours      DECIMAL(4,1) NOT NULL,
  motif         TEXT NULL,
  statut        ENUM('en_attente','approuve','rejete','annule') NOT NULL DEFAULT 'en_attente',
  validated_by  INT UNSIGNED NULL,
  validated_at  DATETIME NULL,
  commentaire_validation VARCHAR(255) NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (employee_id)   REFERENCES employees(id),
  FOREIGN KEY (leave_type_id) REFERENCES leave_types(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

> Les autres tables suivent le même principe. Les écrire sous forme de **migrations numérotées** dans `database/migrations/`.

### 4.4 Règles métier à figer avant de coder

| Règle | À définir avec l'ONG |
|---|---|
| Horaires de travail | Heure d'arrivée/départ, jours travaillés, horaires par bureau |
| Tolérance de retard | Ex. 10 min avant d'être marqué « retard » |
| Départ anticipé | Seuil de détection |
| Jours fériés | Liste annuelle (table `holidays`) |
| Soldes de congés | Droits annuels par type de contrat, report, acquisition |
| Priorité des statuts | Si congé **et** mission le même jour → qui l'emporte ? |
| Correction de pointage | Qui valide ? Délai maximum ? |
| Personnel journalier | Présence = paiement : règles spécifiques ? |
| Géorepérage | Rayon autorisé autour d'un bureau (ex. 150 m) |

---

## 5. Plan de développement par phases

> Chaque phase contient : **objectif**, **étapes** (cases à cocher pour le suivi), **livrables** et **critères de validation**.

---

### 🔹 Phase 0 — Cadrage et analyse 

**Objectif :** valider précisément le besoin avant d'écrire du code.

**Étapes**
- [ ] Organiser un atelier avec RH, MEAL, direction et un superviseur terrain.
- [ ] Valider la liste des modules et leur priorité (section 2).
- [ ] Figer les règles métier (section 4.4).
- [ ] Recenser les données existantes (fichiers Excel du personnel, listes de projets) à importer.
- [ ] Identifier les contraintes : connexion Internet, smartphones utilisés, hébergement disponible.
- [ ] Vérifier le cadre légal pour les données personnelles et pour la biométrie.
- [ ] Réaliser les **maquettes** des écrans principaux (Figma, Penpot ou papier) : connexion, dashboard, pointage, fiche employé, demande de congé.
- [ ] Rédiger et faire valider le cahier des charges.

**Livrables :** cahier des charges validé, maquettes, liste des règles métier, backlog priorisé.

**Validation :** signature (ou accord écrit) de la direction RH sur le périmètre du MVP.

---

### 🔹 Phase 1 — Environnement et socle technique 

**Objectif :** disposer d'un projet structuré, prêt à accueillir les modules.

**Étapes**
- [ ] Installer l'environnement local (Laragon ou XAMPP : PHP 8.2+, MySQL, Apache, Composer, Git).
- [ ] Créer le dépôt Git et la structure de dossiers (section 3.2).
- [ ] Configurer `composer.json` + autoload PSR-4 ; installer `vlucas/phpdotenv`, `phpmailer/phpmailer`.
- [ ] Configurer `.htaccess` et le **Router** (URL propres, GET/POST, paramètres dynamiques).
- [ ] Créer la classe `Database` (PDO), le système de **vues/layouts**, les **messages flash**.
- [ ] Mettre en place la gestion globale des erreurs et les logs (`storage/logs`).
- [ ] Intégrer Bootstrap 5.3, Bootstrap Icons et créer le **layout principal** (navbar, sidebar responsive, footer).
- [ ] Créer le système de **migrations** (script PHP qui exécute les `.sql` dans l'ordre) et de **seeds**.
- [ ] Créer le fichier `README.md` (installation, commandes).

**Livrables :** squelette fonctionnel avec une page d'accueil, routeur opérationnel, connexion BD, layout responsive.

**Validation :** `git clone` + `composer install` + migration = application qui démarre sur une autre machine.

---

### 🔹 Phase 2 — Authentification, utilisateurs, rôles et permissions 

**Objectif :** sécuriser l'accès avant tout autre module (module 9).

**Étapes**
- [ ] Créer les tables `roles`, `permissions`, `role_permissions`, `users`, `login_attempts`, `audit_logs`.
- [ ] Seeder les 7 rôles : Super admin, RH, Coordinateur, Chef de projet, Superviseur terrain, Employé, Auditeur.
- [x] Définir la **matrice permissions** avec une nomenclature unique : `personnel.*` pour les employés et référentiels, `users.*` pour les comptes, `attendance.*` pour les présences, `leave.*` pour les congés, `audit.*` pour l’audit, `reports.*` pour les rapports et `dashboard.*` pour le tableau de bord.
- [ ] Page de **connexion** (e-mail/matricule + mot de passe) avec `password_hash()` / `password_verify()`.
- [ ] Gestion de session sécurisée (`session_regenerate_id`, cookies `HttpOnly`/`Secure`/`SameSite`, expiration par inactivité).
- [ ] Protection **anti force brute** (blocage temporaire après N échecs).
- [ ] Middleware `Auth::require()` et `Auth::can('permission')` appliqués dans le routeur et les vues.
- [ ] Protection **CSRF** sur tous les formulaires POST.
- [ ] CRUD utilisateurs (créer, activer/désactiver, réinitialiser le mot de passe, assigner un rôle).
- [ ] Page « Mon profil » + changement de mot de passe, mot de passe oublié (e-mail avec jeton à durée limitée).
- [ ] Journal d'audit : connexion, déconnexion, actions sensibles.

**Livrables :** authentification complète, contrôle d'accès par rôle, journal d'audit.

**Validation :** un employé ne peut pas accéder aux URL réservées aux RH, même en les tapant manuellement (test d'accès direct).

---

### 🔹 Phase 3 — Référentiels et gestion du personnel

**Objectif :** disposer de toutes les données de base (modules 2 et 7).

**Étapes**
- [ ] CRUD **Départements / services**.
- [ ] CRUD **Bureaux / bases** (avec latitude, longitude, rayon de géorepérage).
- [ ] CRUD **Bailleurs** et **Projets** (code, nom, bailleur, dates, budget d'heures optionnel, statut).
- [ ] CRUD **Horaires de travail** (par bureau ou par catégorie) et **jours fériés**.
- [ ] CRUD **Employés** : formulaire complet (nom, postnom, matricule, photo, sexe, poste, département, bureau, contrat, date d'embauche, responsable, e-mail, téléphone, statut).
- [ ] Gestion des **types de personnel** : employé, volontaire, consultant, stagiaire, journalier.
- [x] Upload sécurisé de la photo (vérification MIME, taille, renommage, redimensionnement).
- [x] **Affectation à un ou plusieurs projets** (table `employee_projects`, avec dates et % d'affectation).
- [ ] Liste des employés avec **recherche, filtres** (département, projet, bureau, statut) et **pagination**.
- [ ] Fiche employé détaillée (informations, projets, historique — rempli plus tard).
- [ ] **Import Excel/CSV** du personnel existant (PhpSpreadsheet) avec contrôle des erreurs ligne par ligne.
- [ ] Génération du **badge employé** avec QR Code personnel (PDF et PNG imprimable).
- [x] Liaison employé ↔ compte utilisateur.

**Livrables :** référentiels complets, base du personnel importée.

**Validation :** import de 100+ employés réels sans erreur ; recherche et filtres performants.

---

### 🔹 Phase 4 — Présences et pointages — cœur du système

**Objectif :** enregistrer et calculer fiablement les présences (module 3).

#### 4.1 Moteur de calcul (service métier)
- [x] Créer `AttendanceService` avec les règles : heures prestées, retard, départ anticipé, pauses.
- [x] Gérer le statut journalier : présent, retard, absent, congé, mission, férié, repos.
- [x] Appliquer la priorité des statuts définie en phase 0.
- [x] Empêcher les doublons (un enregistrement par employé et par jour — clé unique).
- [ ] Rédiger les **tests unitaires** du moteur de calcul (cas limites : minuit, oubli de départ, tolérance).

#### 4.2 Pointage manuel (superviseur / RH)
- [x] Écran de **pointage de masse** : liste des employés du jour avec boutons Présent / Retard / Absent et heure d'arrivée.
- [x] Enregistrement de l'heure de départ et des pauses.
- [x] Filtrage par équipe, projet ou bureau.

#### 4.3 Pointage mobile (employé)
- [x] Page mobile-first avec gros boutons **« Arrivée »** et **« Départ »**.
- [x] Affichage de l'état du jour et de l'historique personnel.

#### 4.4 Pointage par QR Code
Deux scénarios à implémenter :
- [x] **A. Badge employé** : le superviseur scanne le QR personnel de l'employé (validation HMAC côté serveur).
- [x] **B. QR du site** : un QR affiché au bureau/réunion ; l'employé le scanne avec son téléphone. Le jeton est temporaire et stocké sous forme de hash.
- [x] Table `qr_tokens` (jeton, portée, expiration, usage).

#### 4.5 Pointage par géolocalisation GPS
- [x] Récupération de la position via l'API `navigator.geolocation` (HTTPS obligatoire).
- [x] **Vérification côté serveur** de la distance avec le bureau (formule de Haversine) — ne jamais se fier au contrôle côté client uniquement.
- [x] Enregistrement de la position et du résultat (dans la zone / hors zone).
- [x] Option par bureau : GPS obligatoire, facultatif ou désactivé.

#### 4.6 Corrections et historique
- [x] Demande de **correction de pointage** (oubli, erreur) avec motif.
- [x] Validation / rejet par le responsable ; historique conservé dans `attendance_corrections`.
- [x] Page **historique individuel** (vue mensuelle par statut).
- [ ] Verrouillage des mois clôturés (modification impossible sans droit spécial).

#### 4.7 Tâche automatique de clôture journalière
- [x] Script cron : marquer **absent** les employés sans pointage ni congé/mission/férié, et signaler les départs oubliés.

**Livrables :** pointage manuel, mobile, QR et GPS opérationnels ; moteur de calcul testé.

**Validation :** scénarios de test réels — arrivée à l'heure, retard, oubli de départ, pointage hors zone, double pointage refusé.

---

### 🔹 Phase 5 — Tableau de bord 

**Objectif :** donner une vue d'ensemble immédiate (module 1).

> Une **version avancée** (cartes d'indicateurs) est livrée dès le MVP ; les graphiques sont ajoutés ici.

**Étapes**
- [x] Cartes d'indicateurs : effectif total, présents, absents, retards, en congé, en mission aujourd'hui.
- [x] Taux global de présence et taux d'absentéisme (période sélectionnable).
- [x] Graphiques **Chart.js** : évolution des présences (7/30 jours), répartition par statut, présence par département, présence par projet.
- [x] Liste des **alertes** : retards répétés, fins de contrat proches, demandes en attente de validation.
- [x] **Dashboard adapté au rôle** : l'employé voit ses données, le chef de projet son équipe, la RH tout.
- [x] Filtres (bureau, département, projet, période).
- [x] Optimisation : requêtes agrégées + index SQL (éventuel cache court).

**Livrables :** dashboard par profil.

**Validation :** chiffres du dashboard = chiffres du rapport journalier ; chargement < 2 s avec 500 employés.

---

### 🔹 Phase 6 — Rapports et exports

**Objectif :** produire les rapports exigés par RH, MEAL et bailleurs (module 8).

**Étapes**
- [x] Construire un **moteur de rapports** commun (filtres → requête → jeu de données → export).
- [x] Rapport **journalier** : présents, absents, retards.
- [x] Rapport **hebdomadaire** : évolution des présences.
- [x] Rapport **mensuel** : statistiques et synthèse.
- [x] Rapport **individuel** : historique d'un employé.
- [x] Rapport **par projet** et **par département**.
- [x] Rapport d'**absentéisme** (taux, causes, tendances).
- [x] Rapport des **missions** (personnel mobilisé, durée).
- [ ] Rapport des **formations** (participation).
- [x] Exports **PDF** (DomPDF, en-tête de l'ONG, logo, pagination), **Excel** (PhpSpreadsheet, mise en forme) et **CSV** (UTF-8 avec BOM pour Excel).
- [x] Gestion des **permissions d'export** et traçabilité des exports dans l'audit.
- [ ] Gestion des gros volumes (génération par lots ou en tâche de fond si nécessaire).

**Livrables :** 9 rapports exportables en 3 formats.

**Validation :** les totaux du rapport mensuel concordent avec un calcul manuel sur un échantillon ; PDF et Excel s'ouvrent sans erreur.

---

### 🔹 Phase 7 — Notifications et alertes

**Objectif :** informer automatiquement les bonnes personnes (module 10).

**Étapes**
- [ ] Table `notifications` + **centre de notifications** dans l'application (icône cloche, compteur, marquage lu/non lu).
- [ ] Envoi d'e-mails via **PHPMailer** (SMTP) avec modèles de messages.
- [ ] Événements gérés :
  - [ ] Absence détectée → notification au responsable.
  - [ ] Retard → alerte.
  - [ ] Rappel de pointage (fin de journée / oubli de départ).
  - [ ] Demande de congé soumise / validée / rejetée.
  - [ ] Rappel avant une mission.
  - [ ] Fin de contrat proche (30 / 15 jours).
  - [ ] Rapport périodique envoyé aux responsables.
- [ ] Planification via **cron** (`cron/daily_close.php`, `cron/reminders.php`, `cron/weekly_report.php`).
- [ ] Préférences de notification par utilisateur (e-mail on/off).
- [ ] File d'attente d'e-mails (table) avec réessai en cas d'échec.

**Livrables :** notifications in-app + e-mails + tâches cron.

**Validation :** chaque événement déclenche la notification attendue, une seule fois, au bon destinataire.


### 🔹 Phase 8 — Absences et congés 

**Objectif :** gérer les indisponibilités avec workflow de validation (module 4).

**Étapes**
- [ ] CRUD **types d'absences/congés** : annuel, maladie, maternité, paternité, permission exceptionnelle, absence justifiée / non justifiée, autorisation de sortie.
- [ ] Paramétrage par type : payé ou non, justificatif obligatoire, quota annuel, délai de préavis.
- [ ] **Soldes de congés** : calcul des droits, jours pris, jours restants, report éventuel.
- [ ] Formulaire de **demande de congé** (dates, motif, calcul automatique des jours ouvrés hors fériés et week-ends).
- [ ] Upload de **pièces justificatives** (certificat médical, etc.).
- [ ] **Workflow de validation** : employé → responsable hiérarchique (→ RH si nécessaire) ; approbation/rejet avec commentaire.
- [ ] Contrôle des **chevauchements** (congés déjà approuvés, équipe trop réduite).
- [ ] Répercussion automatique dans `attendances` (statut « congé » sur la période approuvée).
- [ ] Possibilité d'**annuler** une demande (selon son statut).
- [ ] Historique des absences par employé et vue **calendrier d'équipe**.
- [ ] Déclaration d'une **absence justifiée** a posteriori.

**Livrables :** module congés complet avec workflow et soldes.

**Validation :** une demande approuvée met bien à jour le solde **et** la présence quotidienne ; un rejet ne change rien.

---


### 🔹 Phase 9 — Missions de terrain 

**Objectif :** distinguer clairement « en mission » et « absent » (module 5).

**Étapes**
- [ ] Tables `missions`, `mission_members`, `mission_reports`.
- [ ] Formulaire de **déclaration de mission** : projet, lieu, dates de départ et de retour, objectif, responsable de mission, personnel concerné.
- [ ] **Workflow de validation** par le supérieur hiérarchique / coordinateur.
- [ ] Répercussion automatique : statut **« mission »** dans les présences sur toute la période validée.
- [ ] Gestion des **pointages en mission** (GPS sur le lieu de mission, ou confirmation du responsable).
- [ ] **Rapport de mission** (texte + pièces jointes, photos).
- [ ] **Confirmation du retour au bureau** (clôture de mission).
- [ ] Carte **OpenStreetMap / Leaflet** des missions en cours.
- [ ] Liste/filtre des missions par projet, période, statut.

**Livrables :** module missions complet.

**Validation :** un agent en mission validée n'apparaît jamais comme « absent » ; la mission clôturée génère un rapport consultable.

---

### 🔹 Phase 10 — Réunions, formations et ateliers 

**Objectif :** gérer les présences aux activités de l'ONG (module 6).

**Étapes**
- [ ] Tables `events`, `event_participants`, `external_participants`.
- [ ] Création d'une activité : type (réunion, formation, atelier), thème, date, heure, lieu, projet, animateur.
- [ ] Gestion de la **liste des participants** (internes + **externes** : bénéficiaires, partenaires, autorités locales, autres organisations).
- [ ] Marquage des présences : manuel, **QR Code** de la session, ou auto-enregistrement via lien/QR.
- [ ] **Signature électronique** (canvas JavaScript) enregistrée en image.
- [ ] Génération automatique de la **feuille de présence PDF** (DomPDF) avec signatures.
- [ ] **Rapport de participation** (nombre de participants, ventilation par sexe/organisation, taux de présence).
- [ ] Gestion des participants récurrents (import d'une liste depuis Excel).

**Livrables :** module activités + feuille de présence PDF.

**Validation :** feuille de présence PDF conforme aux exigences des bailleurs (en-tête, projet, date, lieu, signatures).

---

### 🔹 Phase 11 — Suivi des heures par projet 

**Objectif :** relier les présences aux projets et bailleurs (module 7, partie suivi).

**Étapes**
- [ ] Imputation des heures prestées selon l'**affectation projet** (répartition en % ou saisie explicite par jour).
- [ ] Vue « **Timesheet** » mensuelle par employé (heures par projet).
- [ ] Calcul des **heures mobilisées par projet** et par bailleur.
- [ ] Identification des ressources humaines mobilisées sur un projet (liste, équivalent temps plein).
- [ ] Alerte en cas d'incohérence (total d'affectation ≠ 100 %, heures > capacité).

**Livrables :** tableaux d'heures par projet, prêts pour les rapports.

**Validation :** les heures cumulées par projet correspondent au total des heures prestées de l'employé.

---

### 🔹 Phase 12 — PWA et mode hors-ligne 

**Objectif :** permettre l'installation sur smartphone et l'usage avec connexion instable.

**Étapes**
- [ ] Créer `manifest.json` (nom, icônes 192/512 px, `display: standalone`, couleurs, `start_url`).
- [ ] Créer `sw.js` (Service Worker) : mise en cache de l'**app shell** (CSS, JS, icônes, pages principales).
- [ ] Page de secours **hors-ligne** (`offline.php`).
- [ ] **File d'attente de pointages hors-ligne** dans IndexedDB : le pointage est enregistré localement avec son horodatage, puis envoyé dès le retour de la connexion (Background Sync ou événement `online`).
- [ ] Côté serveur : accepter l'horodatage client **avec garde-fous** (écart maximal toléré, drapeau `synced_offline = 1`, revue par le superviseur).
- [ ] Bouton/bannière **« Installer l'application »**.
- [ ] Notifications Push (optionnel) via Web Push.
- [ ] Tests sur Android (Chrome) et iOS (Safari), audit **Lighthouse** (score PWA).
- [ ] HTTPS obligatoire (condition d'installation de la PWA, du GPS et de la caméra).

**Exemple minimal de manifest**

```json
{
  "name": "HR ONG Manager",
  "short_name": "HR ONG",
  "start_url": "/dashboard",
  "display": "standalone",
  "background_color": "#ffffff",
  "theme_color": "#0d6efd",
  "icons": [
    { "src": "/assets/img/icon-192.png", "sizes": "192x192", "type": "image/png" },
    { "src": "/assets/img/icon-512.png", "sizes": "512x512", "type": "image/png" }
  ]
}
```

**Exemple minimal de Service Worker**

```javascript
const CACHE = 'hr-ong-v1';
const SHELL = ['/offline', '/assets/css/app.css', '/assets/js/app.js'];

self.addEventListener('install', e =>
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(SHELL))));

self.addEventListener('fetch', e => {
  if (e.request.method !== 'GET') return;
  e.respondWith(
    fetch(e.request).catch(() =>
      caches.match(e.request).then(r => r || caches.match('/offline')))
  );
});
```

**Livrables :** application installable, pointage possible hors-ligne avec synchronisation.

**Validation :** en mode avion, un pointage est enregistré puis synchronisé automatiquement à la reconnexion, sans doublon.

---

### 🔹 Phase 13 — Sécurité, tests et optimisation 

**Objectif :** fiabiliser avant la mise en production.

**Étapes**
- [ ] **Audit de sécurité** selon la checklist de la section 7.
- [ ] Tests fonctionnels complets de chaque module (section 8).
- [ ] Tests de **charge** (ex. 300 pointages simultanés à 8 h 00).
- [ ] Optimisation SQL : `EXPLAIN`, index sur `attendances(work_date)`, `attendances(employee_id, work_date)`, `leave_requests(employee_id, statut)`.
- [ ] Compatibilité navigateurs et appareils (Android bas de gamme, Chrome, Firefox, Safari).
- [ ] Revue de l'**ergonomie mobile** et de l'accessibilité (contrastes, tailles de boutons).
- [ ] Correction des bugs bloquants et majeurs.
- [ ] Mise en place des **sauvegardes** automatiques de la base.

**Livrables :** rapport de tests, liste de bugs corrigés, application stable.

**Validation :** aucun bug bloquant ni majeur ouvert ; checklist sécurité 100 % validée.

---

### 🔹 Phase 14 — Déploiement, formation et passage en production *(≈ 1 semaine)*

**Objectif :** mettre le système entre les mains des utilisateurs.

**Étapes**
- [ ] Choisir l'hébergement (VPS ou mutualisé avec PHP 8.2+, MySQL, HTTPS, accès cron).
- [ ] Configurer le domaine, le **certificat SSL** (Let's Encrypt) et la redirection HTTPS.
- [ ] Déployer : `public/` comme racine web, `.env` de production, `composer install --no-dev`, migrations + seeds.
- [ ] Désactiver l'affichage des erreurs PHP (`display_errors=0`), journaliser uniquement.
- [ ] Configurer les **tâches cron** et les **sauvegardes** (base + `storage/uploads`).
- [ ] Importer les données réelles et créer les comptes.
- [ ] Rédiger la **documentation** : guide administrateur, guide utilisateur par profil, guide d'installation PWA (captures d'écran).
- [ ] **Former** les utilisateurs par profil (RH, superviseurs, employés) ; prévoir un support de démarrage.
- [ ] Période de **suivi renforcé** (2 à 4 semaines) avec correction rapide des anomalies.

**Livrables :** application en production, documentation, utilisateurs formés.

**Validation :** une semaine complète d'utilisation réelle sans incident majeur.

---

### 🚀 Phase 15 — Évolutions (V2, optionnel)

- [ ] Pointage par **badge RFID** (lecteur USB/réseau).
- [ ] **Biométrie** (empreinte/visage) — uniquement après validation légale et consentement.
- [ ] Interface bilingue FR/EN.
- [ ] API REST sécurisée pour intégration (paie, comptabilité, outils MEAL).
- [ ] Authentification à deux facteurs (2FA).
- [ ] Notifications Push et SMS.
- [ ] Module de **calcul de paie/prime de terrain** basé sur les présences.

---

---


### ✅ Définition de « terminé » pour chaque fonctionnalité

Une fonctionnalité est considérée comme terminée lorsque :
- [ ] Elle fonctionne selon la maquette et les règles métier validées.
- [ ] Les permissions sont vérifiées côté serveur.
- [ ] Les entrées sont validées et les sorties échappées.
- [ ] Elle est testée (unitaire si logique métier, manuel sinon) sur ordinateur **et** mobile.
- [ ] Les actions sensibles sont journalisées.
- [ ] Elle est documentée (README ou guide utilisateur).
- [ ] Le code est relu et fusionné dans `develop`.
