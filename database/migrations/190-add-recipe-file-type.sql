ALTER TABLE recipes
    -- One of MealPlanner\FileType. Until now only Google Docs were read.
    ADD COLUMN file_type VARCHAR(20) NOT NULL DEFAULT 'google-doc';
