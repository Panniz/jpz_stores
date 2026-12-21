<?php

declare(strict_types=1);

namespace Jpz\Stores\Editor;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Dati non validi per una pagina negozio: contiene tutti gli errori trovati,
 * così chi scrive li può correggere in un colpo solo.
 */
final class InvalidStorePageDataException extends \InvalidArgumentException
{
    /** @var list<string> */
    private array $violations;

    /**
     * @param list<string> $violations
     */
    public function __construct(array $violations)
    {
        $this->violations = $violations;
        parent::__construct('Invalid data: ' . implode('; ', $violations));
    }

    /**
     * @return list<string>
     */
    public function getViolations(): array
    {
        return $this->violations;
    }
}
