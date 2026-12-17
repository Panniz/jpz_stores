<?php

declare(strict_types=1);

namespace Jpz\Stores\Image;

use Symfony\Component\HttpFoundation\File\UploadedFile;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Foto dei negozi in img/jpz_stores/ (fuori dalla cartella del modulo, così un
 * aggiornamento del modulo non le cancella).
 *
 * Ogni foto caricata viene ridisegnata da zero con GD in due larghezze, in JPEG
 * e WebP: l'originale non viene mai salvato. Così spariscono i dati EXIF (anche
 * la posizione GPS dei telefoni) e qualunque contenuto non immagine nel file.
 */
final class StorePhotoStorage
{
    public const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const MAX_SIZE = '15M';

    /** Lato corto minimo accettato, in pixel. */
    public const MIN_SIDE = 600;

    /** Larghezze generate: grande per la pagina e i dati strutturati, piccola per le anteprime. */
    public const WIDTH_LARGE = 1600;
    public const WIDTH_SMALL = 800;

    private const JPEG_QUALITY = 82;
    private const WEBP_QUALITY = 80;

    /** Nome base generato da store(): 16 caratteri esadecimali. */
    private const NAME_PATTERN = '/^[a-f0-9]{16}$/';

    public function getDirectory(): string
    {
        return _PS_IMG_DIR_ . 'jpz_stores/';
    }

    /**
     * Percorso relativo alla radice del sito, da passare a Link::getMediaLink().
     */
    public function getRelativePath(string $name, int $width, string $format): string
    {
        return _PS_IMG_ . 'jpz_stores/' . $this->fileName($name, $width, $format);
    }

    public function exists(string $name): bool
    {
        return $this->isValidName($name) && is_file($this->getDirectory() . $this->fileName($name, self::WIDTH_LARGE, 'jpg'));
    }

    public function hasWebp(string $name): bool
    {
        return $this->isValidName($name) && is_file($this->getDirectory() . $this->fileName($name, self::WIDTH_LARGE, 'webp'));
    }

    /**
     * Larghezza e altezza della versione indicata.
     *
     * @return array{0: int, 1: int}|null
     */
    public function getSize(string $name, int $width): ?array
    {
        if (!$this->isValidName($name)) {
            return null;
        }
        $size = @getimagesize($this->getDirectory() . $this->fileName($name, $width, 'jpg'));

        return $size ? [(int) $size[0], (int) $size[1]] : null;
    }

    /**
     * Elabora la foto caricata e restituisce il nome base dei file creati.
     *
     * @throws \RuntimeException se il file non è un'immagine valida
     */
    public function store(UploadedFile $file): string
    {
        if (!$file->isValid()) {
            throw new \RuntimeException($file->getErrorMessage());
        }
        if (!extension_loaded('gd')) {
            throw new \RuntimeException('L\'estensione PHP GD non è disponibile.');
        }

        $path = $file->getPathname();
        $info = @getimagesize($path);
        if ($info === false || !in_array($info['mime'], self::MIME_TYPES, true)) {
            throw new \RuntimeException('Il file non è un\'immagine JPG, PNG o WebP.');
        }
        if (min($info[0], $info[1]) < self::MIN_SIDE) {
            throw new \RuntimeException(sprintf('La foto è troppo piccola: il lato corto deve essere almeno %d pixel.', self::MIN_SIDE));
        }

        $source = match ($info['mime']) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
        };
        if (!$source instanceof \GdImage) {
            throw new \RuntimeException('Impossibile leggere l\'immagine.');
        }

        if ($info['mime'] === 'image/jpeg') {
            $source = $this->applyExifOrientation($source, $path);
        }

        $directory = $this->getDirectory();
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('Impossibile creare la cartella delle foto.');
        }

        $name = bin2hex(random_bytes(8));
        try {
            foreach ([self::WIDTH_LARGE, self::WIDTH_SMALL] as $width) {
                $resized = $this->resize($source, $width);
                $this->write($resized, $name, $width);
                if ($resized !== $source) {
                    imagedestroy($resized);
                }
            }
        } catch (\RuntimeException $exception) {
            $this->delete($name);

            throw $exception;
        } finally {
            imagedestroy($source);
        }

        return $name;
    }

    public function delete(string $name): void
    {
        if (!$this->isValidName($name)) {
            return;
        }
        foreach ([self::WIDTH_LARGE, self::WIDTH_SMALL] as $width) {
            foreach (['jpg', 'webp'] as $format) {
                $file = $this->getDirectory() . $this->fileName($name, $width, $format);
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * Cancella tutta la cartella delle foto (disinstallazione).
     */
    public function deleteAll(): void
    {
        $directory = $this->getDirectory();
        if (!is_dir($directory)) {
            return;
        }
        foreach (glob($directory . '*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        @rmdir($directory);
    }

    private function fileName(string $name, int $width, string $format): string
    {
        return sprintf('%s-%d.%s', $name, $width, $format);
    }

    private function isValidName(string $name): bool
    {
        return (bool) preg_match(self::NAME_PATTERN, $name);
    }

    private function resize(\GdImage $source, int $width): \GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        if ($sourceWidth <= $width) {
            return $source;
        }

        $height = (int) round($sourceHeight * $width / $sourceWidth);
        $target = imagecreatetruecolor($width, $height);
        // Le foto PNG trasparenti finiscono su fondo bianco, come in JPEG.
        imagefill($target, 0, 0, (int) imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

        return $target;
    }

    private function write(\GdImage $image, string $name, int $width): void
    {
        $directory = $this->getDirectory();
        if (!imagejpeg($image, $directory . $this->fileName($name, $width, 'jpg'), self::JPEG_QUALITY)) {
            throw new \RuntimeException('Impossibile salvare la foto.');
        }
        if (function_exists('imagewebp')) {
            imagewebp($image, $directory . $this->fileName($name, $width, 'webp'), self::WEBP_QUALITY);
        }
    }

    /**
     * Le foto del telefono sono spesso salvate ruotate, con l'orientamento solo
     * nei dati EXIF che stiamo per eliminare: la rotazione va applicata ora.
     */
    private function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        $angle = match ($this->readExifOrientation($path)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof \GdImage ? $rotated : $image;
    }

    /**
     * Orientamento EXIF (tag 0x0112) di un JPEG. Usa l'estensione exif se c'è,
     * altrimenti legge l'intestazione TIFF a mano: non tutti gli hosting
     * hanno exif attiva.
     */
    private function readExifOrientation(string $path): int
    {
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);

            return (int) ($exif['Orientation'] ?? 1);
        }

        $data = (string) @file_get_contents($path, false, null, 0, 131072);
        $offset = 2;
        $length = strlen($data);
        while ($offset + 4 <= $length && $data[$offset] === "\xFF") {
            $marker = ord($data[$offset + 1]);
            $size = unpack('n', substr($data, $offset + 2, 2))[1];
            if ($marker === 0xE1 && substr($data, $offset + 4, 6) === "Exif\0\0") {
                return $this->readTiffOrientation(substr($data, $offset + 10, $size - 8));
            }
            if ($marker === 0xDA) {
                break;
            }
            $offset += 2 + $size;
        }

        return 1;
    }

    private function readTiffOrientation(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }
        $little = substr($tiff, 0, 2) === 'II';
        $short = static fn (int $at): int => unpack($little ? 'v' : 'n', substr($tiff, $at, 2))[1];
        $long = static fn (int $at): int => unpack($little ? 'V' : 'N', substr($tiff, $at, 4))[1];

        $ifd = $long(4);
        if ($ifd + 2 > strlen($tiff)) {
            return 1;
        }
        $entries = $short($ifd);
        for ($i = 0; $i < $entries; ++$i) {
            $entry = $ifd + 2 + $i * 12;
            if ($entry + 12 > strlen($tiff)) {
                break;
            }
            if ($short($entry) === 0x0112) {
                return $short($entry + 8);
            }
        }

        return 1;
    }
}
