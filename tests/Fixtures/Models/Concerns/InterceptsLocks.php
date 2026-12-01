<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Models\Concerns;

use Closure;
use Tipi\Translations\Filament\Tests\Fixtures\LockInterceptor;

/**
 * Lets a test act at the moment a save asks Translations for the lock:
 * another save that wins it, or a refused lock. Use it instead of the
 * storage trait's method, which stays available as
 * lockTranslationsInStorage().
 */
trait InterceptsLocks
{
    public function lockTranslationsForUpdate(Closure $callback): mixed
    {
        LockInterceptor::intercept($this);

        return $this->lockTranslationsInStorage($callback);
    }
}
