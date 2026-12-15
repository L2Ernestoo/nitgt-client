<?php

namespace Lc\Nit;

final class NitNumber
{
    public static function normalize(string $input): string
    {
        $value = strtoupper(trim($input));

        return $value === 'C/F' ? 'CF' : str_replace([' ', '-'], '', $value);
    }

    public static function isValid(string $input): bool
    {
        $nit = self::normalize($input);
        if (! preg_match('/^[1-9][0-9]{0,10}[0-9K]$/D', $nit)) {
            return false;
        }
        $sum = 0;
        $length = strlen($nit);
        for ($i = 0; $i < $length - 1; $i++) {
            $sum += (int) $nit[$i] * ($length - $i);
        }
        $digit = (11 - $sum % 11) % 11;

        return $nit[-1] === ($digit === 10 ? 'K' : (string) $digit);
    }
}
