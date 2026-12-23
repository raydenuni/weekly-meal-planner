CREATE TABLE lunch_items (
    id INT NOT NULL PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL UNIQUE,
    food_group ENUM('main', 'fruit-veg', 'snack') NOT NULL,
    retired TINYINT(1) NOT NULL DEFAULT 0
);
