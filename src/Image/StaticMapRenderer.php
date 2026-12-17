<?php

declare(strict_types=1);

namespace Jpz\Stores\Image;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Mappa statica di un negozio: un'immagine composta sul server con le tessere
 * di OpenStreetMap e un segnaposto sulle coordinate del negozio.
 *
 * Il visitatore riceve solo un'immagine del nostro dominio: nessuna richiesta
 * a terzi, nessun cookie, niente consenso da chiedere. Le tessere si scaricano
 * una volta sola (il file ha nel nome l'hash di coordinate e zoom, quindi si
 * rigenera solo se cambiano), nel rispetto della policy di tile.openstreetmap.org.
 */
final class StaticMapRenderer
{
    public const WIDTH = 800;
    public const HEIGHT = 500;
    public const ZOOM = 16;

    private const TILE_SIZE = 256;
    private const TILE_URL = 'https://tile.openstreetmap.org/%d/%d/%d.png';
    private const TIMEOUT = 5;

    /** Dopo un download fallito non si riprova per un'ora: la pagina non deve aspettare a ogni visita. */
    private const RETRY_AFTER = 3600;

    /** @var callable(string): ?string scarica un URL e ne restituisce il contenuto */
    private $fetcher;

    public function __construct(
        private readonly StorePhotoStorage $storage = new StorePhotoStorage(),
        ?callable $fetcher = null,
    ) {
        $this->fetcher = $fetcher ?? $this->httpFetch(...);
    }

    /**
     * Nome base dei file della mappa (senza estensione), relativo a img/jpz_stores/.
     */
    public function getName(int $idStore, float $latitude, float $longitude): string
    {
        return sprintf('map-%d-%s', $idStore, substr(sha1(sprintf('%.6f,%.6f,%d,%dx%d', $latitude, $longitude, self::ZOOM, self::WIDTH, self::HEIGHT)), 0, 12));
    }

    public function exists(string $name): bool
    {
        return is_file($this->storage->getDirectory() . $name . '.png');
    }

    /**
     * Crea la mappa se non c'è già. Restituisce il nome base, o null se le
     * tessere non si sono potute scaricare (la pagina mostra allora solo il link).
     */
    public function ensure(int $idStore, float $latitude, float $longitude): ?string
    {
        $name = $this->getName($idStore, $latitude, $longitude);
        if ($this->exists($name)) {
            return $name;
        }
        if (!extension_loaded('gd')) {
            return null;
        }

        $directory = $this->storage->getDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            return null;
        }

        $failure = $directory . $name . '.failed';
        if (is_file($failure) && time() - (int) filemtime($failure) < self::RETRY_AFTER) {
            return null;
        }

        $image = $this->render($latitude, $longitude);
        if ($image === null) {
            @touch($failure);

            return null;
        }

        // Le mappe vecchie dello stesso negozio (coordinate cambiate) si cancellano.
        $this->deleteForStore($idStore);

        $ok = imagepng($image, $directory . $name . '.png', 9);
        if ($ok && function_exists('imagewebp')) {
            imagewebp($image, $directory . $name . '.webp', 85);
        }

        return $ok ? $name : null;
    }

    public function deleteForStore(int $idStore): void
    {
        foreach (glob($this->storage->getDirectory() . 'map-' . $idStore . '-*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function render(float $latitude, float $longitude): ?\GdImage
    {
        if ($latitude < -85 || $latitude > 85 || $longitude < -180 || $longitude > 180) {
            return null;
        }

        $scale = 2 ** self::ZOOM;
        $centerX = ($longitude + 180) / 360 * $scale * self::TILE_SIZE;
        $latRad = deg2rad($latitude);
        $centerY = (1 - log(tan($latRad) + 1 / cos($latRad)) / M_PI) / 2 * $scale * self::TILE_SIZE;

        $left = (int) floor($centerX - self::WIDTH / 2);
        $top = (int) floor($centerY - self::HEIGHT / 2);
        $firstTileX = intdiv($left, self::TILE_SIZE);
        $firstTileY = intdiv($top, self::TILE_SIZE);
        $lastTileX = intdiv($left + self::WIDTH - 1, self::TILE_SIZE);
        $lastTileY = intdiv($top + self::HEIGHT - 1, self::TILE_SIZE);

        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 242, 239, 233));

        for ($tileX = $firstTileX; $tileX <= $lastTileX; ++$tileX) {
            for ($tileY = $firstTileY; $tileY <= $lastTileY; ++$tileY) {
                $data = ($this->fetcher)(sprintf(self::TILE_URL, self::ZOOM, $tileX, $tileY));
                $tile = $data !== null ? @imagecreatefromstring($data) : false;
                if (!$tile instanceof \GdImage) {
                    return null;
                }
                imagecopy($image, $tile, $tileX * self::TILE_SIZE - $left, $tileY * self::TILE_SIZE - $top, 0, 0, self::TILE_SIZE, self::TILE_SIZE);
            }
        }

        $this->drawMarker($image, (int) round($centerX - $left), (int) round($centerY - $top));

        return $image;
    }

    /**
     * Segnaposto a goccia con la punta sulle coordinate.
     */
    private function drawMarker(\GdImage $image, int $x, int $y): void
    {
        imagealphablending($image, true);
        imageantialias($image, true);
        $shadow = (int) imagecolorallocatealpha($image, 0, 0, 0, 90);
        $fill = (int) imagecolorallocate($image, 33, 33, 33);
        $white = (int) imagecolorallocate($image, 255, 255, 255);

        imagefilledellipse($image, $x, $y, 18, 7, $shadow);
        imagefilledellipse($image, $x, $y - 34, 30, 30, $fill);
        imagefilledpolygon($image, [$x - 13, $y - 28, $x + 13, $y - 28, $x, $y], $fill);
        imagefilledellipse($image, $x, $y - 34, 11, 11, $white);
    }

    private function httpFetch(string $url): ?string
    {
        // La policy delle tessere OSM chiede un User-Agent che identifichi l'applicazione.
        $userAgent = 'jpz_stores/1.0 (PrestaShop module; static store map; +' . \Tools::getShopDomainSsl(true) . ')';

        if (function_exists('curl_init')) {
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
                CURLOPT_TIMEOUT => self::TIMEOUT,
                CURLOPT_USERAGENT => $userAgent,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            ]);
            $body = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            curl_close($curl);

            return is_string($body) && $status === 200 ? $body : null;
        }

        $body = @file_get_contents($url, false, stream_context_create([
            'http' => ['timeout' => self::TIMEOUT, 'user_agent' => $userAgent],
        ]));

        return is_string($body) && $body !== '' ? $body : null;
    }
}
