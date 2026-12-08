CREATE TABLE IF NOT EXISTS cards (
    id bigserial PRIMARY KEY,
    column_id bigint NOT NULL REFERENCES board_columns(id) ON DELETE CASCADE,
    title varchar(200) NOT NULL CHECK (char_length(btrim(title)) BETWEEN 1 AND 200),
    description text,
    position integer NOT NULL DEFAULT 0 CHECK (position >= 0),
    due_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS cards_column_position_idx
    ON cards (column_id, position, id);
CREATE INDEX IF NOT EXISTS cards_due_at_idx
    ON cards (due_at) WHERE due_at IS NOT NULL;
