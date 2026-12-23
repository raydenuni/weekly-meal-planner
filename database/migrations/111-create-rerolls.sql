CREATE TABLE rerolls (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    -- The dinner that was rerolled, and the meal that was there before.
    day DATE NOT NULL,
    meal_kind ENUM('quick-meal', 'recipe') NOT NULL,
    meal_id INT NOT NULL,
    -- Whether it went with every unpinned day, rather than being rerolled on its own.
    whole_week BOOLEAN NOT NULL,
    -- In UTC.
    rerolled_at DATETIME NOT NULL
);
