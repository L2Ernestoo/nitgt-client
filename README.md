# l2ernestoo/nitgt-client

Cliente PHP para consultar NIT de Guatemala en Laravel 12 y 13. Se instala en el backend de cada sitio. Para consultar el nombre fiscal se necesita un token de la API privada LC-NitGT, asignado a una aplicación y un emisor. El paquete funciona de forma independiente de FacturalesGT. La normalización y el cálculo del dígito verificador funcionan sin token.

## Instalación en Laravel

```sh
composer require l2ernestoo/nitgt-client:^1.1
php artisan nitgt:install
```

Pedile al administrador una clave exclusiva para el proyecto y ambiente. El administrador la emite desde [Claves API](https://nit.macawsa.com/admin/claves) con **Nueva clave** y la copia en ese momento. El panel es privado y no hay registro público. Las aplicaciones solo necesitan su propia clave de consulta.

Todas las claves nuevas empiezan con `nitgt_live_` seguido de 64 caracteres alfanuméricos, tanto en pruebas como en producción. Copiá la clave completa en `nitgt:install` o en `NITGT_TOKEN`. Verificá el ambiente que muestra el instalador. Las claves anteriores con formato `ID|secreto` siguen funcionando hasta que venzan o se revoquen.

El proveedor se registra automáticamente en Laravel. Desde la versión 1.1, `php artisan nitgt:install` solicita la clave con entrada oculta y la verifica mediante `GET https://nit.macawsa.com/api/v1/token`. Esto actualiza el último uso sin consultar NIT. Si es válida, muestra aplicación y ambiente, configura la URL y el token en el archivo de entorno existente del proyecto y agrega el tiempo de espera si falta. Ante errores de verificación no modifica el archivo. Si la configuración está en caché, ejecutá `php artisan config:cache`.

Para automatizar, conectá la salida de tu gestor de secretos a la entrada estándar de `php artisan nitgt:install --token-stdin --no-interaction`. Para reemplazar una clave existente de forma no interactiva agregá `--force`. Comprobá la nueva antes de revocar la anterior. Evitá poner la clave en argumentos, chats, logs, código, variables VITE o en el navegador.

## Configuración manual

Para entornos gestionados, o sin archivo de entorno local escribible, configurá directamente estas tres variables en tu servidor.

```dotenv
NITGT_URL=https://nit.macawsa.com
NITGT_TOKEN="token_del_servidor"
NITGT_TIMEOUT=12
```

Para desarrollo local se admite HTTP en localhost y 127.0.0.1. La URL base no incluye /api/v1. Si necesitás personalizar el archivo de configuración, ejecutá `php artisan vendor:publish --tag=nitgt-config`.

## Uso en una aplicación de un emisor

```php
use Lc\Nit\Facades\Nit;
use Lc\Nit\NitException;

try {
    $result = Nit::lookup($nitIngresado);
    $receptor = [
        'nit' => $result->nit,
        'name' => $result->name,
        'verified_at' => $result->verifiedAt,
    ];
} catch (NitException $error) {
    // El backend decide qué mensaje mostrar y qué acciones se permiten.
    $motivo = $error->reason;
    $estadoHttp = $error->status;
    $esperaEnSegundos = $error->retryAfter;
}
```

`Nit::normalize('6-k')` devuelve `6K`. `Nit::isValid('6K')` comprueba el formato y dígito localmente. Solo `lookup` consulta el registro. CF y C/F devuelven Consumidor Final sin acceso a la red. La aplicación conserva las reglas fiscales que determinan cuándo se permite usar CF.

## Sitios con varios emisores y FacturalesGT

El siguiente ejemplo opcional usa `l2ernestoo/facturalesgt`.

Elegí el token a partir de la empresa y sucursal autorizadas por el backend. Mantené el token cifrado en el almacenamiento del tenant. Dejá vacío NITGT_TOKEN en una aplicación donde se requiere seleccionar emisor en cada operación. El método withToken crea un cliente independiente sin modificar la configuración global.

```php
use Lc\Nit\NitClient;
use Lc\Fel\Data\FelReceiverData;

function receptorFiscal(
    NitClient $client,
    string $tokenDelEmisor,
    string $nit,
    string $direccion
): FelReceiverData {
    $resultado = $client->withToken($tokenDelEmisor)->lookup($nit);
    return new FelReceiverData(
        nit: $resultado->nit,
        name: $resultado->name,
        address: $direccion,
    );
}
```

Consultá al completar el NIT, antes de abrir la transacción de cobro. Aplicá autenticación y permisos de caja a la ruta que use esta función. El servicio no entrega dirección. Si usás un mapper que ya recibe nit y name, pasale los dos valores sin cambiar FacturalesGT.

## Errores

| reason | Acción |
|---|---|
| invalid_format | Corregir el NIT localmente. |
| invalid_nit | Informar que el proveedor lo declaró inválido. |
| configuration, unauthenticated, forbidden | Revisar configuración, vigencia y autorización del token. |
| rate_limited | Respetar retryAfter. |
| provider_unavailable | Revisar el registro pendiente en la API. |
| unavailable, unexpected_response | Informar indisponibilidad. No sustituir automáticamente por CF. |

No hay reintentos automáticos. La excepción no incluye el secreto ni la respuesta cruda. No registres la solicitud HTTP completa.

## Prueba del paquete sin aplicación anfitriona

Desde esta carpeta, ejecutá `composer install` y `composer test`. Para consultar la API iniciada, configurá NITGT_URL y NITGT_TOKEN en el entorno o en un archivo privado `.env.local` de esta carpeta y ejecutá `php examples/consultar.php 19`. El ejemplo de consola lee este archivo, mientras que el proveedor Laravel usa la configuración de la app anfitriona.
