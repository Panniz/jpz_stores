<?php

declare(strict_types=1);

use Jpz\Stores\Presenter\StorePagePresenter;
use Jpz\Stores\Repository\StorePageRepository;
use Jpz\Stores\Routing\PreviewToken;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Pagina di un negozio: /{lingua}/{pagina negozi}/{slug}, es. /it/negozi/jesolo.
 *
 * Uno slug di un'altra lingua porta (301) all'indirizzo della lingua corrente.
 * Una pagina spenta si vede solo con il link di anteprima del back office,
 * marcata noindex.
 */
class Jpz_StoresStoreModuleFrontController extends ModuleFrontController
{
    /** @var Jpz_Stores */
    public $module;

    public $ssl = true;

    /** @var array<string, mixed>|null */
    private ?array $storePage = null;

    private bool $preview = false;

    public function init(): void
    {
        parent::init();

        $repository = new StorePageRepository();
        $slug = (string) Tools::getValue('rewrite');
        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;

        $idStore = $repository->findStoreIdBySlug($slug, $idLang, $idShop);
        if ($idStore === null) {
            $idStore = $repository->findStoreIdBySlug($slug, $idLang, $idShop, true);
            if ($idStore !== null && PreviewToken::isValid($idStore, (string) Tools::getValue(PreviewToken::PARAM))) {
                $this->preview = true;
            } elseif (($otherLanguage = $repository->findStoreIdBySlugInAnyLanguage($slug, $idShop)) !== null) {
                $url = $this->getPresenter()->getUrl($otherLanguage, $idLang);
                if ($url !== null) {
                    Tools::redirect($url, __PS_BASE_URI__, null, ['HTTP/1.1 301 Moved Permanently']);
                }
                $idStore = null;
            } else {
                $idStore = null;
            }
        }

        if ($idStore !== null) {
            $this->storePage = $this->getPresenter()->present($idStore, $this->context->language);
        }

        if ($this->storePage !== null && !$this->preview) {
            $this->canonicalRedirection($this->storePage['url']);
        }
    }

    public function initContent(): void
    {
        parent::initContent();

        if ($this->storePage === null) {
            http_response_code(404);
            $this->setTemplate('errors/404');

            return;
        }

        $this->module->registerFrontAssets();
        $this->context->smarty->assign([
            'jpz_store' => $this->storePage,
            'jpz_store_preview' => $this->preview,
            'jpz_stores_index_url' => $this->context->link->getPageLink('stores', true),
        ]);

        $this->setTemplate('module:jpz_stores/views/templates/front/store.tpl');
    }

    public function getTemplateVarPage(): array
    {
        $page = parent::getTemplateVarPage();
        if ($this->storePage === null) {
            $page['meta']['robots'] = 'noindex';
            $page['title'] = $this->trans('Page not found', [], 'Shop.Theme.Global');

            return $page;
        }

        $title = $this->storePage['meta_title'] !== '' ? $this->storePage['meta_title'] : $this->storePage['title'];
        $page['title'] = $title;
        $page['meta']['title'] = $title;
        if ($this->storePage['meta_description'] !== '') {
            $page['meta']['description'] = $this->storePage['meta_description'];
        }
        if ($this->preview) {
            $page['meta']['robots'] = 'noindex,nofollow';
        }
        $page['body_classes']['page-store-detail'] = true;

        return $page;
    }

    public function getCanonicalURL(): string
    {
        return $this->storePage['url'] ?? '';
    }

    /**
     * Ogni lingua ha il suo slug: il core ripeterebbe quello corrente.
     *
     * @return array<string, string>
     */
    protected function getAlternativeLangsUrl(): array
    {
        if ($this->storePage === null || $this->preview) {
            return [];
        }

        $languages = Language::getLanguages(true, $this->context->shop->id);
        if (count($languages) < 2) {
            return [];
        }

        $urls = $this->getPresenter()->getUrls((int) $this->storePage['id_store']);
        $alternatives = [];
        foreach ($languages as $language) {
            if (isset($urls[(int) $language['id_lang']])) {
                $alternatives[$language['language_code']] = $urls[(int) $language['id_lang']];
            }
        }

        return $alternatives;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getBreadcrumbLinks(): array
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        $breadcrumb['links'][] = [
            'title' => $this->trans('Our stores', [], 'Shop.Theme.Global'),
            'url' => $this->context->link->getPageLink('stores', true),
        ];
        if ($this->storePage !== null) {
            $breadcrumb['links'][] = [
                'title' => $this->storePage['name'],
                'url' => $this->storePage['url'],
            ];
        }

        return $breadcrumb;
    }

    private function getPresenter(): StorePagePresenter
    {
        return $this->module->getPresenter();
    }
}
