<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
$config = require dirname(__DIR__) . '/app/config/config.php';

use App\Core\Database;

$pdo = Database::connection($config);
$roles = [
    ['Super administrateur', 'super-admin', 'Accès complet au système'],
    ['Responsable RH', 'rh', 'Gestion du personnel, présences et congés'],
    ['Coordinateur', 'coordinateur', 'Supervision de plusieurs équipes'],
    ['Chef de projet', 'chef-projet', 'Suivi du personnel d’un projet'],
    ['Superviseur terrain', 'superviseur-terrain', 'Pointage et validation sur le terrain'],
    ['Employé', 'employe', 'Pointage et consultation personnelle'],
    ['Auditeur', 'auditeur', 'Consultation en lecture seule'],
];
$permissions = [
    ['dashboard.view', 'Consulter le tableau de bord'], ['users.view', 'Consulter les utilisateurs'], ['users.create', 'Créer des utilisateurs'], ['users.edit', 'Modifier et désactiver des utilisateurs'], ['audit.view', 'Consulter le journal d’audit'], ['attendance.view', 'Consulter les présences'], ['attendance.create', 'Saisir des présences'], ['attendance.correct', 'Corriger des pointages'], ['attendance.manage', 'Gérer le pointage de masse, les QR de site et les paramètres de présence'], ['leave.view', 'Consulter les congés'], ['leave.create', 'Créer une demande de congé'], ['leave.approve', 'Valider les congés'], ['reports.export', 'Exporter les rapports'],
];

$permissions = array_merge($permissions, [
    ['guide.view', 'Consulter le guide utilisateur'],
    ['reports.view', 'Consulter les rapports'], ['reports.attendance', 'Rapports de presence'],
    ['reports.individual', 'Rapports individuels'], ['reports.project', 'Rapports par projet'],
    ['reports.department', 'Rapports par departement'], ['reports.absenteeism', 'Rapports d absenteisme'],
    ['reports.missions', 'Rapports de missions'], ['reports.training', 'Rapports de formations'],
    ['personnel.delete', 'Supprimer des fiches employe'], ['users.delete', 'Supprimer des comptes utilisateur'],
]);

$roleIds = [];
$roleStatement = $pdo->prepare('INSERT INTO roles (name, slug, description) VALUES (:name, :slug, :description) ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description)');
foreach ($roles as [$name, $slug, $description]) {
    $roleStatement->execute(['name' => $name, 'slug' => $slug, 'description' => $description]);
    $find = $pdo->prepare('SELECT id FROM roles WHERE slug = :slug');
    $find->execute(['slug' => $slug]);
    $roleIds[$slug] = (int) $find->fetchColumn();
}

$permissionIds = [];
$permissionStatement = $pdo->prepare('INSERT INTO permissions (name, description) VALUES (:name, :description) ON DUPLICATE KEY UPDATE description = VALUES(description)');
foreach ($permissions as [$name, $description]) {
    $permissionStatement->execute(['name' => $name, 'description' => $description]);
    $find = $pdo->prepare('SELECT id FROM permissions WHERE name = :name');
    $find->execute(['name' => $name]);
    $permissionIds[$name] = (int) $find->fetchColumn();
}

$allPermissions = array_keys($permissionIds);
$rolePermissionStatement = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (:role_id, :permission_id)');
foreach ($roleIds as $slug => $roleId) {
    $granted = match ($slug) {
        'super-admin' => $allPermissions,
        'rh' => $allPermissions,
        'coordinateur' => ['dashboard.view', 'users.view', 'attendance.view', 'attendance.create', 'attendance.correct', 'attendance.manage', 'leave.view', 'leave.approve', 'reports.view', 'reports.export', 'reports.attendance', 'reports.project', 'reports.department', 'reports.absenteeism', 'reports.missions'],
        'chef-projet' => ['dashboard.view', 'users.view', 'attendance.view', 'leave.view', 'reports.view', 'reports.export', 'reports.attendance', 'reports.individual', 'reports.project'],
        'superviseur-terrain' => ['dashboard.view', 'attendance.view', 'attendance.create', 'attendance.correct', 'attendance.manage', 'leave.view', 'reports.view', 'reports.attendance', 'reports.individual'],
        'employe' => ['dashboard.view', 'attendance.view', 'attendance.create', 'leave.view', 'leave.create', 'reports.view', 'reports.individual'],
        'auditeur' => ['dashboard.view', 'users.view', 'audit.view', 'attendance.view', 'leave.view', 'reports.view', 'reports.export', 'reports.attendance', 'reports.individual', 'reports.project', 'reports.department', 'reports.absenteeism', 'reports.missions', 'reports.training'],
        default => [],
    };
    foreach ($granted as $permission) {
        $rolePermissionStatement->execute(['role_id' => $roleId, 'permission_id' => $permissionIds[$permission]]);
    }
}

foreach ($roleIds as $roleId) {
    $rolePermissionStatement->execute(['role_id' => $roleId, 'permission_id' => $permissionIds['guide.view']]);
}

$email = strtolower((string) ($_ENV['ADMIN_EMAIL'] ?? 'admin@spisak.local'));
$password = (string) ($_ENV['ADMIN_PASSWORD'] ?? '');
$generated = false;
if ($password === '') {
    $password = rtrim(strtr(base64_encode(random_bytes(15)), '+/', '-_'), '=');
    $generated = true;
}
$adminMatricule = trim((string) ($_ENV['ADMIN_MATRICULE'] ?? 'ADMIN-001'));
$userCheck = $pdo->prepare('SELECT id, email, matricule FROM users WHERE email = :email OR matricule = :matricule ORDER BY CASE WHEN email = :email_priority THEN 0 ELSE 1 END LIMIT 1');
$userCheck->execute(['email' => $email, 'matricule' => $adminMatricule, 'email_priority' => $email]);
$existingUser = $userCheck->fetch();
if (!$existingUser) {
    $insert = $pdo->prepare('INSERT INTO users (role_id, matricule, email, full_name, password_hash, status) VALUES (:role_id, :matricule, :email, :full_name, :password_hash, \'active\')');
    $insert->execute(['role_id' => $roleIds['super-admin'], 'matricule' => $_ENV['ADMIN_MATRICULE'] ?? 'ADMIN-001', 'email' => $email, 'full_name' => 'Administrateur système', 'password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
    echo "Compte administrateur créé : {$email}\n";
    if ($generated) {
        echo "Mot de passe temporaire (à changer après connexion) : {$password}\n";
    }
} else {
    $update = $pdo->prepare('UPDATE users SET role_id = :role_id, email = :email, matricule = :matricule WHERE id = :id');
    $update->execute(['role_id' => $roleIds['super-admin'], 'email' => $email, 'matricule' => $adminMatricule, 'id' => $existingUser['id']]);
    if (!$generated) {
        $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id')->execute(['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $existingUser['id']]);
    }
    echo "Compte administrateur synchronisé : {$email}\n";
}
echo "Seeds Phase 2 exécutés : 7 rôles, " . count($permissions) . " permissions.\n";
