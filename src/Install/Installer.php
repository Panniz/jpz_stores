<?php

declare(strict_types=1);

namespace Jpz\Stores\Install;

use Configuration;
use Db;
use Jpz\Stores\Image\StorePhotoStorage;
use Jpz\Stores\Repository\StorePageRepository;
use Jpz\Stores\Routing\StorePageRoutes;
use Language;
use Module;
use Store;
use Tab;
use Tools;
use Validate;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Tabelle, Tab del back office e pagine iniziali (spente) per i negozi esistenti.
 */
final class Installer
{
    public const TAB_CLASS_NAME = 'AdminJpzStores';

    public const CONFIG_HOME_BLOCK = 'JPZ_STORES_HOME_BLOCK';

    public function install(Module $module): bool
    {
        return $this->installTables()
            && $this->installTab($module)
            && $this->hideControllerMeta()
            && Configuration::updateValue(self::CONFIG_HOME_BLOCK, 0)
            && $this->createDraftPages();
    }

    public function uninstall(): bool
    {
        (new StorePhotoStorage())->deleteAll();
        Configuration::deleteByName(self::CONFIG_HOME_BLOCK);

        return $this->uninstallTab() && $this->uninstallTables();
    }

    public function installTables(): bool
    {
        $prefix = _DB_PREFIX_;
        $engine = _MYSQL_ENGINE_;
        $queries = [
            "CREATE TABLE IF NOT EXISTS `{$prefix}" . StorePageRepository::TABLE . "` (
                `id_store` INT UNSIGNED NOT NULL,
                `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
                `google_business_url` VARCHAR(255) NOT NULL DEFAULT '',
                `manufacturers` VARCHAR(1000) NOT NULL DEFAULT '',
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_store`)
            ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            "CREATE TABLE IF NOT EXISTS `{$prefix}" . StorePageRepository::TABLE_LANG . "` (
                `id_store` INT UNSIGNED NOT NULL,
                `id_lang` INT UNSIGNED NOT NULL,
                `slug` VARCHAR(128) NOT NULL DEFAULT '',
                `title` VARCHAR(255) NOT NULL DEFAULT '',
                `meta_title` VARCHAR(255) NOT NULL DEFAULT '',
                `meta_description` VARCHAR(512) NOT NULL DEFAULT '',
                `content` MEDIUMTEXT NULL,
                PRIMARY KEY (`id_store`, `id_lang`),
                KEY `slug` (`id_lang`, `slug`)
            ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            "CREATE TABLE IF NOT EXISTS `{$prefix}" . StorePageRepository::TABLE_PHOTO . "` (
                `id_photo` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_store` INT UNSIGNED NOT NULL,
                `filename` VARCHAR(32) NOT NULL,
                `position` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id_photo`),
                KEY `id_store` (`id_store`, `position`)
            ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            "CREATE TABLE IF NOT EXISTS `{$prefix}" . StorePageRepository::TABLE_PHOTO_LANG . "` (
                `id_photo` INT UNSIGNED NOT NULL,
                `id_lang` INT UNSIGNED NOT NULL,
                `legend` VARCHAR(255) NOT NULL DEFAULT '',
                PRIMARY KEY (`id_photo`, `id_lang`)
            ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        ];

        foreach ($queries as $query) {
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }

        return true;
    }

    /**
     * PrestaShop registra il controller `store` tra le pagine di SEO e URL come
     * "configurabile", ma da solo non ha un URL: serve lo slug del negozio.
     * gsitemap chiede il link di ogni pagina configurabile e la rigenerazione
     * della sitemap finiva in errore 500. Nella sitemap le pagine dei singoli
     * negozi entrano da hookGSitemapAppendUrls().
     */
    public function hideControllerMeta(): bool
    {
        return Db::getInstance()->update(
            'meta',
            ['configurable' => 0],
            'page = \'' . pSQL(StorePageRoutes::ROUTE_NAME) . '\''
        );
    }

    /**
     * Una pagina spenta per ogni negozio, con l'indirizzo ricavato dalla città
     * (es. "san-dona-di-piave"): si accende dal back office dopo aver scritto i testi.
     */
    public function createDraftPages(): bool
    {
        $repository = new StorePageRepository();
        $languages = Language::getIDs(false);

        foreach (Store::getStores((int) Configuration::get('PS_LANG_DEFAULT')) as $row) {
            $idStore = (int) $row['id_store'];
            if ($repository->find($idStore) !== null) {
                continue;
            }

            $slug = $this->uniqueSlug($repository, (string) Tools::str2url((string) $row['city']), $idStore, $languages);
            $lang = [];
            foreach ($languages as $idLang) {
                $lang[(int) $idLang] = ['slug' => $slug];
            }

            if (!$repository->save($idStore, ['active' => false, 'google_business_url' => '', 'manufacturers' => []], $lang)) {
                return false;
            }
        }

        return true;
    }

    public function installTab(Module $module): bool
    {
        if (Tab::getIdFromClassName(self::TAB_CLASS_NAME)) {
            return true;
        }

        // Sotto Parametri negozio > Contatti, accanto a "Negozi"; nascosta se il menu non c'è.
        $idParent = (int) Tab::getIdFromClassName('AdminParentStores');

        $tab = new Tab();
        $tab->class_name = self::TAB_CLASS_NAME;
        $tab->route_name = 'jpz_stores_index';
        $tab->module = $module->name;
        $tab->id_parent = $idParent > 0 ? $idParent : -1;
        $tab->active = 1;
        $tab->name = [];
        foreach (Language::getLanguages(false) as $language) {
            $tab->name[(int) $language['id_lang']] = match ($language['iso_code']) {
                'it' => 'Pagine negozi',
                'de' => 'Geschäftsseiten',
                default => 'Store pages',
            };
        }

        return $tab->add();
    }

    /**
     * @param list<int> $languages
     */
    private function uniqueSlug(StorePageRepository $repository, string $base, int $idStore, array $languages): string
    {
        $base = $base !== '' ? $base : 'negozio-' . $idStore;
        $slug = $base;
        for ($i = 2; $this->isTakenInAnyLanguage($repository, $slug, $idStore, $languages); ++$i) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    /**
     * @param list<int> $languages
     */
    private function isTakenInAnyLanguage(StorePageRepository $repository, string $slug, int $idStore, array $languages): bool
    {
        foreach ($languages as $idLang) {
            if ($repository->isSlugTaken($slug, (int) $idLang, $idStore)) {
                return true;
            }
        }

        return false;
    }

    private function uninstallTab(): bool
    {
        $idTab = (int) Tab::getIdFromClassName(self::TAB_CLASS_NAME);
        if (!$idTab) {
            return true;
        }
        $tab = new Tab($idTab);

        return Validate::isLoadedObject($tab) ? $tab->delete() : true;
    }

    private function uninstallTables(): bool
    {
        foreach ([
            StorePageRepository::TABLE,
            StorePageRepository::TABLE_LANG,
            StorePageRepository::TABLE_PHOTO,
            StorePageRepository::TABLE_PHOTO_LANG,
        ] as $table) {
            if (!Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . $table . '`')) {
                return false;
            }
        }

        return true;
    }
}
