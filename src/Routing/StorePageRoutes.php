<?php

declare(strict_types=1);

namespace Jpz\Stores\Routing;

use Db;
use DbQuery;
use Dispatcher;
use Language;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Rotte multilingua delle pagine negozio: /it/negozi/jesolo, /en/stores/jesolo...
 *
 * Il prefisso è l'URL della pagina "Negozi" di PrestaShop in quella lingua
 * (Preferenze > SEO e URL, pagina `stores`), così le pagine stanno "sotto" la
 * pagina indice. moduleRoutes non permette regole diverse per lingua, quindi le
 * rotte si aggiungono da actionAfterLoadRoutes, lingua per lingua.
 */
final class StorePageRoutes
{
    public const ROUTE_NAME = 'module-jpz_stores-store';

    /** Prefisso usato se la pagina "Negozi" non ha un URL nella lingua. */
    public const FALLBACK_PREFIX = 'stores';

    public const SLUG_PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*';

    /** @var array<int, array<int, string>> prefissi per negozio online e lingua */
    private static array $prefixes = [];

    public function register(Dispatcher $dispatcher, int $idShop): void
    {
        foreach ($this->getPrefixes($idShop) as $idLang => $prefix) {
            $dispatcher->addRoute(
                self::ROUTE_NAME,
                $prefix . '/{rewrite}',
                'store',
                $idLang,
                ['rewrite' => ['regexp' => self::SLUG_PATTERN, 'param' => 'rewrite']],
                ['fc' => 'module', 'module' => 'jpz_stores', 'controller' => 'store'],
                $idShop
            );
        }
    }

    /**
     * @return array<int, string> prefisso per id_lang
     */
    public function getPrefixes(int $idShop): array
    {
        if (isset(self::$prefixes[$idShop])) {
            return self::$prefixes[$idShop];
        }

        $rewrites = [];
        foreach (Db::getInstance()->executeS(
            (new DbQuery())
                ->select('ml.id_lang, ml.url_rewrite')
                ->from('meta', 'm')
                ->innerJoin('meta_lang', 'ml', 'ml.id_meta = m.id_meta AND ml.id_shop = ' . $idShop)
                ->where('m.page = \'stores\'')
        ) ?: [] as $row) {
            $rewrites[(int) $row['id_lang']] = trim((string) $row['url_rewrite'], '/');
        }

        $prefixes = [];
        foreach (Language::getIDs(false, $idShop) as $idLang) {
            $rewrite = $rewrites[(int) $idLang] ?? '';
            $prefixes[(int) $idLang] = $rewrite !== '' ? $rewrite : self::FALLBACK_PREFIX;
        }

        return self::$prefixes[$idShop] = $prefixes;
    }
}
