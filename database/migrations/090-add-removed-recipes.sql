ALTER TABLE recipes
    -- The document was missing from the folder at the latest complete refresh. Everything else about the recipe is kept.
    ADD COLUMN removed TINYINT(1) NOT NULL DEFAULT 0;
