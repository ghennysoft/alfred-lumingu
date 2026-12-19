<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| CHARGEMENT DE LA CONFIGURATION PRIVÉE
|--------------------------------------------------------------------------
*/

$fichierConfiguration = dirname(__DIR__, 3)
    . DIRECTORY_SEPARATOR
    . 'secure'
    . DIRECTORY_SEPARATOR
    . 'lumingu_config.php';

if (!is_file($fichierConfiguration)) {
    error_log('Configuration privée introuvable.');
    http_response_code(500);
    exit('Configuration du site indisponible.');
}

require_once $fichierConfiguration;

/*
|--------------------------------------------------------------------------
| VÉRIFICATION DES PARAMÈTRES
|--------------------------------------------------------------------------
*/

$constantesRequises = [
    'DB_HOST',
    'DB_NAME',
    'DB_USER',
    'DB_PASS',
    'BOOKS_STORAGE_PATH'
];

foreach ($constantesRequises as $constante) {
    if (!defined($constante)) {
        error_log('Paramètre de configuration manquant : ' . $constante);
        http_response_code(500);
        exit('Configuration du site incomplète.');
    }
}

/*
|--------------------------------------------------------------------------
| VÉRIFICATION DU CHEMIN PRIVÉ
|--------------------------------------------------------------------------
| On vérifie uniquement que le chemin est renseigné.
| L'accessibilité réelle sera contrôlée par le module PDF.
*/

if (trim((string) BOOKS_STORAGE_PATH) === '') {
    error_log('Chemin privé des livres non configuré.');
    http_response_code(500);
    exit('Chemin de stockage des livres non configuré.');
}
/*
|--------------------------------------------------------------------------
| CONFIGURATION OPTGATEWAY - MODE TEST
|--------------------------------------------------------------------------
*/

define('OPTGATEWAY_KEY', 'sk_test_WrVOkWN9G46lUYsAZ2Y9Ugl2dXUFLPLv');
define('SITE_URL', 'https://roommates-brook-beef-prevention.trycloudflare.com/Alfred%20LUMINGU%20site');