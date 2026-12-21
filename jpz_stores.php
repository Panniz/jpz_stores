<?php

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
    return;
}

require_once __DIR__ . '/vendor/autoload.php';

use Jpz\Stores\Image\StorePhotoStorage;
use Jpz\Stores\Install\Installer;
use Jpz\Stores\Presenter\StorePagePresenter;
use Jpz\Stores\Repository\StorePageRepository;
use Jpz\Stores\Routing\StorePageRoutes;
use PrestaShop\PrestaShop\Adapter\SymfonyContainer;

/**
 * Una pagina per ogni negozio fisico (/it/negozi/jesolo, /en/stores/jesolo...)
 * per la ricerca locale: indirizzo, orari, telefono e coordinate vengono dai
 * negozi del back office; testi, foto, brand e scheda Google dalla pagina del
 * modulo (Parametri negozio > Contatti > Pagine negozi). I dati strutturati
 * ShoeStore si generano da quei dati.
 */
class Jpz_Stores extends Module
{
    private const HOOKS = [
        'actionAfterLoadRoutes',
        'displayHome',
        'displayStorePageLink',
        'gSitemapAppendUrls',
        'actionObjectStoreDeleteAfter',
    ];

    public $controllers = ['store'];

    public function __construct()
    {
        $this->name = 'jpz_stores';
        $this->tab = 'front_office_features';
        $this->version = '1.2.0';
        $this->author = 'Jacopo Zane';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('JPZ Pagine negozi', [], 'Modules.Jpzstores.Admin');
        $this->description = $this->trans('Una pagina per ogni negozio fisico, con orari, mappa, foto, brand e dati strutturati ShoeStore.', [], 'Modules.Jpzstores.Admin');
        $this->ps_versions_compliancy = ['min' => '9.0.0', 'max' => _PS_VERSION_];
    }

    /**
     * Fa trovare al server MCP di PrestaShop (ps_mcp_server) gli strumenti
     * in src/Mcp: elenco, lettura e modifica delle pagine negozio.
     */
    public function isMcpCompliant(): bool
    {
        return true;
    }

    public function isUsingNewTranslationSystem(): bool
    {
        return true;
    }

    public function install(): bool
    {
        return parent::install()
            && $this->registerHook(self::HOOKS)
            && (new Installer())->install($this);
    }

    public function uninstall(): bool
    {
        return (new Installer())->uninstall() && parent::uninstall();
    }

    public function getContent(): string
    {
        $router = SymfonyContainer::getInstance()?->get('router');
        if ($router !== null) {
            Tools::redirectAdmin($router->generate('jpz_stores_index'));
        }

        return '';
    }

    /**
     * Rotte multilingua delle pagine negozio (vedi StorePageRoutes).
     */
    public function hookActionAfterLoadRoutes(array $params): void
    {
        if (isset($params['dispatcher']) && $params['dispatcher'] instanceof Dispatcher) {
            (new StorePageRoutes())->register($params['dispatcher'], (int) ($params['id_shop'] ?? $this->context->shop->id));
        }
    }

    /**
     * Blocco "I nostri negozi" in home, se attivato nel back office.
     */
    public function hookDisplayHome(array $params): string
    {
        if (!Configuration::get(Installer::CONFIG_HOME_BLOCK)) {
            return '';
        }

        $cards = $this->getPresenter()->presentCards((int) $this->context->language->id);
        if ($cards === []) {
            return '';
        }

        $this->registerFrontAssets();
        $this->context->smarty->assign([
            'jpz_stores_cards' => $cards,
            'jpz_stores_index_url' => $this->context->link->getPageLink('stores', true),
        ]);

        return $this->fetch('module:jpz_stores/views/templates/hook/home.tpl');
    }

    /**
     * Link alla pagina di un negozio, per il tema (pagina "Negozi"):
     * {hook h='displayStorePageLink' id_store=$store.id}
     */
    public function hookDisplayStorePageLink(array $params): string
    {
        $idStore = (int) ($params['id_store'] ?? 0);
        if ($idStore <= 0 || !in_array($idStore, (new StorePageRepository())->findActiveStoreIds((int) $this->context->shop->id), true)) {
            return '';
        }

        $url = $this->getPresenter()->getUrl($idStore, (int) $this->context->language->id);
        if ($url === null) {
            return '';
        }

        $this->context->smarty->assign([
            'jpz_store_url' => $url,
            'jpz_store_name' => (string) ($params['name'] ?? ''),
        ]);

        return $this->fetch('module:jpz_stores/views/templates/hook/store_link.tpl');
    }

    /**
     * Pagine negozio nella sitemap del modulo gsitemap.
     *
     * @return list<array<string, mixed>>
     */
    public function hookGSitemapAppendUrls(array $params): array
    {
        $idLang = (int) ($params['lang']['id_lang'] ?? 0);
        if ($idLang <= 0) {
            return [];
        }

        $presenter = $this->getPresenter();
        $repository = new StorePageRepository();
        $links = [];
        foreach ($repository->findActiveStoreIds((int) $this->context->shop->id) as $idStore) {
            $url = $presenter->getUrl($idStore, $idLang);
            if ($url === null) {
                continue;
            }
            $page = $repository->find($idStore);
            $links[] = [
                'page' => 'module-jpz_stores-store',
                'link' => $url,
                'lastmod' => $page['date_upd'] ?? '',
                'images' => array_map(
                    static fn (array $photo): array => ['link' => $photo['large']],
                    $presenter->presentPhotos($idStore, $idLang, '')
                ),
            ];
        }

        return $links;
    }

    /**
     * Un negozio cancellato dal back office si porta via la sua pagina e le foto.
     */
    public function hookActionObjectStoreDeleteAfter(array $params): void
    {
        $store = $params['object'] ?? null;
        if (!$store instanceof Store || !$store->id) {
            return;
        }

        $repository = new StorePageRepository();
        $storage = new StorePhotoStorage();
        foreach ($repository->findPhotos((int) $store->id) as $photo) {
            $storage->delete($photo['filename']);
            $repository->deletePhoto($photo['id_photo']);
        }
        $repository->delete((int) $store->id);
    }

    public function registerFrontAssets(): void
    {
        $controller = $this->context->controller;
        if ($controller instanceof FrontController) {
            $controller->registerStylesheet('jpz-stores', 'modules/' . $this->name . '/views/css/front.css');
        }
    }

    public function getPresenter(): StorePagePresenter
    {
        return new StorePagePresenter($this->context);
    }
}
