CREATE TABLE IF NOT EXISTS boards (
    id bigserial PRIMARY KEY,
    owner_id bigint NOT NULL REFERENCES app_users(id) ON DELETE CASCADE,
    name varchar(120) NOT NULL CHECK (char_length(btrim(name)) BETWEEN 1 AND 120),
    description text,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS boards_owner_updated_at_idx
    ON boards (owner_id, updated_at DESC, id DESC);
