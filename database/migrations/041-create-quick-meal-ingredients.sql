CREATE TABLE quick_meal_ingredients (
    id INT NOT NULL PRIMARY KEY AUTO_INCREMENT,
    quick_meal_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    amount VARCHAR(100) NULL,
    UNIQUE (quick_meal_id, name),
    FOREIGN KEY (quick_meal_id) REFERENCES quick_meals (id)
);
