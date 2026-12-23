-- The items a week's shopper has unticked, because the household has them already. An item is remembered by its
-- grouped name, hashed, not by anything in the plan, so it stays unticked whatever the plan does.
CREATE TABLE shopping_unticked (
    monday DATE NOT NULL,
    item_key CHAR(64) CHARACTER SET ascii NOT NULL,
    PRIMARY KEY (monday, item_key),
    FOREIGN KEY (monday) REFERENCES week_plans (monday)
);
