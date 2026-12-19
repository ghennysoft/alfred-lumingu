<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| DÉCONNEXION ADMINISTRATEUR
|--------------------------------------------------------------------------
| Destruction complète de la session et de son cookie.
|--------------------------------------------------------------------------
*/

require __DIR__ . '/../includes/bootstrap.php';

// Effacer toutes les données de session.
$_SESSION = [];

// Supprimer le cookie de session du navigateur.
if (ini_get('session.use_cookies')) {

    $parametres = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $parametres['path'],
            'domain' => $parametres['domain'],
            'secure' => $parametres['secure'],
            'httponly' => $parametres['httponly'],
            'samesite' => $parametres['samesite'] ?? 'Lax'
        ]
    );
}

// Détruire la session sur le serveur.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

// Retourner à la page de connexion.
header('Location: login.php');
exit;