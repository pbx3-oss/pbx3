-- Desk-user self-service: optional one-to-one FK users.extension_id → ipphone.id
-- Fresh creates: sqlite_create_laravel.sql. Existing DBs: apply-sqlite-add-user-extension-id.sh
-- SQLite has no ADD COLUMN IF NOT EXISTS — apply script uses PRAGMA.

ALTER TABLE users ADD COLUMN extension_id TEXT DEFAULT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS users_extension_id_unique ON users(extension_id) WHERE extension_id IS NOT NULL;
