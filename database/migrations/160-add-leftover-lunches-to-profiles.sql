-- Whether this person eats the night before's dinner for lunch on weekdays.
ALTER TABLE profiles ADD COLUMN eats_leftovers BOOLEAN NOT NULL DEFAULT FALSE;
