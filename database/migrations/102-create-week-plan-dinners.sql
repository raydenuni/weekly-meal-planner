CREATE TABLE week_plan_dinners (
    day DATE NOT NULL PRIMARY KEY,
    monday DATE NOT NULL,
    -- A quick meal or a recipe. Neither is ever deleted, so meal_id needs no foreign key.
    -- Both are empty when no meal was allowed.
    meal_kind ENUM('quick-meal', 'recipe') NULL,
    meal_id INT NULL,
    FOREIGN KEY (monday) REFERENCES week_plans (monday)
);
