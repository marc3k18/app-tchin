-- 0001 : droits du compte de l'app réduits au minimum (revue du 2026-11-11, point 5).
-- Déjà appliquée le 2026-11-11. À relancer seulement si la base est recréée.
REVOKE ALL PRIVILEGES ON tchin.* FROM 'tchin'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON tchin.* TO 'tchin'@'localhost';
FLUSH PRIVILEGES;
