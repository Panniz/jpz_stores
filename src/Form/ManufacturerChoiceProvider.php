<?php

declare(strict_types=1);

namespace Jpz\Stores\Form;

use Manufacturer;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Brand attivi del catalogo, per la scelta dei brand trattati da un negozio.
 */
final class ManufacturerChoiceProvider
{
    /**
     * @return array<string, int> nome => id
     */
    public function getChoices(): array
    {
        $choices = [];
        foreach (Manufacturer::getManufacturers(false, 0, true, false, false, false, true) as $manufacturer) {
            $choices[(string) $manufacturer['name']] = (int) $manufacturer['id_manufacturer'];
        }
        uksort($choices, 'strcasecmp');

        return $choices;
    }
}
