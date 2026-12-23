ALTER TABLE ratings
    MODIFY COLUMN rating ENUM('love', 'up', 'okay', 'down') NOT NULL;
