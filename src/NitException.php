<?php

namespace Lc\Nit;

use RuntimeException;

final class NitException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?int $status = null, public readonly ?int $retryAfter = null)
    {
        parent::__construct(match ($reason) {
            'invalid_format' => 'El formato o dígito verificador del NIT no es válido.',
            'invalid_nit' => 'El proveedor indicó que el NIT no es válido.',
            'configuration' => 'Revisa la URL y el token de LC-NitGT.',
            'unauthenticated','forbidden' => 'Acceso denegado a LC-NitGT.',
            'rate_limited' => 'Límite de consultas alcanzado.',
            'provider_unavailable' => 'El proveedor no confirmó la consulta. Requiere revisión.',
            'unavailable' => 'LC-NitGT no está disponible.',
            default => 'Respuesta inesperada de LC-NitGT.',
        }, $status ?? 0);
    }
}
