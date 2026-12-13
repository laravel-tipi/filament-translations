<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Dimensions;

use Closure;
use Tipi\ContentDimensions\Contracts\Dimension;
use Tipi\ContentDimensions\Contracts\ListsValues;

/**
 * A second dimension for attributes that vary by locale and market.
 * Germany falls back to the EU, then the default market; the EU and
 * Russia fall back to the default market.
 */
final class MarketDimension implements Dimension, ListsValues
{
    public string $current = 'default';

    public function key(): string
    {
        return 'market';
    }

    public function label(): string
    {
        return 'Market';
    }

    public function values(): array
    {
        return ['default' => 'Default', 'eu' => 'European Union', 'germany' => 'Germany', 'russia' => 'Russia'];
    }

    public function current(): string
    {
        return $this->current;
    }

    public function fallbacks(string $value): array
    {
        return match ($value) {
            'default' => [],
            'germany' => ['eu', 'default'],
            default => ['default'],
        };
    }

    public function within(string $value, Closure $callback): mixed
    {
        $previous = $this->current;
        $this->current = $value;

        try {
            return $callback();
        } finally {
            $this->current = $previous;
        }
    }

    public function allowsImplicitWrites(): bool
    {
        return true;
    }
}
