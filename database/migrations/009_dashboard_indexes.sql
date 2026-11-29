CREATE INDEX idx_attendances_date_status ON attendances (work_date, status);
CREATE INDEX idx_employee_projects_project_period ON employee_projects (project_id, start_date, end_date, employee_id);
CREATE INDEX idx_employees_supervisor_status ON employees (supervisor_id, status);
