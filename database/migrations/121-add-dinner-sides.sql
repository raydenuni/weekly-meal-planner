-- The recipe that goes with the day's main. Recipes are never deleted, so it needs no foreign key.
ALTER TABLE week_plan_dinners ADD COLUMN side_id INT NULL;
