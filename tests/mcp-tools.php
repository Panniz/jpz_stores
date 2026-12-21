<?php
/**
 * Test degli strumenti MCP su un PrestaShop vero (database di prova!).
 *
 * Gira dentro il container di sviluppo, come www-data:
 *   php modules/jpz_stores/tests/mcp-tools.php <id_store>
 *
 * Il server MCP (ps_mcp_server) non è pubblico: attributi ed eccezioni sono
 * simulati, il container è quello di mcp/sdk, che crea le classi come il
 * server vero. Alla fine la pagina torna com'era.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__, 3);
require $root . '/config/config.inc.php';
require __DIR__ . '/ps-mcp-server-doubles.php';
require __DIR__ . '/sdk-container/mcp-exceptions.php';
require __DIR__ . '/sdk-container/Container.php';
require_once dirname(__DIR__) . '/jpz_stores.php';

use Jpz\Stores\Mcp\StorePageTools;
use Jpz\Stores\Repository\StorePageRepository;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpSchema;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpTool;
use PrestaShop\Module\PsMcpServer\Server\Exceptions\PsMcpToolCallException;

$storeId = (int) ($argv[1] ?? 1);
$failures = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $failures;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . ($ok || $detail === '' ? '' : ' -> ' . $detail) . PHP_EOL;
    if (!$ok) {
        ++$failures;
    }
}

function expectError(callable $call, string $label, array $contains): void
{
    try {
        $call();
        check($label, false, 'no error');
    } catch (PsMcpToolCallException $exception) {
        $missing = array_filter($contains, static fn (string $text): bool => !str_contains($exception->getMessage(), $text));
        check($label, $missing === [], $exception->getMessage());
    }
}

// 1. Attributi istanziabili, schema uguale ai parametri dei metodi.
$names = [];
foreach ((new ReflectionClass(StorePageTools::class))->getMethods() as $method) {
    $toolAttribute = $method->getAttributes(PsMcpTool::class)[0] ?? null;
    if ($toolAttribute === null) {
        continue;
    }
    $tool = $toolAttribute->newInstance();
    $names[] = $tool->name;
    $schema = $method->getAttributes(PsMcpSchema::class)[0];
    $schema->newInstance();
    $properties = array_keys($schema->getArguments()['properties']);
    $parameters = array_map(static fn (ReflectionParameter $p): string => $p->getName(), $method->getParameters());
    check($tool->name . ': schema = parametri', $properties === $parameters, implode(',', $properties) . ' vs ' . implode(',', $parameters));
    foreach ($schema->getArguments()['required'] ?? [] as $required) {
        check($tool->name . ": '$required' obbligatorio", !$method->getParameters()[array_search($required, $parameters, true)]->isOptional());
    }
}
check('tre strumenti', $names === ['list_store_pages', 'get_store_page', 'update_store_page'], implode(',', $names));

// 2. Il container di mcp/sdk crea la classe (costruttore senza dipendenze).
$tools = (new Mcp\Capability\Registry\Container())->get(StorePageTools::class);
check('creato dal container mcp/sdk', $tools instanceof StorePageTools);

$repository = new StorePageRepository();
$backup = $repository->find($storeId);
$backupPhotos = $repository->findPhotos($storeId);

try {
    // 3. Elenco.
    $list = $tools->listStorePages();
    $ids = array_column($list['stores'], 'id_store');
    check('list_store_pages contiene il negozio', in_array($storeId, $ids, true), json_encode($ids));

    // 4. Lettura.
    $page = $tools->getStorePage($storeId);
    check('get_store_page: lingue it/en', isset($page['translations']['it'], $page['translations']['en']), json_encode(array_keys($page['translations'])));
    check('get_store_page: dati del negozio', $page['store']['city'] !== '');
    expectError(fn () => $tools->getStorePage(999999), 'negozio inesistente', ['store 999999 does not exist']);

    // 5. Modifica valida, parziale.
    $manufacturerId = (int) Db::getInstance()->getValue('SELECT id_manufacturer FROM ' . _DB_PREFIX_ . 'manufacturer ORDER BY id_manufacturer');
    $before = $page['translations'];
    $result = $tools->updateStorePage($storeId, [
        'title' => ['it' => 'Negozio di scarpe Al Principe a Test', 'en' => 'Al Principe shoe shop in Test'],
        'meta_description' => ['1' => 'Descrizione di prova'],
        'content' => ['it' => '<p>Primo <strong>paragrafo</strong>.</p><p>Secondo.</p>'],
        'slug' => ['en' => 'test-store'],
        'google_business_url' => 'https://maps.app.goo.gl/abc123',
        'manufacturers' => [$manufacturerId, $manufacturerId],
    ]);
    $after = $result['page'];
    check('update: campi modificati', $result['updated'] === ['slug.en', 'title.it', 'title.en', 'meta_description.it', 'content.it', 'google_business_url', 'manufacturers'], json_encode($result['updated']));
    check('update: titolo it', $after['translations']['it']['title'] === 'Negozio di scarpe Al Principe a Test');
    check('update: HTML conservato', $after['translations']['it']['content'] === '<p>Primo <strong>paragrafo</strong>.</p><p>Secondo.</p>', $after['translations']['it']['content']);
    check('update: meta_title non toccato', $after['translations']['it']['meta_title'] === $before['it']['meta_title']);
    check('update: slug it non toccato', $after['translations']['it']['slug'] === ($before['it']['slug'] ?: ($before['it']['slug_default'] ?? '')), $after['translations']['it']['slug']);
    check('update: slug en', $after['translations']['en']['slug'] === 'test-store');
    check('update: marche senza doppioni', array_column($after['manufacturers'], 'id_manufacturer') === [$manufacturerId]);
    check('update: link Google', $after['google_business_url'] === 'https://maps.app.goo.gl/abc123');
    check('update: URL di anteprima', is_string($after['translations']['en']['preview_url']) && str_contains($after['translations']['en']['preview_url'], 'test-store'), (string) $after['translations']['en']['preview_url']);

    // 6. Dati non validi: errori tutti insieme e niente salvato.
    $snapshot = $repository->find($storeId);
    expectError(fn () => $tools->updateStorePage($storeId, [
        'title' => ['it' => 'Cambiato'],
        'slug' => ['it' => 'Con Spazi'],
        'content' => ['en' => '<p onclick="alert(1)">x</p>'],
        'meta_title' => ['xx' => 'lingua inesistente', 'en' => '<b>html</b>'],
        'meta_description' => ['it' => str_repeat('a', 513)],
        'google_business_url' => 'http://maps.google.com/x',
        'manufacturers' => [99999999],
        'colore' => 'rosso',
    ]), 'dati non validi', [
        'unknown field "colore"',
        'slug.it: only lowercase',
        'content.en: contains forbidden code',
        'meta_title: unknown language "xx"',
        'meta_title.en: plain text only',
        'meta_description.it: 513 characters',
        'google_business_url must be an https URL',
        'brand 99999999 does not exist',
    ]);
    check('dati non validi: niente salvato', $repository->find($storeId) == $snapshot);

    // 7. Slug già usato da un altro negozio.
    $other = array_values(array_filter($list['stores'], static fn (array $s): bool => $s['id_store'] !== $storeId && $s['slug'] !== ''))[0] ?? null;
    if ($other !== null) {
        expectError(fn () => $tools->updateStorePage($storeId, ['slug' => ['it' => $other['slug']]]), 'slug duplicato', ['already used by another store']);
    }

    // 8. Attivazione senza titolo in tutte le lingue.
    expectError(fn () => $tools->updateStorePage($storeId, ['active' => true, 'title' => ['en' => '']]), 'attiva senza titolo', ['title.en cannot be empty while the page is active']);
    expectError(fn () => $tools->updateStorePage($storeId, ['active' => 'si']), 'active non booleano', ['active must be true or false']);

    // 9. Foto: didascalia di una foto che non è del negozio.
    expectError(fn () => $tools->updateStorePage($storeId, ['photos' => [['id_photo' => 999999, 'legend' => ['it' => 'x']]]]), 'foto non del negozio', ['is not a photo of this store']);
    if ($backupPhotos !== []) {
        $idPhoto = $backupPhotos[0]['id_photo'];
        $result = $tools->updateStorePage($storeId, ['photos' => [['id_photo' => $idPhoto, 'legend' => ['it' => 'Vetrina di prova']]]]);
        check('foto: didascalia salvata', $result['page']['photos'][0]['legend']['it'] === 'Vetrina di prova', json_encode($result['page']['photos'][0]));
    }

    // 10. Pubblicazione: la pagina risponde con il nuovo slug.
    $languages = Language::getLanguages(true);
    $titles = [];
    foreach ($languages as $language) {
        $titles[$language['iso_code']] = 'Titolo ' . $language['iso_code'];
    }
    $result = $tools->updateStorePage($storeId, ['active' => true, 'title' => $titles]);
    check('attivazione', $result['page']['active'] === true && in_array('active', $result['updated'], true));
} finally {
    // Ripristino.
    Db::getInstance()->delete(StorePageRepository::TABLE, 'id_store = ' . $storeId);
    Db::getInstance()->delete(StorePageRepository::TABLE_LANG, 'id_store = ' . $storeId);
    if ($backup !== null) {
        $repository->save($storeId, $backup, $backup['lang']);
    }
    foreach ($backupPhotos as $photo) {
        $repository->updatePhoto($photo['id_photo'], $photo['position'], $photo['legend']);
    }
    $restored = $repository->find($storeId);
    unset($restored['date_upd'], $backup['date_upd']);
    check('pagina ripristinata', $restored == $backup, json_encode($restored));
}

echo PHP_EOL . ($failures === 0 ? 'OK' : $failures . ' FAILED') . PHP_EOL;
exit($failures === 0 ? 0 : 1);
