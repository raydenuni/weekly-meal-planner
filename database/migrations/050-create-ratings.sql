CREATE TABLE ratings (
    profile_id INT NOT NULL,
    -- A quick meal or a recipe. Neither is ever deleted, so meal_id needs no foreign key.
    meal_kind ENUM('quick-meal', 'recipe') NOT NULL,
    meal_id INT NOT NULL,
    -- No row means not rated.
    rating ENUM('up', 'okay', 'down') NOT NULL,
    PRIMARY KEY (meal_kind, meal_id, profile_id),
    FOREIGN KEY (profile_id) REFERENCES profiles (id) ON DELETE CASCADE
);
