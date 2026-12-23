CREATE TABLE food_preferences (
    id INT NOT NULL PRIMARY KEY AUTO_INCREMENT,
    profile_id INT NOT NULL,
    kind ENUM('like', 'dislike', 'allergy') NOT NULL,
    ingredient VARCHAR(100) NOT NULL,
    UNIQUE (profile_id, kind, ingredient),
    FOREIGN KEY (profile_id) REFERENCES profiles (id) ON DELETE CASCADE
);
