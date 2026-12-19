# SDK PHP OPTGateway

Client officiel de l'API OPTGateway (ENYWORK) : mobile money (M-Pesa, Orange Money, Airtel Money, Afrimoney), illicocash et carte bancaire. PHP 7.4 ou plus récent, extensions curl et json, aucune autre dépendance.

## Installation

Sans Composer : décompressez l'archive dans votre projet, puis chargez le SDK.

```php
require __DIR__ . '/optgateway-php/autoload.php';
```

Avec Composer : suivez l'étape « Installer le SDK » de la documentation OPTGateway (dépôt de type `package` pointant vers l'archive, puis `composer require enywork/optgateway`).

## Page de paiement hébergée (recommandé)

```php
use Enywork\OPTGateway\Client;

$optg = new Client(getenv('OPTGATEWAY_KEY'), ['base_url' => getenv('OPTGATEWAY_BASE_URL')]);

$session = $optg->checkout->createSession([
    'amount'      => '150000',
    'currency'    => 'CDF',
    'reference'   => 'UPN-2026-000123',
    'description' => 'Frais académiques - 1er semestre',
    'return_url'  => 'https://ecole.cd/paiement/retour',
    'methods'     => ['illicocash', 'mobile_money', 'card'], // obligatoire : moyens proposés
]);
header('Location: ' . $session['url'], true, 303);
exit;
```

## Paiement direct

```php
// 'method' est obligatoire : 'illicocash', 'mobile_money' ou 'card'
$p = $optg->payments->create([
    'method' => 'illicocash',
    'amount' => '5000', 'currency' => 'CDF', 'reference' => 'CMD-42',
    'customer' => ['phone' => '+243850000005'],
]);
// $p['method'] : 'illicocash' ; pour le mobile money, $p['operator'] vaut 'mpesa', 'orange', 'airtel' ou 'afrimoney'
if (($p['next_action']['type'] ?? null) === 'otp') {
    $p = $optg->payments->confirm($p['id'], $_POST['otp']);
}
$p = $optg->payments->retrieve($p['id']);
```

## Webhooks

```php
use Enywork\OPTGateway\Webhook;
use Enywork\OPTGateway\Exception\SignatureVerificationException;

try {
    $event = Webhook::constructEvent(
        file_get_contents('php://input'),
        $_SERVER['HTTP_OPTGATEWAY_SIGNATURE'] ?? '',
        getenv('OPTGATEWAY_WEBHOOK_SECRET')
    );
} catch (SignatureVerificationException $e) {
    http_response_code(400);
    exit;
}
if ($event['type'] === 'checkout.session.completed') {
    marquerPayee($event['data']['reference']);
}
http_response_code(200);
```

## Erreurs

```php
use Enywork\OPTGateway\Exception\OPTGatewayException;

try {
    $optg->payments->create([...]);
} catch (OPTGatewayException $e) {
    $e->getHttpStatus(); $e->getErrorCode(); $e->getMessage(); $e->getDetails();
}
```

## Plusieurs wallets

Si votre compte a plusieurs wallets pour un même moyen de paiement (par exemple un wallet illicocash par faculté), indiquez celui qui encaisse avec `wallet` : son code (par exemple `DROIT`) ou son numéro (Merchant ID illicocash, code marchand FlexPay). Il est obligatoire dans ce cas, facultatif sinon.

```php
$session = $optg->checkout->createSession([
    'amount'     => '150000',
    'currency'   => 'CDF',
    'reference'  => 'UPN-2026-000123',
    'methods'    => ['illicocash', 'mobile_money'],
    'wallet'     => 'DROIT',
    'return_url' => 'https://ecole.cd/paiement/retour',
]);
$wallets = $optg->payments->wallets(); // codes et numéros acceptés
```

## Référence

| Méthode | Route |
|---|---|
| `$optg->checkout->createSession($params)` | `POST /v1/checkout/sessions` |
| `$optg->checkout->retrieveSession($id)` | `GET /v1/checkout/sessions/:id` |
| `$optg->payments->create($params)` | `POST /v1/payments` |
| `$optg->payments->retrieve($id)` | `GET /v1/payments/:id` |
| `$optg->payments->all($filtres)` | `GET /v1/payments` (filtres : status, method, wallet, reference…) |
| `$optg->payments->methods()` | `GET /v1/payment-methods` |
| `$optg->payments->wallets()` | `GET /v1/wallets` |
| `$optg->payments->confirm($id, $otp)` | `POST /v1/payments/:id/confirm` |
| `$optg->getBalance()`, `$optg->listPayouts()` | solde et reversements |
| `Webhook::constructEvent($body, $header, $secret)` | vérification de signature |

Options : `base_url` (ou variable `OPTGATEWAY_BASE_URL`), `timeout` (secondes, 30), `max_retries` (2). Les créations et les lectures sont rejouées automatiquement en cas d'erreur réseau, 429 ou 5xx ; la confirmation OTP ne l'est jamais.
