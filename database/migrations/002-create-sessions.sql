CREATE TABLE sessions (
    token_hash CHAR(64) NOT NULL PRIMARY KEY,
    renewed_at DATETIME NOT NULL
);
