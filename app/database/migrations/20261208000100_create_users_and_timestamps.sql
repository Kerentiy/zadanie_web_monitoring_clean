-- Keep this migration compatible with databases created by the original initdb scripts.
CREATE TABLE IF NOT EXISTS app_users (
    id bigserial PRIMARY KEY,
    email varchar(254) NOT NULL UNIQUE,
    password_hash text NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT app_users_email_nonempty CHECK (length(email) > 0)
);

ALTER TABLE app_users
    ADD COLUMN IF NOT EXISTS updated_at timestamptz NOT NULL DEFAULT now();
