INSERT IGNORE INTO permissions (name, description)
VALUES ('attendance.manage', 'Gérer le pointage de masse, les QR de site et les paramètres de présence');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
CROSS JOIN permissions p
WHERE r.slug IN ('super-admin','rh','coordinateur','superviseur-terrain')
  AND p.name = 'attendance.manage';
