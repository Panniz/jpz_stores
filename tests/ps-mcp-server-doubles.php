<?php
/**
 * Minimal test doubles of the ps_mcp_server attributes and exceptions.
 *
 * Unlike the IDE stubs, the exception doubles really are throwable, so the smoke test can assert on them.
 */

namespace PrestaShop\Module\PsMcpServer\Server\Attributes {
    #[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_CLASS)]
    class PsMcpTool
    {
        public function __construct(public ?string $name = null, public ?string $title = null, public ?string $description = null, public ?PsMcpToolAnnotations $annotations = null, public ?array $icons = null, public ?array $meta = null, public ?array $outputSchema = null)
        {
        }
    }

    #[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_PARAMETER)]
    class PsMcpSchema
    {
        public function __construct(?array $definition = null, ?string $type = null, ?string $description = null, ?array $enum = null, ?string $format = null, ?int $minLength = null, ?int $maxLength = null, ?string $pattern = null, int|float|null $minimum = null, int|float|null $maximum = null, ?bool $exclusiveMinimum = null, ?bool $exclusiveMaximum = null, int|float|null $multipleOf = null, ?array $items = null, ?int $minItems = null, ?int $maxItems = null, ?bool $uniqueItems = null, ?array $properties = null, ?array $required = null, bool|array|null $additionalProperties = null)
        {
        }
    }

    class PsMcpToolAnnotations
    {
        public function __construct(public readonly ?string $title = null, public readonly ?bool $readOnlyHint = null, public readonly ?bool $destructiveHint = null, public readonly ?bool $idempotentHint = null, public readonly ?bool $openWorldHint = null)
        {
        }
    }
}

namespace PrestaShop\Module\PsMcpServer\Server\Exceptions {
    class PsMcpToolCallException extends \RuntimeException
    {
        public function __construct(string $message, int $exitCode, ?\Throwable $previous = null)
        {
            parent::__construct($message, $exitCode, $previous);
        }
    }
}
