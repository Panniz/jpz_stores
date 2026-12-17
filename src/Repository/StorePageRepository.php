<?php

declare(strict_types=1);

namespace Jpz\Stores\Repository;

use Db;
use DbQuery;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Lettura e scrittura delle pagine negozio e delle loro foto.
 *
 * Una pagina per ogni negozio del back office (tabella `store`): indirizzo,
 * orari, telefono e coordinate restano lì, qui ci sono solo i dati in più
 * (URL, testi SEO, scheda Google, brand, foto).
 */
final class StorePageRepository
{
    public const TABLE = 'jpz_store_page';
    public const TABLE_LANG = 'jpz_store_page_lang';
    public const TABLE_PHOTO = 'jpz_store_page_photo';
    public const TABLE_PHOTO_LANG = 'jpz_store_page_photo_lang';

    /** Campi testuali per lingua. */
    public const LANG_FIELDS = ['slug', 'title', 'meta_title', 'meta_description', 'content'];

    private readonly Db $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?? Db::getInstance();
    }

    /**
     * Tutti i negozi del back office, con lo stato della loro pagina.
     *
     * @return list<array{id_store: int, name: string, city: string, store_active: bool, page_active: bool, has_page: bool}>
     */
    public function listStores(int $idLang, int $idShop): array
    {
        $query = (new DbQuery())
            ->select('s.id_store, sl.name, s.city, s.active AS store_active, p.active AS page_active, p.id_store AS has_page')
            ->from('store', 's')
            ->innerJoin('store_shop', 'ss', 'ss.id_store = s.id_store AND ss.id_shop = ' . $idShop)
            ->leftJoin('store_lang', 'sl', 'sl.id_store = s.id_store AND sl.id_lang = ' . $idLang)
            ->leftJoin(self::TABLE, 'p', 'p.id_store = s.id_store')
            ->orderBy('s.id_store ASC');

        return array_map(static fn (array $row): array => [
            'id_store' => (int) $row['id_store'],
            'name' => (string) $row['name'],
            'city' => (string) $row['city'],
            'store_active' => (bool) $row['store_active'],
            'page_active' => (bool) $row['page_active'],
            'has_page' => $row['has_page'] !== null,
        ], $this->db->executeS($query) ?: []);
    }

    /**
     * Dati della pagina di un negozio, null se non è mai stata salvata.
     *
     * @return array{id_store: int, active: bool, google_business_url: string, manufacturers: list<int>, date_upd: string, lang: array<int, array<string, string>>}|null
     */
    public function find(int $idStore): ?array
    {
        $row = $this->db->getRow(
            (new DbQuery())->select('*')->from(self::TABLE)->where('id_store = ' . $idStore)
        );
        if (!$row) {
            return null;
        }

        $lang = [];
        foreach ($this->db->executeS((new DbQuery())->select('*')->from(self::TABLE_LANG)->where('id_store = ' . $idStore)) ?: [] as $langRow) {
            $lang[(int) $langRow['id_lang']] = array_intersect_key($langRow, array_flip(self::LANG_FIELDS));
        }

        return [
            'id_store' => (int) $row['id_store'],
            'active' => (bool) $row['active'],
            'google_business_url' => (string) $row['google_business_url'],
            'manufacturers' => self::parseIds((string) $row['manufacturers']),
            'date_upd' => (string) $row['date_upd'],
            'lang' => $lang,
        ];
    }

    /**
     * Negozio a cui appartiene un indirizzo, per lingua. Solo pagine attive di
     * negozi attivi del negozio online indicato, a meno di $includeInactive.
     */
    public function findStoreIdBySlug(string $slug, int $idLang, int $idShop, bool $includeInactive = false): ?int
    {
        $query = (new DbQuery())
            ->select('pl.id_store')
            ->from(self::TABLE_LANG, 'pl')
            ->innerJoin(self::TABLE, 'p', 'p.id_store = pl.id_store')
            ->innerJoin('store', 's', 's.id_store = pl.id_store')
            ->innerJoin('store_shop', 'ss', 'ss.id_store = pl.id_store AND ss.id_shop = ' . $idShop)
            ->where('pl.id_lang = ' . $idLang)
            ->where('pl.slug = \'' . pSQL($slug) . '\'');
        if (!$includeInactive) {
            $query->where('p.active = 1 AND s.active = 1');
        }

        $idStore = (int) $this->db->getValue($query);

        return $idStore > 0 ? $idStore : null;
    }

    /**
     * Come findStoreIdBySlug(), ma in qualunque lingua: serve a riportare
     * all'indirizzo giusto chi arriva con lo slug di un'altra lingua.
     */
    public function findStoreIdBySlugInAnyLanguage(string $slug, int $idShop): ?int
    {
        $idStore = (int) $this->db->getValue(
            (new DbQuery())
                ->select('pl.id_store')
                ->from(self::TABLE_LANG, 'pl')
                ->innerJoin(self::TABLE, 'p', 'p.id_store = pl.id_store AND p.active = 1')
                ->innerJoin('store', 's', 's.id_store = pl.id_store AND s.active = 1')
                ->innerJoin('store_shop', 'ss', 'ss.id_store = pl.id_store AND ss.id_shop = ' . $idShop)
                ->where('pl.slug = \'' . pSQL($slug) . '\'')
        );

        return $idStore > 0 ? $idStore : null;
    }

    /**
     * Negozi con pagina attiva, nell'ordine del back office.
     *
     * @return list<int>
     */
    public function findActiveStoreIds(int $idShop): array
    {
        $rows = $this->db->executeS(
            (new DbQuery())
                ->select('p.id_store')
                ->from(self::TABLE, 'p')
                ->innerJoin('store', 's', 's.id_store = p.id_store AND s.active = 1')
                ->innerJoin('store_shop', 'ss', 'ss.id_store = p.id_store AND ss.id_shop = ' . $idShop)
                ->where('p.active = 1')
                ->orderBy('p.id_store ASC')
        ) ?: [];

        return array_map(static fn (array $row): int => (int) $row['id_store'], $rows);
    }

    /**
     * Slug per lingua di un negozio.
     *
     * @return array<int, string>
     */
    public function findSlugs(int $idStore): array
    {
        $slugs = [];
        foreach ($this->db->executeS(
            (new DbQuery())->select('id_lang, slug')->from(self::TABLE_LANG)->where('id_store = ' . $idStore)
        ) ?: [] as $row) {
            if ($row['slug'] !== '') {
                $slugs[(int) $row['id_lang']] = (string) $row['slug'];
            }
        }

        return $slugs;
    }

    public function isSlugTaken(string $slug, int $idLang, int $exceptStoreId): bool
    {
        return (bool) $this->db->getValue(
            (new DbQuery())
                ->select('1')
                ->from(self::TABLE_LANG)
                ->where('id_lang = ' . $idLang)
                ->where('slug = \'' . pSQL($slug) . '\'')
                ->where('id_store != ' . $exceptStoreId)
        );
    }

    /**
     * Salva (inserisce o aggiorna) la pagina di un negozio.
     *
     * @param array{active: bool, google_business_url: string, manufacturers: list<int>} $page
     * @param array<int, array<string, string>> $lang campi per id_lang
     */
    public function save(int $idStore, array $page, array $lang): bool
    {
        $ok = $this->db->insert(self::TABLE, [
            'id_store' => $idStore,
            'active' => (int) $page['active'],
            'google_business_url' => pSQL($page['google_business_url']),
            'manufacturers' => pSQL(implode(',', array_map('intval', $page['manufacturers']))),
            'date_upd' => date('Y-m-d H:i:s'),
        ], false, true, Db::ON_DUPLICATE_KEY);

        foreach ($lang as $idLang => $fields) {
            $row = ['id_store' => $idStore, 'id_lang' => (int) $idLang];
            foreach (self::LANG_FIELDS as $field) {
                // Il contenuto è HTML dall'editor del back office: pSQL senza strip.
                $row[$field] = pSQL((string) ($fields[$field] ?? ''), $field === 'content');
            }
            $ok = $ok && $this->db->insert(self::TABLE_LANG, $row, false, true, Db::ON_DUPLICATE_KEY);
        }

        return $ok;
    }

    public function delete(int $idStore): bool
    {
        return $this->db->delete(self::TABLE, 'id_store = ' . $idStore)
            && $this->db->delete(self::TABLE_LANG, 'id_store = ' . $idStore);
    }

    /**
     * Foto del negozio in ordine di posizione, con didascalia per lingua.
     *
     * @return list<array{id_photo: int, filename: string, position: int, legend: array<int, string>}>
     */
    public function findPhotos(int $idStore): array
    {
        $photos = [];
        foreach ($this->db->executeS(
            (new DbQuery())->select('*')->from(self::TABLE_PHOTO)->where('id_store = ' . $idStore)->orderBy('position ASC, id_photo ASC')
        ) ?: [] as $row) {
            $photos[(int) $row['id_photo']] = [
                'id_photo' => (int) $row['id_photo'],
                'filename' => (string) $row['filename'],
                'position' => (int) $row['position'],
                'legend' => [],
            ];
        }

        if ($photos) {
            foreach ($this->db->executeS(
                (new DbQuery())->select('*')->from(self::TABLE_PHOTO_LANG)->where('id_photo IN (' . implode(',', array_keys($photos)) . ')')
            ) ?: [] as $row) {
                $photos[(int) $row['id_photo']]['legend'][(int) $row['id_lang']] = (string) $row['legend'];
            }
        }

        return array_values($photos);
    }

    /**
     * @param array<int, string> $legend
     */
    public function addPhoto(int $idStore, string $filename, int $position, array $legend = []): int
    {
        $this->db->insert(self::TABLE_PHOTO, [
            'id_store' => $idStore,
            'filename' => pSQL($filename),
            'position' => $position,
        ]);
        $idPhoto = (int) $this->db->Insert_ID();
        $this->updatePhoto($idPhoto, $position, $legend);

        return $idPhoto;
    }

    /**
     * @param array<int, string> $legend
     */
    public function updatePhoto(int $idPhoto, int $position, array $legend): void
    {
        $this->db->update(self::TABLE_PHOTO, ['position' => $position], 'id_photo = ' . $idPhoto);
        foreach ($legend as $idLang => $text) {
            $this->db->insert(self::TABLE_PHOTO_LANG, [
                'id_photo' => $idPhoto,
                'id_lang' => (int) $idLang,
                'legend' => pSQL($text),
            ], false, true, Db::ON_DUPLICATE_KEY);
        }
    }

    public function deletePhoto(int $idPhoto): void
    {
        $this->db->delete(self::TABLE_PHOTO, 'id_photo = ' . $idPhoto);
        $this->db->delete(self::TABLE_PHOTO_LANG, 'id_photo = ' . $idPhoto);
    }

    /**
     * @return list<int>
     */
    private static function parseIds(string $csv): array
    {
        return array_values(array_filter(array_map('intval', explode(',', $csv)), static fn (int $id): bool => $id > 0));
    }
}
