-- 0001: reduce the app's database account to the minimum privileges (no DDL).
-- Run as root when the database is created; the app account cannot change the schema.
REVOKE ALL PRIVILEGES ON tchin.* FROM 'tchin'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON tchin.* TO 'tchin'@'localhost';
FLUSH PRIVILEGES;
