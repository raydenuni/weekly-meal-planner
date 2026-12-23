CREATE TABLE household_settings (
    id TINYINT NOT NULL PRIMARY KEY DEFAULT 1 CHECK (id = 1),
    -- A name such as "Europe/London". No row means that nobody has chosen it yet.
    time_zone VARCHAR(64) NOT NULL
);
