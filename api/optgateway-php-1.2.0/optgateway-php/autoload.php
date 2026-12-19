<?php
// Chargeur de classes pour une installation sans Composer :
//   require __DIR__ . '/optgateway-php/autoload.php';
// Avec Composer, ce fichier est inutile : vendor/autoload.php s'en charge.

spl_autoload_register(static function (string $class): void {
    $prefix = 'Enywork\\OPTGateway\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
