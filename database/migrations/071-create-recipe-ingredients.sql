CREATE TABLE recipe_ingredients (
    -- Stays the same when a person edits the ingredient.
    id INT NOT NULL PRIMARY KEY AUTO_INCREMENT,
    recipe_id INT NOT NULL,
    position INT NOT NULL,
    name VARCHAR(200) NOT NULL,
    amount VARCHAR(100) NULL,
    -- What the app drafted. Empty for an ingredient a person added.
    drafted_name VARCHAR(200) NULL,
    drafted_amount VARCHAR(100) NULL,
    -- A drafted ingredient that a person removed. It's kept so that it isn't offered again.
    removed TINYINT(1) NOT NULL DEFAULT 0,
    FOREIGN KEY (recipe_id) REFERENCES recipes (id)
);
