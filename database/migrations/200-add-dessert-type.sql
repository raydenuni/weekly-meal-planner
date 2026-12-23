ALTER TABLE recipes
    MODIFY COLUMN type ENUM('main', 'side', 'breakfast', 'snack', 'dessert') NULL,
    MODIFY COLUMN drafted_type ENUM('main', 'side', 'breakfast', 'snack', 'dessert') NULL;
