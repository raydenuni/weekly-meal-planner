-- What a person said about a night's dinner, when it wasn't what was planned. It belongs to the date, not to the
-- planned meal, so it stays when the plan changes. A row with no meal and no note means the dinner was skipped.
CREATE TABLE dinner_records (
    day DATE NOT NULL PRIMARY KEY,
    monday DATE NOT NULL,
    -- What was eaten instead: a quick meal or a recipe, or else a short note.
    meal_kind ENUM('quick-meal', 'recipe') NULL,
    meal_id INT NULL,
    note VARCHAR(200) NULL,
    FOREIGN KEY (monday) REFERENCES week_plans (monday)
);
