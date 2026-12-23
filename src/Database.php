<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;
use PDOException;

final class Database
{
    public static function connect(Config $config): PDO
    {
        $s = $config->database;
        try {
            return new PDO(
                "mysql:host={$s['host']};port={$s['port']};dbname={$s['name']};charset=utf8mb4",
                $s['user'],
                $s['password'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 5,
                    // Without this, errors after the first statement of a migration would go unnoticed.
                    PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
                ],
            );
        } catch (PDOException $e) {
            throw new DatabaseUnavailable($e->getMessage(), previous: $e);
        }
    }
}
