<?php

declare(strict_types=1);

use Jpz\Stores\Install\Installer;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.2.2: la pagina generica del controller `store` esce da SEO e URL, perché
 * faceva fallire con un 500 la rigenerazione della sitemap di gsitemap.
 */
function upgrade_module_1_2_2(Jpz_Stores $module): bool
{
    return (new Installer())->hideControllerMeta();
}
