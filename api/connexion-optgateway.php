<?php
declare(strict_types=1);

use Enywork\OPTGateway\Client;

/*
|--------------------------------------------------------------------------
| CONNEXION OPTGATEWAY
|--------------------------------------------------------------------------
*/

// Charger la configuration privée
require_once __DIR__ . '/includes/config.php';

// Vérifier la clé API
if (
    !defined('OPTGATEWAY_KEY') ||
    trim((string) OPTGATEWAY_KEY) === ''
) {
    error_log('OPTGATEWAY : clé API absente.');

    throw new RuntimeException(
        'La configuration du paiement est incomplète.'
    );
}

// Vérifier cURL
if (!extension_loaded('curl')) {
    error_log('OPTGATEWAY : extension cURL absente.');

    throw new RuntimeException(
        'L’extension cURL est indisponible.'
    );
}

// Vérifier JSON
if (!extension_loaded('json')) {
    error_log('OPTGATEWAY : extension JSON absente.');

    throw new RuntimeException(
        'L’extension JSON est indisponible.'
    );
}

// Chemin du SDK PHP déjà installé
$fichierSDK = __DIR__
    . '/optgateway-php-1.2.0/optgateway-php/autoload.php';

if (!is_file($fichierSDK)) {
    error_log('OPTGATEWAY : SDK PHP introuvable.');

    throw new RuntimeException(
        'Le SDK OPTGateway est introuvable.'
    );
}

// Charger le SDK
require_once $fichierSDK;

// Vérifier le client
if (!class_exists(Client::class)) {
    error_log('OPTGATEWAY : classe Client introuvable.');

    throw new RuntimeException(
        'Le client OPTGateway est indisponible.'
    );
}

// Initialiser le client OPTGateway
try {
    $optg = new Client(
        OPTGATEWAY_KEY,
        [
            'base_url' => 'https://pay.optgateway.com'
        ]
    );

} catch (Throwable $exception) {

    error_log(
        'OPTGATEWAY : erreur d’initialisation : '
        . $exception->getMessage()
    );

    throw new RuntimeException(
        'Impossible d’initialiser le service de paiement.'
    );
}

// Indiquer que le client est prêt
if (!defined('OPTGATEWAY_SDK_READY')) {
    define('OPTGATEWAY_SDK_READY', true);
}