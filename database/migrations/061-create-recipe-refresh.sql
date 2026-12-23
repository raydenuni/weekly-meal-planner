CREATE TABLE recipe_refresh (
    id TINYINT NOT NULL PRIMARY KEY DEFAULT 1 CHECK (id = 1),
    succeeded_at DATETIME NULL,
    problem TEXT NULL
);
