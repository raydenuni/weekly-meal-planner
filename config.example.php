<?php

// The shape of the settings file. On the server, bin/configure writes the real one.
// It lives beside this project's folder as meal-planner-config.php, never inside it.
return [
    'database' => [
        'host' => 'mysql.example.com',
        'port' => 3306,
        'name' => 'your_database_name',
        'user' => 'your_database_user',
        'password' => 'your_database_password',
    ],
];
