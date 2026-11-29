ALTER TABLE users
    ADD COLUMN phone VARCHAR(10) NULL AFTER email,
    ADD UNIQUE KEY uq_users_phone (phone);
