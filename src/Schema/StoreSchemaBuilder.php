<?php

declare(strict_types=1);

namespace Jpz\Stores\Schema;

use Jpz\Stores\Hours\OpeningHoursParser;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Dati strutturati schema.org (JSON-LD) di un negozio fisico, tipo ShoeStore.
 *
 * Tutto viene dai dati del negozio in back office e della sua pagina, così
 * resta allineato a quello che si vede: niente campi scritti a mano.
 */
final class StoreSchemaBuilder
{
    public function __construct(private readonly OpeningHoursParser $hoursParser = new OpeningHoursParser())
    {
    }

    /**
     * @param array{
     *     name: string,
     *     url: string,
     *     description: string,
     *     address1: string,
     *     address2: string,
     *     postcode: string,
     *     city: string,
     *     region: string,
     *     country_iso: string,
     *     latitude: string|null,
     *     longitude: string|null,
     *     phone: string,
     *     email: string,
     *     hours: list<string>,
     *     images: list<string>,
     *     map_url: string,
     *     same_as: list<string>,
     *     brands: list<string>,
     *     organization_name: string,
     *     organization_url: string,
     *     organization_logo: string,
     * } $data
     *
     * @return array<string, mixed>
     */
    public function build(array $data): array
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'ShoeStore',
            '@id' => $data['url'] . '#store',
            'name' => $data['name'],
            'url' => $data['url'],
        ];

        if ($data['description'] !== '') {
            $schema['description'] = $data['description'];
        }
        if ($data['images']) {
            $schema['image'] = $data['images'];
        }
        if ($data['phone'] !== '') {
            $schema['telephone'] = $data['phone'];
        }
        if ($data['email'] !== '') {
            $schema['email'] = $data['email'];
        }

        $schema['address'] = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => trim($data['address1'] . ' ' . $data['address2']),
            'postalCode' => $data['postcode'],
            'addressLocality' => $data['city'],
            'addressRegion' => $data['region'],
            'addressCountry' => $data['country_iso'],
        ], static fn (string $value): bool => $value !== '');

        if ($data['latitude'] !== null && $data['longitude'] !== null) {
            $schema['geo'] = [
                '@type' => 'GeoCoordinates',
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
            ];
        }

        $specifications = $this->hoursParser->toSpecifications($data['hours']);
        if ($specifications) {
            $schema['openingHoursSpecification'] = array_map(
                static fn (array $spec): array => ['@type' => 'OpeningHoursSpecification'] + $spec,
                $specifications
            );
        }

        if ($data['map_url'] !== '') {
            $schema['hasMap'] = $data['map_url'];
        }
        if ($data['same_as']) {
            $schema['sameAs'] = $data['same_as'];
        }
        if ($data['brands']) {
            $schema['brand'] = array_map(
                static fn (string $brand): array => ['@type' => 'Brand', 'name' => $brand],
                $data['brands']
            );
        }

        $organization = array_filter([
            '@type' => 'Organization',
            'name' => $data['organization_name'],
            'url' => $data['organization_url'],
            'logo' => $data['organization_logo'],
        ], static fn (string $value): bool => $value !== '');
        if (isset($organization['name'])) {
            $schema['parentOrganization'] = $organization;
        }

        return $schema;
    }

    /**
     * JSON sicuro da stampare dentro <script type="application/ld+json">.
     *
     * @param array<string, mixed> $schema
     */
    public function toJson(array $schema): string
    {
        return (string) json_encode(
            $schema,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
        );
    }
}
