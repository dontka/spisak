ALTER TABLE employee_projects
    DROP INDEX uq_employee_project,
    ADD INDEX idx_employee_projects_employee_project (employee_id, project_id),
    ADD INDEX idx_employee_projects_period (employee_id, start_date, end_date);
