INSERT IGNORE INTO permissions (name, description)
VALUES ('guide.view', 'Consulter le guide utilisateur');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r CROSS JOIN permissions p
WHERE p.name = 'guide.view';
