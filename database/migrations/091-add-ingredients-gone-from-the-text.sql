ALTER TABLE recipe_ingredients
    -- The recipe's text no longer has this drafted ingredient, and a person chose to keep it.
    ADD COLUMN gone TINYINT(1) NOT NULL DEFAULT 0;
