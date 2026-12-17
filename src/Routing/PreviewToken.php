<?php

declare(strict_types=1);

namespace Jpz\Stores\Routing;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Token del link di anteprima di una pagina negozio spenta.
 *
 * È un HMAC con la chiave segreta del negozio online: chi non ha il link dal
 * back office non può indovinarlo.
 */
final class PreviewToken
{
    public const PARAM = 'preview';

    public static function generate(int $idStore): string
    {
        return substr(hash_hmac('sha256', 'jpz_stores-preview-' . $idStore, _COOKIE_KEY_), 0, 32);
    }

    public static function isValid(int $idStore, string $token): bool
    {
        return $token !== '' && hash_equals(self::generate($idStore), $token);
    }
}
