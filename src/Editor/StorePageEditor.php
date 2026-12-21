<?php

declare(strict_types=1);

namespace Jpz\Stores\Editor;

use Configuration;
use Context;
use Jpz\Stores\Image\StorePhotoStorage;
use Jpz\Stores\Presenter\StorePagePresenter;
use Jpz\Stores\Repository\StorePageRepository;
use Jpz\Stores\Routing\PreviewToken;
use Jpz\Stores\Routing\StorePageRoutes;
use Language;
use Manufacturer;
use Store;
use Tools;
use Validate;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Lettura e modifica di una pagina negozio fuori dal back office (strumenti MCP).
 *
 * Applica le stesse regole del form del back office: slug unico per lingua e
 * nel formato delle rotte, lunghezze delle colonne, HTML pulito, link Google in
 * https, marche esistenti. Prima valida tutto, poi salva: se un valore non va
 * bene non cambia niente.
 */
final class StorePageEditor
{
    /** Lunghezza massima dei campi per lingua (colonne di jpz_store_page_lang). */
    public const LANG_LIMITS = [
        'slug' => 128,
        'title' => 255,
        'meta_title' => 255,
        'meta_description' => 512,
        'content' => null,
    ];

    public const GOOGLE_URL_LIMIT = 255;
    public const LEGEND_LIMIT = 255;

    private readonly StorePageRepository $repository;
    private readonly StorePhotoStorage $photos;

    public function __construct(
        private readonly Context $context,
        ?StorePageRepository $repository = null,
        ?StorePhotoStorage $photos = null,
    ) {
        $this->repository = $repository ?? new StorePageRepository();
        $this->photos = $photos ?? new StorePhotoStorage();
    }

    /**
     * Negozi del back office con lo stato della loro pagina.
     *
     * @return list<array<string, mixed>>
     */
    public function listPages(?int $idLang = null): array
    {
        $idLang ??= (int) Configuration::get('PS_LANG_DEFAULT');
        $presenter = $this->presenter();
        $pages = [];
        foreach ($this->repository->listStores($idLang, $this->shopId()) as $store) {
            $page = $this->repository->find($store['id_store']);
            $fields = $page['lang'][$idLang] ?? [];
            $pages[] = [
                'id_store' => $store['id_store'],
                'name' => $store['name'],
                'city' => $store['city'],
                'store_active' => $store['store_active'],
                'page_active' => $store['page_active'],
                'slug' => (string) ($fields['slug'] ?? ''),
                'title' => (string) ($fields['title'] ?? ''),
                'has_meta' => ($fields['meta_title'] ?? '') !== '' && ($fields['meta_description'] ?? '') !== '',
                'has_content' => trim(strip_tags((string) ($fields['content'] ?? ''))) !== '',
                'has_google_business_url' => ($page['google_business_url'] ?? '') !== '',
                'manufacturers' => count($page['manufacturers'] ?? []),
                'photos' => count($this->repository->findPhotos($store['id_store'])),
                'url' => $this->safeUrl(fn (): ?string => $presenter->getUrl($store['id_store'], $idLang)),
            ];
        }

        return $pages;
    }

    /**
     * Tutti i dati di una pagina, in ogni lingua.
     *
     * @return array<string, mixed>
     */
    public function get(int $idStore): array
    {
        $store = $this->loadStore($idStore);
        $page = $this->repository->find($idStore);
        $presenter = $this->presenter();
        $defaultSlug = (string) Tools::str2url((string) $store->city);

        $translations = [];
        foreach ($this->languages() as $language) {
            $idLang = (int) $language['id_lang'];
            $fields = $page['lang'][$idLang] ?? [];
            $slug = (string) ($fields['slug'] ?? '');
            $entry = ['id_lang' => $idLang];
            foreach (StorePageRepository::LANG_FIELDS as $field) {
                $entry[$field] = (string) ($fields[$field] ?? '');
            }
            if ($slug === '') {
                $entry['slug_default'] = $defaultSlug;
            }
            $entry['url'] = $slug === '' ? null : $this->safeUrl(fn (): ?string => $presenter->getUrl($idStore, $idLang, $slug));
            $entry['preview_url'] = $slug === '' ? null : $this->safeUrl(fn (): ?string => $presenter->getUrl(
                $idStore,
                $idLang,
                $slug,
                [PreviewToken::PARAM => PreviewToken::generate($idStore)]
            ));
            $translations[(string) $language['iso_code']] = $entry;
        }

        $idLangDefault = (int) Configuration::get('PS_LANG_DEFAULT');
        $photos = [];
        foreach ($this->repository->findPhotos($idStore) as $photo) {
            $legend = [];
            foreach ($this->languages() as $language) {
                $legend[(string) $language['iso_code']] = (string) ($photo['legend'][(int) $language['id_lang']] ?? '');
            }
            $photos[] = [
                'id_photo' => $photo['id_photo'],
                'position' => $photo['position'],
                'url' => $this->safeUrl(fn (): ?string => $this->context->link->getMediaLink(
                    $this->photos->getRelativePath($photo['filename'], StorePhotoStorage::WIDTH_SMALL, 'jpg')
                )),
                'legend' => $legend,
            ];
        }

        $manufacturers = [];
        foreach ($page['manufacturers'] ?? [] as $idManufacturer) {
            $manufacturer = new Manufacturer($idManufacturer, $idLangDefault);
            $manufacturers[] = [
                'id_manufacturer' => $idManufacturer,
                'name' => Validate::isLoadedObject($manufacturer) ? (string) $manufacturer->name : null,
                'active' => Validate::isLoadedObject($manufacturer) && (bool) $manufacturer->active,
            ];
        }

        return [
            'id_store' => $idStore,
            'store' => [
                'name' => is_array($store->name) ? (string) ($store->name[$idLangDefault] ?? reset($store->name)) : (string) $store->name,
                'active' => (bool) $store->active,
                'address1' => (string) $store->address1,
                'postcode' => (string) $store->postcode,
                'city' => (string) $store->city,
                'phone' => (string) $store->phone,
                'latitude' => (string) $store->latitude,
                'longitude' => (string) $store->longitude,
                'note' => 'Address, phone, opening hours and coordinates are edited in the back office (Shop parameters > Contact > Stores), not here.',
            ],
            'page_saved' => $page !== null,
            'active' => (bool) ($page['active'] ?? false),
            'google_business_url' => (string) ($page['google_business_url'] ?? ''),
            'manufacturers' => $manufacturers,
            'date_upd' => $page['date_upd'] ?? null,
            'translations' => $translations,
            'photos' => $photos,
            'length_limits' => self::LANG_LIMITS + ['google_business_url' => self::GOOGLE_URL_LIMIT, 'photo_legend' => self::LEGEND_LIMIT],
        ];
    }

    /**
     * Modifica una pagina: cambiano solo i campi e le lingue presenti in $data.
     *
     * @param array<string, mixed> $data
     *
     * @return list<string> campi modificati (es. "title.it", "active")
     *
     * @throws InvalidStorePageDataException
     */
    public function update(int $idStore, array $data): array
    {
        $store = $this->loadStore($idStore);
        $violations = [];
        $unknown = array_diff(array_keys($data), array_merge(
            StorePageRepository::LANG_FIELDS,
            ['active', 'google_business_url', 'manufacturers', 'photos']
        ));
        foreach ($unknown as $field) {
            $violations[] = sprintf('unknown field "%s"', $field);
        }

        $current = $this->repository->find($idStore);
        $defaultSlug = (string) Tools::str2url((string) $store->city);
        $page = [
            'active' => (bool) ($current['active'] ?? false),
            'google_business_url' => (string) ($current['google_business_url'] ?? ''),
            'manufacturers' => $current['manufacturers'] ?? [],
        ];
        $lang = [];
        foreach ($this->languages() as $language) {
            $idLang = (int) $language['id_lang'];
            foreach (StorePageRepository::LANG_FIELDS as $field) {
                $lang[$idLang][$field] = (string) ($current['lang'][$idLang][$field] ?? '');
            }
            if ($lang[$idLang]['slug'] === '') {
                // Come il form: uno slug vuoto diventa quello della città.
                $lang[$idLang]['slug'] = $defaultSlug;
            }
        }

        $changed = [];
        foreach (StorePageRepository::LANG_FIELDS as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            if (!is_array($data[$field]) || $data[$field] === []) {
                $violations[] = sprintf('%s must be an object of language => text', $field);
                continue;
            }
            foreach ($data[$field] as $languageKey => $value) {
                $idLang = $this->resolveLanguage((string) $languageKey);
                if ($idLang === null) {
                    $violations[] = sprintf('%s: unknown language "%s"', $field, $languageKey);
                    continue;
                }
                if (!is_string($value)) {
                    $violations[] = sprintf('%s.%s must be a string', $field, $languageKey);
                    continue;
                }
                $value = trim($value);
                $iso = $this->isoCode($idLang);
                foreach ($this->validateLangField($field, $value, $idLang, $idStore) as $violation) {
                    $violations[] = sprintf('%s.%s: %s', $field, $iso, $violation);
                }
                $lang[$idLang][$field] = $value;
                $changed[] = $field . '.' . $iso;
            }
        }

        if (array_key_exists('google_business_url', $data)) {
            $url = is_string($data['google_business_url']) ? trim($data['google_business_url']) : null;
            if ($url === null) {
                $violations[] = 'google_business_url must be a string';
            } elseif ($url !== '' && (
                mb_strlen($url) > self::GOOGLE_URL_LIMIT
                || !filter_var($url, FILTER_VALIDATE_URL)
                || !str_starts_with(strtolower($url), 'https://')
            )) {
                $violations[] = sprintf('google_business_url must be an https URL of at most %d characters', self::GOOGLE_URL_LIMIT);
            } else {
                $page['google_business_url'] = $url;
                $changed[] = 'google_business_url';
            }
        }

        if (array_key_exists('manufacturers', $data)) {
            if (!is_array($data['manufacturers']) || !array_is_list($data['manufacturers'])) {
                $violations[] = 'manufacturers must be a list of brand IDs';
            } else {
                $ids = [];
                foreach ($data['manufacturers'] as $id) {
                    if (!is_int($id) || $id <= 0) {
                        $violations[] = sprintf('manufacturers: "%s" is not a brand ID', is_scalar($id) ? (string) $id : gettype($id));
                        continue;
                    }
                    if (!Validate::isLoadedObject(new Manufacturer($id))) {
                        $violations[] = sprintf('manufacturers: brand %d does not exist', $id);
                        continue;
                    }
                    $ids[$id] = $id;
                }
                $page['manufacturers'] = array_values($ids);
                $changed[] = 'manufacturers';
            }
        }

        $photoUpdates = [];
        if (array_key_exists('photos', $data)) {
            $photoUpdates = $this->validatePhotos($idStore, $data['photos'], $violations);
            foreach ($photoUpdates as $idPhoto => $_) {
                $changed[] = 'photos.' . $idPhoto;
            }
        }

        if (array_key_exists('active', $data)) {
            if (!is_bool($data['active'])) {
                $violations[] = 'active must be true or false';
            } else {
                $page['active'] = $data['active'];
                $changed[] = 'active';
            }
        }

        if ($page['active']) {
            // Una pagina pubblicata deve avere il titolo (H1) in ogni lingua attiva.
            // Si controlla quando la si attiva o quando si cambiano i titoli, così
            // una pagina già attiva resta modificabile negli altri campi.
            $checkAll = ($data['active'] ?? null) === true;
            foreach ($this->languages() as $language) {
                if (!$language['active']) {
                    continue;
                }
                $idLang = (int) $language['id_lang'];
                $touched = in_array('title.' . $language['iso_code'], $changed, true);
                if (($checkAll || $touched) && $lang[$idLang]['title'] === '') {
                    $violations[] = sprintf('title.%s cannot be empty while the page is active', $language['iso_code']);
                }
            }
        }

        if ($violations !== []) {
            throw new InvalidStorePageDataException(array_values(array_unique($violations)));
        }

        if ($changed === []) {
            return [];
        }

        if (!$this->repository->save($idStore, $page, $lang)) {
            throw new \RuntimeException('The store page could not be saved.');
        }
        foreach ($photoUpdates as $idPhoto => $photo) {
            $this->repository->updatePhoto($idPhoto, $photo['position'], $photo['legend']);
        }

        return $changed;
    }

    /**
     * @return list<string>
     */
    private function validateLangField(string $field, string $value, int $idLang, int $idStore): array
    {
        $violations = [];
        $limit = self::LANG_LIMITS[$field];
        if ($limit !== null && mb_strlen($value) > $limit) {
            $violations[] = sprintf('%d characters, at most %d allowed', mb_strlen($value), $limit);
        }

        switch ($field) {
            case 'slug':
                if (!preg_match('/^' . StorePageRoutes::SLUG_PATTERN . '$/', $value)) {
                    $violations[] = 'only lowercase letters, digits and single dashes (e.g. "san-dona-di-piave")';
                } elseif ($this->repository->isSlugTaken($value, $idLang, $idStore)) {
                    $violations[] = sprintf('"%s" is already used by another store', $value);
                }
                break;
            case 'content':
                if ($value !== '' && !Validate::isCleanHtml($value, (bool) Configuration::get('PS_ALLOW_HTML_IFRAME'))) {
                    $violations[] = 'contains forbidden code (script or JavaScript events)';
                }
                break;
            default:
                // Testi semplici: niente markup nei titoli e nella meta description.
                if ($value !== strip_tags($value)) {
                    $violations[] = 'plain text only, no HTML';
                }
        }

        return $violations;
    }

    /**
     * @param list<string> $violations
     *
     * @return array<int, array{position: int, legend: array<int, string>}> per id_photo
     */
    private function validatePhotos(int $idStore, mixed $photos, array &$violations): array
    {
        if (!is_array($photos) || !array_is_list($photos)) {
            $violations[] = 'photos must be a list of {id_photo, legend, position}';

            return [];
        }

        $existing = [];
        foreach ($this->repository->findPhotos($idStore) as $photo) {
            $existing[$photo['id_photo']] = $photo;
        }

        $updates = [];
        foreach ($photos as $index => $photo) {
            $idPhoto = is_array($photo) ? ($photo['id_photo'] ?? null) : null;
            if (!is_int($idPhoto) || !isset($existing[$idPhoto])) {
                $violations[] = sprintf('photos[%d]: id_photo is not a photo of this store', $index);
                continue;
            }
            $extra = array_diff(array_keys($photo), ['id_photo', 'legend', 'position']);
            if ($extra !== []) {
                $violations[] = sprintf('photos[%d]: unknown field(s) %s', $index, implode(', ', $extra));
            }

            $position = $existing[$idPhoto]['position'];
            if (array_key_exists('position', $photo)) {
                if (!is_int($photo['position']) || $photo['position'] < 0) {
                    $violations[] = sprintf('photos[%d].position must be a positive integer', $index);
                } else {
                    $position = $photo['position'];
                }
            }

            $legend = [];
            if (array_key_exists('legend', $photo)) {
                if (!is_array($photo['legend'])) {
                    $violations[] = sprintf('photos[%d].legend must be an object of language => text', $index);
                } else {
                    foreach ($photo['legend'] as $languageKey => $text) {
                        $idLang = $this->resolveLanguage((string) $languageKey);
                        if ($idLang === null) {
                            $violations[] = sprintf('photos[%d].legend: unknown language "%s"', $index, $languageKey);
                            continue;
                        }
                        $text = is_string($text) ? trim($text) : null;
                        if ($text === null || mb_strlen($text) > self::LEGEND_LIMIT || $text !== strip_tags($text)) {
                            $violations[] = sprintf('photos[%d].legend.%s must be plain text of at most %d characters', $index, $languageKey, self::LEGEND_LIMIT);
                            continue;
                        }
                        $legend[$idLang] = $text;
                    }
                }
            }

            $updates[$idPhoto] = ['position' => $position, 'legend' => $legend];
        }

        return $updates;
    }

    private function loadStore(int $idStore): Store
    {
        $store = new Store($idStore, (int) Configuration::get('PS_LANG_DEFAULT'));
        if (!Validate::isLoadedObject($store)) {
            throw new InvalidStorePageDataException([sprintf('store %d does not exist', $idStore)]);
        }

        return $store;
    }

    private function resolveLanguage(string $key): ?int
    {
        foreach ($this->languages() as $language) {
            if ($key === (string) $language['id_lang'] || strtolower($key) === strtolower((string) $language['iso_code'])) {
                return (int) $language['id_lang'];
            }
        }

        return null;
    }

    private function isoCode(int $idLang): string
    {
        foreach ($this->languages() as $language) {
            if ((int) $language['id_lang'] === $idLang) {
                return (string) $language['iso_code'];
            }
        }

        return (string) $idLang;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function languages(): array
    {
        return Language::getLanguages(false, $this->shopId());
    }

    private function shopId(): int
    {
        return (int) ($this->context->shop->id ?? Configuration::get('PS_SHOP_DEFAULT'));
    }

    private function presenter(): StorePagePresenter
    {
        return new StorePagePresenter($this->context, $this->repository, $this->photos);
    }

    /**
     * Gli URL dipendono dal dispatcher: se fuori contesto non si possono
     * generare, si restituisce null invece di far fallire tutta la risposta.
     */
    private function safeUrl(callable $build): ?string
    {
        try {
            $url = $build();

            return is_string($url) && $url !== '' ? $url : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
