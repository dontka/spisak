INSERT IGNORE INTO permissions (name, description) VALUES
('personnel.delete', 'Supprimer des fiches employe'),
('users.delete', 'Supprimer des comptes utilisateur');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug IN ('super-admin', 'rh')
  AND p.name IN ('personnel.delete', 'users.delete');
