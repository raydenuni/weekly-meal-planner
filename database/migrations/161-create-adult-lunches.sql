-- What a person chose to eat instead of leftovers. Leftovers themselves aren't saved: they're worked out from the
-- night before each time. So a person without a row for a weekday eats leftovers, or has nothing chosen yet.
CREATE TABLE adult_lunches (
    day DATE NOT NULL,
    monday DATE NOT NULL,
    profile_id INT NOT NULL,
    -- A quick meal or a recipe, or else a short note.
    meal_kind ENUM('quick-meal', 'recipe') NULL,
    meal_id INT NULL,
    note VARCHAR(200) NULL,
    PRIMARY KEY (day, profile_id),
    FOREIGN KEY (monday) REFERENCES week_plans (monday),
    FOREIGN KEY (profile_id) REFERENCES profiles (id) ON DELETE CASCADE
);
