CREATE TABLE IF NOT EXISTS board_columns (
    id bigserial PRIMARY KEY,
    board_id bigint NOT NULL REFERENCES boards(id) ON DELETE CASCADE,
    name varchar(120) NOT NULL CHECK (char_length(btrim(name)) BETWEEN 1 AND 120),
    position integer NOT NULL DEFAULT 0 CHECK (position >= 0),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS board_columns_board_position_idx
    ON board_columns (board_id, position, id);
