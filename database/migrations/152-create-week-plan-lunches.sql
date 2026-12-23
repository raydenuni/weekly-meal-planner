CREATE TABLE week_plan_lunches (
    -- Monday to Friday only.
    day DATE NOT NULL PRIMARY KEY,
    monday DATE NOT NULL,
    -- Items are never deleted, so these need no foreign key. One is empty when its group had nothing to suggest.
    main_id INT NULL,
    fruit_veg_id INT NULL,
    snack_id INT NULL,
    pinned BOOLEAN NOT NULL DEFAULT FALSE,
    FOREIGN KEY (monday) REFERENCES week_plans (monday)
);
