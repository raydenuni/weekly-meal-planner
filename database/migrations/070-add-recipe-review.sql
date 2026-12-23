ALTER TABLE recipes
    ADD COLUMN type ENUM('main', 'side', 'breakfast', 'snack') NULL,
    -- What the app guessed. Empty until the recipe's details have been drafted from its text.
    ADD COLUMN drafted_type ENUM('main', 'side', 'breakfast', 'snack') NULL,
    ADD COLUMN quick TINYINT(1) NOT NULL DEFAULT 0,
    -- When a person first confirmed the details. Empty means the recipe needs review.
    ADD COLUMN reviewed_at DATETIME NULL,
    -- SHA-256 of the text they confirmed, to tell whether the document has changed since.
    ADD COLUMN reviewed_text_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    -- Goes up whenever the text or the details change, so that nobody overwrites a change they haven't seen.
    ADD COLUMN revision INT NOT NULL DEFAULT 1;
