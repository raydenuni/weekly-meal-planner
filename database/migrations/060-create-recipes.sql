CREATE TABLE recipes (
    id INT NOT NULL PRIMARY KEY AUTO_INCREMENT,
    -- Capital letters matter in Google's ids.
    drive_id VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    drive_version BIGINT NOT NULL,
    name VARCHAR(255) NOT NULL,
    text MEDIUMTEXT NOT NULL
);
