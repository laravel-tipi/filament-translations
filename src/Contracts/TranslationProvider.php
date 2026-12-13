<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Contracts;

/**
 * Machine translation for the editor's suggestions: DeepL, Google, an LLM
 * or an internal service. The package calls none itself.
 *
 * Texts carry the editor's tags as XML (<b1>…</b1>, <img3/>): providers
 * that keep markup (DeepL's tag_handling=xml, most LLMs when asked) return
 * them in place. A suggestion that drops or invents tags fails validation
 * when saved, as a typed text would.
 */
interface TranslationProvider
{
    /**
     * @param  list<string>  $texts
     * @param  string  $from  the locale code of the texts
     * @param  string  $to  the locale code to translate into
     * @return list<string|null> in the same order; null for no suggestion
     */
    public function translate(array $texts, string $from, string $to): array;
}
