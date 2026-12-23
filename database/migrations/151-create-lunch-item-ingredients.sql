CREATE TABLE lunch_item_ingredients (
    id INT NOT NULL PRIMARY KEY AUTO_INCREMENT,
    lunch_item_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    amount VARCHAR(100) NULL,
    UNIQUE (lunch_item_id, name),
    FOREIGN KEY (lunch_item_id) REFERENCES lunch_items (id)
);
