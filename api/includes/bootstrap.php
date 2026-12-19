<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| INITIALISATION DU SITE LUMINGU ALFRED
|--------------------------------------------------------------------------
| Sessions sécurisées, expiration administrative après 5 minutes,
| configuration et connexion MySQL.
|--------------------------------------------------------------------------
*/

// Ne jamais afficher les erreurs techniques aux visiteurs.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Fuseau horaire du serveur.
date_default_timezone_set('UTC');

// Durée maximale d'inactivité administrative : 5 minutes.
$delaiInactiviteAdmin = 300;

// Détecter une connexion HTTPS.
$httpsActif = (
    isset($_SERVER['HTTPS'])
    && $_SERVER['HTTPS'] !== ''
    && strtolower((string) $_SERVER['HTTPS']) !== 'off'
);

// Démarrer la session si nécessaire.
if (session_status() === PHP_SESSION_NONE) {

    // Nom personnalisé de la session.
    session_name('lumingu_session');

    // Renforcer la sécurité des sessions.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');

    // Paramètres du cookie de session.
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $httpsActif,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    // Démarrer la session.
    session_start();
}

// Vérifier l'inactivité d'une session administrateur.
if (isset($_SESSION['admin_id'])) {

    $derniereActivite = (int) (
        $_SESSION['admin_derniere_activite'] ?? 0
    );

    // Déconnecter après 5 minutes sans activité.
    if (
        $derniereActivite <= 0
        || (time() - $derniereActivite) >= $delaiInactiviteAdmin
    ) {

        // Supprimer les informations de connexion administrateur.
        unset(
            $_SESSION['admin_id'],
            $_SESSION['admin_nom'],
            $_SESSION['admin_email'],
            $_SESSION['admin_derniere_activite']
        );

        // Renouveler l'identifiant de session.
        session_regenerate_id(true);

    } else {

        // Actualiser l'heure de la dernière activité.
        $_SESSION['admin_derniere_activite'] = time();
    }
}

// Charger la configuration MySQL.
$configFile = __DIR__ . '/config.php';

if (!is_file($configFile) || !is_readable($configFile)) {

    error_log('LUMINGU : fichier de configuration MySQL introuvable.');

    http_response_code(500);
    exit('Le service est temporairement indisponible.');
}

require_once $configFile;

// Vérifier les paramètres indispensables.
if (
    !defined('DB_HOST')
    || !defined('DB_NAME')
    || !defined('DB_USER')
    || !defined('DB_PASS')
    || trim((string) DB_HOST) === ''
    || trim((string) DB_NAME) === ''
    || trim((string) DB_USER) === ''
) {

    error_log('LUMINGU : paramètres MySQL incomplets.');

    http_response_code(500);
    exit('Le service est temporairement indisponible.');
}

// Établir la connexion à MySQL.
try {

    $dsn = 'mysql:host=' . DB_HOST
         . ';dbname=' . DB_NAME
         . ';charset=utf8mb4';

    $pdo = new PDO(
        $dsn,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_PERSISTENT => false
        ]
    );

} catch (PDOException $e) {

    // Conserver les détails techniques dans les journaux du serveur.
    error_log(
        'LUMINGU - Erreur de connexion MySQL : '
        . $e->getMessage()
    );

    // Ne jamais révéler les détails techniques aux visiteurs.
    http_response_code(500);
    exit('Connexion à la base de données indisponible.');
}