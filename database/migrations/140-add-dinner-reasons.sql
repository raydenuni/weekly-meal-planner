-- Why the app suggested the day's meal, in words, as it was when the meal was drawn. Empty for a meal that a
-- person chose, and for those suggested before reasons were kept.
ALTER TABLE week_plan_dinners ADD COLUMN reason VARCHAR(255) NULL;
