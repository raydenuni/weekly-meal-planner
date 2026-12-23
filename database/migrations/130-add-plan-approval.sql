-- When the plan was approved, in UTC. Empty while it's a draft.
ALTER TABLE week_plans ADD COLUMN approved_at DATETIME NULL;
