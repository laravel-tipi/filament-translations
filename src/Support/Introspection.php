<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Support;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Tipi\Translations\Concerns\HasTranslationStates;
use Tipi\Translations\Filament\Resources\Concerns\Translatable;

/**
 * What the package needs to know about the classes it is given, read once
 * per class: tables ask for every row.
 *
 * @internal
 */
final class Introspection
{
    /**
     * @var array<class-string, bool>
     */
    private static array $states = [];

    /**
     * @var array<class-string, bool>
     */
    private static array $resources = [];

    /**
     * Whether the model keeps translation states (HasTranslationStates):
     * drafts, sources, outdated marks and statuses.
     *
     * @param  Model|class-string<Model>  $model
     */
    public static function usesStates(Model|string $model): bool
    {
        $class = is_string($model) ? $model : $model::class;

        return self::$states[$class] ??= in_array(HasTranslationStates::class, class_uses_recursive($class), true);
    }

    /**
     * Whether the resource uses the Translatable concern.
     */
    public static function isTranslatable(string $resource): bool
    {
        return self::$resources[$resource] ??= is_subclass_of($resource, Resource::class)
            && in_array(Translatable::class, class_uses_recursive($resource), true);
    }

    /**
     * The resource of a Livewire page or table, when it is translatable.
     *
     * @return class-string<resource>|null
     */
    public static function translatableResourceOf(object $livewire): ?string
    {
        $resource = method_exists($livewire, 'getResource') ? $livewire::getResource() : null;

        return is_string($resource) && self::isTranslatable($resource) ? $resource : null;
    }
}
