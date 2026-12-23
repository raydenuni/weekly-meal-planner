ALTER TABLE recipe_ingredients
    -- What to buy and eat instead. The name keeps what the recipe says.
    ADD COLUMN swap VARCHAR(200) NULL,
    -- What a person marked as fine although it's flagged, as compared by MeatWords. A new name no longer matches it.
    ADD COLUMN fine_for VARCHAR(700) NULL;
