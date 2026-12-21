<?php

declare(strict_types=1);

namespace Jpz\Stores\Mcp;

use Context;
use Jpz\Stores\Editor\InvalidStorePageDataException;
use Jpz\Stores\Editor\StorePageEditor;
use Link;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpSchema;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpTool;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpToolAnnotations;
use PrestaShop\Module\PsMcpServer\Server\Exceptions\PsMcpToolCallException;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Strumenti MCP (modulo ps_mcp_server) per leggere e compilare le pagine
 * negozio senza passare dal back office. Le foto si caricano solo dal back
 * office; qui si cambiano didascalie e ordine.
 *
 * Il server MCP crea la classe da solo, quindi il costruttore non ha parametri.
 */
final class StorePageTools
{
    private const ERROR_INVALID = 1;
    private const ERROR_UNEXPECTED = 2;

    private const LOCALIZED_TEXT = [
        'type' => 'object',
        'additionalProperties' => ['type' => 'string'],
        'minProperties' => 1,
    ];

    private readonly StorePageEditor $editor;

    public function __construct()
    {
        $context = Context::getContext();
        if (!$context->link instanceof Link) {
            $context->link = new Link();
        }
        $this->editor = new StorePageEditor($context);
    }

    /**
     * @return array<string, mixed>
     */
    #[PsMcpTool(
        name: 'list_store_pages',
        title: 'List store pages',
        description: 'List the physical stores of the back office with the state of their page (active, slug, title, whether '
            . 'meta, text, Google Business link, brands and photos are filled in) and its public URL, in one language.',
        annotations: new PsMcpToolAnnotations(
            title: 'List store pages',
            readOnlyHint: true,
            destructiveHint: false,
            idempotentHint: true,
            openWorldHint: false,
        ),
        meta: ['category' => 'stores'],
    )]
    #[PsMcpSchema(
        properties: [
            'langId' => ['type' => ['integer', 'null'], 'description' => 'Language ID of the returned texts. Defaults to the shop default language', 'default' => null],
        ],
    )]
    public function listStorePages(?int $langId = null): array
    {
        return $this->run(fn (): array => ['stores' => $this->editor->listPages($langId)]);
    }

    /**
     * @return array<string, mixed>
     */
    #[PsMcpTool(
        name: 'get_store_page',
        title: 'Get store page',
        description: 'Get every field of one store page in every language: slug, H1 title, meta title, meta description, HTML text, '
            . 'public and preview URL (the preview works while the page is inactive), Google Business link, brands, photos with '
            . 'legends, plus the store address, phone and coordinates (read-only, edited in the back office Stores page).',
        annotations: new PsMcpToolAnnotations(
            title: 'Get store page',
            readOnlyHint: true,
            destructiveHint: false,
            idempotentHint: true,
            openWorldHint: false,
        ),
        meta: ['category' => 'stores'],
    )]
    #[PsMcpSchema(
        properties: [
            'storeId' => ['type' => 'integer', 'description' => 'Store ID, as listed by list_store_pages', 'minimum' => 1],
        ],
        required: ['storeId'],
    )]
    public function getStorePage(int $storeId): array
    {
        return $this->run(fn (): array => $this->editor->get($storeId));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    #[PsMcpTool(
        name: 'update_store_page',
        title: 'Update store page',
        description: 'Update a store page. Only the fields and languages present in "data" change. Text fields are objects whose '
            . 'keys are language ISO codes or IDs. "active" publishes (true) or hides (false) the page. "manufacturers" replaces '
            . 'the list of brand IDs. "photos" changes the legend or position of photos already uploaded in the back office. '
            . 'Everything is validated first: if one value is invalid nothing is saved and all errors are returned. '
            . 'Returns the changed fields and the updated page.',
        annotations: new PsMcpToolAnnotations(
            title: 'Update store page',
            readOnlyHint: false,
            destructiveHint: true,
            idempotentHint: true,
            openWorldHint: false,
        ),
        meta: ['category' => 'stores'],
    )]
    #[PsMcpSchema(
        properties: [
            'storeId' => ['type' => 'integer', 'description' => 'Store ID, as listed by list_store_pages', 'minimum' => 1],
            'data' => [
                'type' => 'object',
                'description' => 'Fields to update, e.g. {"title": {"it": "Negozio di scarpe a Jesolo"}, "active": true}',
                'additionalProperties' => false,
                'minProperties' => 1,
                'properties' => [
                    'active' => ['type' => 'boolean', 'description' => 'Page published (true) or hidden (false). Needs a title in every active language'],
                    'slug' => self::LOCALIZED_TEXT + ['description' => 'URL slug per language, e.g. "jesolo" for /it/negozi/jesolo (lowercase letters, digits, dashes; unique per language)'],
                    'title' => self::LOCALIZED_TEXT + ['description' => 'H1 of the page (plain text, max 255)'],
                    'meta_title' => self::LOCALIZED_TEXT + ['description' => 'Content of the <title> tag (plain text, max 255, ideally under 60)'],
                    'meta_description' => self::LOCALIZED_TEXT + ['description' => 'Meta description (plain text, max 512, ideally under 155)'],
                    'content' => self::LOCALIZED_TEXT + ['description' => 'Text of the page in HTML (p, h2, ul, strong, a...; no scripts)'],
                    'google_business_url' => ['type' => 'string', 'description' => 'https link of the Google Business profile (share link), empty string to remove'],
                    'manufacturers' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Brand (manufacturer) IDs sold in the store; replaces the current list'],
                    'photos' => [
                        'type' => 'array',
                        'description' => 'Legend and/or position of existing photos (IDs from get_store_page)',
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['id_photo'],
                            'properties' => [
                                'id_photo' => ['type' => 'integer'],
                                'position' => ['type' => 'integer', 'minimum' => 0],
                                'legend' => self::LOCALIZED_TEXT,
                            ],
                        ],
                    ],
                ],
            ],
        ],
        required: ['storeId', 'data'],
    )]
    public function updateStorePage(int $storeId, array $data): array
    {
        return $this->run(fn (): array => [
            'updated' => $this->editor->update($storeId, $data),
            'page' => $this->editor->get($storeId),
        ]);
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private function run(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (InvalidStorePageDataException $exception) {
            throw new PsMcpToolCallException($exception->getMessage(), self::ERROR_INVALID, $exception);
        } catch (PsMcpToolCallException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new PsMcpToolCallException('Unexpected error: ' . $exception->getMessage(), self::ERROR_UNEXPECTED, $exception);
        }
    }
}
