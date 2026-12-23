-- What people added to a week's shopping list by hand.
CREATE TABLE shopping_extras (
    id INT AUTO_INCREMENT PRIMARY KEY,
    monday DATE NOT NULL,
    name VARCHAR(100) NOT NULL,
    amount VARCHAR(100) NULL,
    FOREIGN KEY (monday) REFERENCES week_plans (monday)
);
