<?php

declare(strict_types=1);

use Tipi\Translations\Filament\Support\WordDiff;

it('marks removed and added words, keeping whitespace', function (): void {
    expect((string) WordDiff::html('Dry red wine.', 'Dry white wine, chilled.'))
        ->toBe('Dry <del>red</del><ins>white</ins> <del>wine.</del><ins>wine, chilled.</ins>')
        ->and((string) WordDiff::html('საფერავი', 'საფერავი რეზერვი'))->toBe('საფერავი<ins> რეზერვი</ins>');
});

it('escapes texts, and keeps line breaks', function (): void {
    expect((string) WordDiff::html("<b1>Old</b1>\nline", "<b1>New</b1>\nline"))
        ->toBe("<del>&lt;b1&gt;Old&lt;/b1&gt;</del><ins>&lt;b1&gt;New&lt;/b1&gt;</ins><br>\nline");
});

it('shows long texts as one removal and one addition', function (): void {
    $old = implode(' ', array_fill(0, 600, 'a'));
    $new = implode(' ', array_fill(0, 600, 'b'));

    expect((string) WordDiff::html($old, $new))->toStartWith('<del>a a')->toContain('</del><ins>b b');
});
