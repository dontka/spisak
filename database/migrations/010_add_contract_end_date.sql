ALTER TABLE employees ADD COLUMN contract_end_date DATE NULL AFTER hire_date;
CREATE INDEX idx_employees_contract_end_date ON employees (contract_end_date, status);
