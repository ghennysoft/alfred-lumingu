
<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| CONFIGURATION DU SITE LUMINGU ALFRED - VERCEL
|--------------------------------------------------------------------------
*/

function lireConfiguration(string $nom): string
{
    $valeur = getenv($nom);

    if ($valeur === false || trim($valeur) === '') {
        error_log('Configuration manquante : ' . $nom);

        http_response_code(500);
        exit('Configuration du site indisponible.');
    }

    return trim($valeur);
}

/*
|--------------------------------------------------------------------------
| CONFIGURATION MYSQL
|--------------------------------------------------------------------------
*/

define('DB_HOST', lireConfiguration('DB_HOST'));
define('DB_NAME', lireConfiguration('DB_NAME'));
define('DB_USER', lireConfiguration('DB_USER'));
define('DB_PASS', lireConfiguration('DB_PASS'));

/*
|--------------------------------------------------------------------------
| STOCKAGE DES LIVRES
|--------------------------------------------------------------------------
*/

define(
    'BOOKS_STORAGE_PATH',
    lireConfiguration('BOOKS_STORAGE_PATH')
);

/*
|--------------------------------------------------------------------------
| CONFIGURATION OPTGATEWAY
|--------------------------------------------------------------------------
*/

define(
    'OPTGATEWAY_KEY',
    lireConfiguration('OPTGATEWAY_KEY')
);

/*
|--------------------------------------------------------------------------
| URL DU SITE
|--------------------------------------------------------------------------
*/

define('SITE_URL', rtrim(
    lireConfiguration('SITE_URL'),
    '/'
));
