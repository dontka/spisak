INSERT IGNORE INTO permissions (name, description) VALUES
('reports.view', 'Consulter les rapports'),
('reports.export', 'Exporter les rapports'),
('reports.attendance', 'Consulter les rapports de presence'),
('reports.individual', 'Consulter les rapports individuels'),
('reports.project', 'Consulter les rapports par projet'),
('reports.department', 'Consulter les rapports par departement'),
('reports.absenteeism', 'Consulter les rapports d absentéisme'),
('reports.missions', 'Consulter les rapports de missions'),
('reports.training', 'Consulter les rapports de formations');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug IN ('super-admin', 'rh', 'auditeur')
  AND p.name IN ('reports.view', 'reports.export', 'reports.attendance', 'reports.individual', 'reports.project', 'reports.department', 'reports.absenteeism', 'reports.missions', 'reports.training');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'coordinateur'
  AND p.name IN ('reports.view', 'reports.export', 'reports.attendance', 'reports.project', 'reports.department', 'reports.absenteeism', 'reports.missions');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'chef-projet'
  AND p.name IN ('reports.view', 'reports.export', 'reports.attendance', 'reports.individual', 'reports.project');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'superviseur-terrain'
  AND p.name IN ('reports.view', 'reports.attendance', 'reports.individual');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'employe'
  AND p.name IN ('reports.view', 'reports.individual');
