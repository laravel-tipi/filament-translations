<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Exchange;

/**
 * What an import would do to one record's locale at a position.
 *
 * @internal
 */
final class ImportEntry
{
    /**
     * @var array<string, string> segment key => text to write
     */
    public array $texts = [];

    public int $added = 0;

    public int $changed = 0;

    public int $unchanged = 0;

    /**
     * @var list<array{field: string, reason: string}> reason: "source", "changed" or "segment"
     */
    public array $conflicts = [];

    /**
     * @var list<array{field: string, message: string}>
     */
    public array $invalid = [];

    /**
     * @param  array<string, string>  $position
     */
    public function __construct(
        public readonly string $record,
        public readonly string $title,
        public readonly string $locale,
        public readonly array $position,
        public readonly string $positionLabel,
    ) {}

    public function conflict(string $field, string $reason): void
    {
        $this->conflicts[] = ['field' => $field, 'reason' => $reason];
    }

    public function invalid(string $field, string $message): void
    {
        $this->invalid[] = ['field' => $field, 'message' => $message];
    }
}
