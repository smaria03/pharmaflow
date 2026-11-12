<?php

declare(strict_types=1);

// Placeholder start page. In M9 this redirects to the signed-in user's home (Role::homePath()).

require __DIR__ . '/../src/bootstrap.php';

render('home', ['title' => 'Welcome']);
