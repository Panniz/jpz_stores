<?php

declare(strict_types=1);

namespace Jpz\Stores\Presenter;

use Configuration;
use Context;
use Country;
use Jpz\Stores\Hours\OpeningHoursParser;
use Jpz\Stores\Image\StaticMapRenderer;
use Jpz\Stores\Image\StorePhotoStorage;
use Jpz\Stores\Repository\StorePageRepository;
use Jpz\Stores\Schema\StoreSchemaBuilder;
use Language;
use Link;
use Manufacturer;
use PrestaShop\PrestaShop\Adapter\Presenter\Store\StorePresenter;
use State;
use Store;
use Tools;
use Validate;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Prepara i dati delle pagine negozio per i template del front office.
 *
 * Indirizzo e orari passano dal presenter dei negozi di PrestaShop, lo stesso
 * della pagina "Negozi", così le due pagine mostrano gli stessi dati.
 */
final class StorePagePresenter
{
    private const MODULE = 'jpz_stores';

    private const DAY_NAMES = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public function __construct(
        private readonly Context $context,
        private readonly StorePageRepository $repository = new StorePageRepository(),
        private readonly StorePhotoStorage $photos = new StorePhotoStorage(),
        private readonly OpeningHoursParser $hoursParser = new OpeningHoursParser(),
        private readonly StoreSchemaBuilder $schemaBuilder = new StoreSchemaBuilder(),
        private readonly StaticMapRenderer $mapRenderer = new StaticMapRenderer(),
    ) {
    }

    public function getUrl(int $idStore, int $idLang, ?string $slug = null, array $params = []): ?string
    {
        $slug ??= $this->repository->findSlugs($idStore)[$idLang] ?? null;
        if ($slug === null || $slug === '') {
            return null;
        }

        return $this->getLink()->getModuleLink(self::MODULE, 'store', ['rewrite' => $slug] + $params, true, $idLang);
    }

    /**
     * URL della pagina in ogni lingua del negozio online.
     *
     * @return array<int, string> URL per id_lang
     */
    public function getUrls(int $idStore): array
    {
        $urls = [];
        foreach ($this->repository->findSlugs($idStore) as $idLang => $slug) {
            if (Language::getLanguage($idLang)['active'] ?? false) {
                $urls[$idLang] = (string) $this->getUrl($idStore, $idLang, $slug);
            }
        }

        return $urls;
    }

    /**
     * Tutto quello che serve al template della pagina di un negozio.
     *
     * @return array<string, mixed>|null null se il negozio non esiste o non ha una pagina
     */
    public function present(int $idStore, Language $language): ?array
    {
        $page = $this->repository->find($idStore);
        $store = new Store($idStore, (int) $language->id);
        if ($page === null || !Validate::isLoadedObject($store)) {
            return null;
        }

        $idLang = (int) $language->id;
        $texts = $page['lang'][$idLang] ?? [];
        $name = (string) $store->name;
        $url = (string) $this->getUrl($idStore, $idLang);

        $presentedStore = (new StorePresenter($this->getLink(), $this->context->getTranslator()))
            ->present($this->getStoreRow($store), $language);

        $photos = $this->presentPhotos($idStore, $idLang, $name);
        $brands = $this->presentBrands($page['manufacturers'], $idLang);
        $hours = $this->hoursParser->decode((string) $store->hours);
        $mapQuery = $this->getMapQuery($store);
        $directionsUrl = 'https://www.google.com/maps/dir/?' . http_build_query(['api' => 1, 'destination' => $mapQuery]);

        $images = array_column($photos, 'large');
        if (!$images && isset($presentedStore['image']['bySize']['default_xl']['url']) && $this->hasOwnImage($idStore)) {
            $images[] = (string) $presentedStore['image']['bySize']['default_xl']['url'];
        }

        $metaDescription = trim((string) ($texts['meta_description'] ?? ''));
        $schema = $this->schemaBuilder->build([
            'name' => $name,
            'url' => $url,
            'description' => $metaDescription,
            'address1' => (string) $store->address1,
            'address2' => (string) $store->address2,
            'postcode' => (string) $store->postcode,
            'city' => (string) $store->city,
            'region' => $store->id_state ? (string) (new State((int) $store->id_state))->iso_code : '',
            'country_iso' => (string) Country::getIsoById((int) $store->id_country),
            'latitude' => $this->coordinate($store->latitude),
            'longitude' => $this->coordinate($store->longitude),
            'phone' => trim((string) $store->phone),
            'email' => trim((string) $store->email),
            'hours' => $hours,
            'images' => $images,
            'map_url' => $directionsUrl,
            'same_as' => $page['google_business_url'] !== '' ? [$page['google_business_url']] : [],
            'brands' => array_column($brands, 'name'),
            'organization_name' => (string) Configuration::get('PS_SHOP_NAME'),
            'organization_url' => $this->getLink()->getPageLink('index', true, $idLang),
            'organization_logo' => $this->getLogoUrl(),
        ]);

        return [
            'id_store' => $idStore,
            'active' => $page['active'] && $store->active,
            'name' => $name,
            'title' => trim((string) ($texts['title'] ?? '')) ?: $name,
            'meta_title' => trim((string) ($texts['meta_title'] ?? '')),
            'meta_description' => $metaDescription,
            'content' => (string) ($texts['content'] ?? ''),
            'url' => $url,
            'store' => $presentedStore,
            'phone_href' => $this->phoneHref((string) $store->phone, (int) $store->id_country),
            'hours' => $this->presentHours($presentedStore),
            'photos' => $photos,
            'brands' => $brands,
            'google_business_url' => $page['google_business_url'],
            'directions_url' => $directionsUrl,
            'map' => $this->presentMap($idStore, $store),
            'other_stores' => array_values(array_filter(
                $this->presentCards($idLang),
                static fn (array $card): bool => $card['id_store'] !== $idStore
            )),
            'schema' => $this->schemaBuilder->toJson($schema),
            'date_upd' => $page['date_upd'],
        ];
    }

    /**
     * Schede sintetiche dei negozi con pagina attiva (blocco home, "altri negozi").
     *
     * @return list<array{id_store: int, name: string, city: string, url: string, photo: array<string, mixed>|null}>
     */
    public function presentCards(int $idLang): array
    {
        $cards = [];
        foreach ($this->repository->findActiveStoreIds((int) $this->context->shop->id) as $idStore) {
            $url = $this->getUrl($idStore, $idLang);
            $store = new Store($idStore, $idLang);
            if ($url === null || !Validate::isLoadedObject($store)) {
                continue;
            }
            $photos = $this->presentPhotos($idStore, $idLang, (string) $store->name, 1);
            $cards[] = [
                'id_store' => $idStore,
                'name' => (string) $store->name,
                'city' => (string) $store->city,
                'address' => trim((string) $store->address1),
                'url' => $url,
                'photo' => $photos[0] ?? null,
            ];
        }

        return $cards;
    }

    /**
     * @return list<array{id_photo: int, large: string, small: string, large_webp: string|null, small_webp: string|null, width: int, height: int, small_width: int, small_height: int, legend: string}>
     */
    public function presentPhotos(int $idStore, int $idLang, string $fallbackLegend, ?int $limit = null): array
    {
        $photos = [];
        foreach ($this->repository->findPhotos($idStore) as $photo) {
            $name = $photo['filename'];
            if (!$this->photos->exists($name)) {
                continue;
            }
            $large = $this->photos->getSize($name, StorePhotoStorage::WIDTH_LARGE) ?? [0, 0];
            $small = $this->photos->getSize($name, StorePhotoStorage::WIDTH_SMALL) ?? [0, 0];
            $webp = $this->photos->hasWebp($name);
            $photos[] = [
                'id_photo' => $photo['id_photo'],
                'large' => $this->media($name, StorePhotoStorage::WIDTH_LARGE, 'jpg'),
                'small' => $this->media($name, StorePhotoStorage::WIDTH_SMALL, 'jpg'),
                'large_webp' => $webp ? $this->media($name, StorePhotoStorage::WIDTH_LARGE, 'webp') : null,
                'small_webp' => $webp ? $this->media($name, StorePhotoStorage::WIDTH_SMALL, 'webp') : null,
                'width' => $large[0],
                'height' => $large[1],
                'small_width' => $small[0],
                'small_height' => $small[1],
                'legend' => trim($photo['legend'][$idLang] ?? '') ?: $fallbackLegend,
            ];
            if ($limit !== null && count($photos) >= $limit) {
                break;
            }
        }

        return $photos;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<array{id: int, name: string, url: string}>
     */
    private function presentBrands(array $ids, int $idLang): array
    {
        $brands = [];
        foreach ($ids as $id) {
            $manufacturer = new Manufacturer($id, $idLang);
            if (!Validate::isLoadedObject($manufacturer) || !$manufacturer->active) {
                continue;
            }
            $brands[] = [
                'id' => $id,
                'name' => (string) $manufacturer->name,
                'url' => $this->getLink()->getManufacturerLink($manufacturer, null, $idLang),
            ];
        }
        usort($brands, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $brands;
    }

    /**
     * Orari per giorno con il giorno della settimana di oggi evidenziabile.
     *
     * @return list<array{day: string, hours: list<string>, closed: bool, today: bool}>
     */
    private function presentHours(mixed $presentedStore): array
    {
        $today = (int) date('N') - 1;
        $translator = $this->context->getTranslator();
        $hours = [];
        foreach ($presentedStore['business_hours'] as $index => $day) {
            // Nomi dei giorni dal dominio del modulo: le traduzioni del core
            // (Shop.Theme.Global) non sempre sono installate.
            $day['day'] = $translator->trans(self::DAY_NAMES[$index] ?? (string) $day['day'], [], 'Modules.Jpzstores.Shop');
            $values = array_values(array_filter(
                array_map('trim', array_map('strval', (array) ($day['hours'] ?? []))),
                static fn (string $value): bool => $value !== ''
            ));
            $hours[] = [
                'day' => (string) $day['day'],
                'hours' => $values,
                'closed' => $values === [] || $this->looksClosed($values),
                'today' => $index === $today,
            ];
        }

        return $hours;
    }

    /**
     * @param list<string> $values
     */
    private function looksClosed(array $values): bool
    {
        return (bool) preg_match('/^(chiuso|closed|geschlossen|-)$/iu', implode(' ', $values));
    }

    /**
     * Riga del negozio nel formato di Store::getStores(), che il presenter si aspetta.
     *
     * @return array<string, mixed>
     */
    private function getStoreRow(Store $store): array
    {
        $row = $store->getFields() + ['id_store' => $store->id, 'id' => $store->id];
        foreach (['name', 'address1', 'address2', 'hours', 'note'] as $field) {
            $row[$field] = $store->{$field};
        }

        return $row;
    }

    /**
     * Mappa statica (creata alla prima richiesta, poi letta da disco).
     *
     * @return array{png: string, webp: string|null, width: int, height: int}|null
     */
    public function presentMap(int $idStore, Store $store): ?array
    {
        $latitude = $this->coordinate($store->latitude);
        $longitude = $this->coordinate($store->longitude);
        if ($latitude === null || $longitude === null) {
            return null;
        }

        $name = $this->mapRenderer->ensure($idStore, (float) $latitude, (float) $longitude);
        if ($name === null) {
            return null;
        }

        $webp = is_file($this->photos->getDirectory() . $name . '.webp');

        return [
            'png' => $this->absolute($this->getLink()->getMediaLink(_PS_IMG_ . 'jpz_stores/' . $name . '.png')),
            'webp' => $webp ? $this->absolute($this->getLink()->getMediaLink(_PS_IMG_ . 'jpz_stores/' . $name . '.webp')) : null,
            'width' => StaticMapRenderer::WIDTH,
            'height' => StaticMapRenderer::HEIGHT,
        ];
    }

    /**
     * Coordinata come testo con al massimo 6 decimali (circa 10 cm): con
     * serialize_precision alta json_encode stamperebbe 46.063699999999997.
     */
    private function coordinate(mixed $value): ?string
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        return rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');
    }

    private function getMapQuery(Store $store): string
    {
        return implode(', ', array_filter([
            (string) $store->name,
            trim((string) $store->address1 . ' ' . (string) $store->address2),
            trim((string) $store->postcode . ' ' . (string) $store->city),
        ]));
    }

    /**
     * Link tel: con il prefisso internazionale del paese del negozio, così il
     * numero funziona anche da un telefono estero.
     */
    private function phoneHref(string $phone, int $idCountry): string
    {
        $digits = preg_replace('/[^\d+]/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }
        $prefix = (string) (new Country($idCountry))->call_prefix;
        if ($prefix !== '' && !str_starts_with($digits, '+') && !str_starts_with($digits, '00')) {
            $digits = '+' . $prefix . $digits;
        }

        return 'tel:' . $digits;
    }

    private function hasOwnImage(int $idStore): bool
    {
        return is_file(_PS_STORE_IMG_DIR_ . $idStore . '.jpg');
    }

    private function getLogoUrl(): string
    {
        $logo = (string) Configuration::get('PS_LOGO');

        return $logo !== '' ? $this->absolute($this->getLink()->getMediaLink(_PS_IMG_ . $logo)) : '';
    }

    private function media(string $name, int $width, string $format): string
    {
        return $this->absolute($this->getLink()->getMediaLink($this->photos->getRelativePath($name, $width, $format)));
    }

    /**
     * Link::getMediaLink() senza contesto HTTP (cron, CLI) omette il protocollo:
     * sitemap e dati strutturati vogliono URL assoluti.
     */
    private function absolute(string $url): string
    {
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        return Tools::getShopProtocol() . ltrim($url, '/');
    }

    private function getLink(): Link
    {
        return $this->context->link;
    }
}
