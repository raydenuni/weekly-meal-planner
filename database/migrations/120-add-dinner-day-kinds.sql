-- What the day is for. A day of kind 'meal' without a meal is one that no meal could be suggested for.
-- The others are marked by a person, and are never filled by the app.
ALTER TABLE week_plan_dinners ADD COLUMN kind ENUM('meal', 'eating-out', 'leftovers', 'empty') NOT NULL DEFAULT 'meal';
