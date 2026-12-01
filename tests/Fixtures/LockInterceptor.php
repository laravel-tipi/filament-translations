<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * What happens, once, when the next save of a fixture model asks for the
 * translations lock (see Models\Concerns\InterceptsLocks).
 */
final class LockInterceptor
{
    /**
     * @var (Closure(Model): void)|null
     */
    private static ?Closure $next = null;

    /**
     * @param  Closure(Model): void  $callback  May throw, like a refused lock.
     */
    public static function next(Closure $callback): void
    {
        self::$next = $callback;
    }

    public static function intercept(Model $record): void
    {
        $callback = self::$next;
        self::$next = null;

        $callback?->__invoke($record);
    }

    public static function reset(): void
    {
        self::$next = null;
    }
}
