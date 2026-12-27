<?php

return [
    'id' => 'advancedpets',
    'name' => 'AdvancedPets',
    'description' => 'Permanent pet collection and kennel',
    'version' => '1.0.0',
    'author' => 'CaptainPaws',
    'bootstrap' => 'advancedpets.php',
    'admin' => ['slug' => 'advancedpets', 'controller' => 'admin.php', 'title' => 'AdvancedPets', 'icon' => 'fas fa-paw', 'order' => 36],
    'frontend' => ['mode' => 'contextual', 'directory_fallback' => false, 'routes' => [['script' => 'pets.php']]],
];
