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
    // Added by bin/connect-drive. Without it, the app works but can't load recipes.
    'drive' => [
        'folder' => 'the_id_at_the_end_of_the_folder_link',
        'email' => 'meal-planner@your-project.iam.gserviceaccount.com',
        'key' => 'the private key from the service account key file',
    ],
];
