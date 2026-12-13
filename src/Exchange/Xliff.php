<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Exchange;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * XLIFF 1.2, which every CAT tool reads: one <file> per model, locale and
 * position; a <group> per record; a <trans-unit> per segment. The editor's
 * tags become inline <g id="b1">…</g> and <x id="img3"/>, so tools protect
 * them. Fingerprints go in the standard "extradata" attribute, which tools
 * keep; the model and position in the file's "original".
 *
 * @internal
 */
final class Xliff
{
    public const string NAMESPACE = 'urn:oasis:names:tc:xliff:document:1.2';

    /**
     * @param  list<ExchangeUnit>  $units  of one locale
     */
    public static function write(array $units): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $xliff = $document->createElementNS(self::NAMESPACE, 'xliff');
        $xliff->setAttribute('version', '1.2');
        $document->appendChild($xliff);

        $files = [];

        foreach ($units as $unit) {
            $files[$unit->model."\0".$unit->locale."\0".ExchangeUnit::positionKey($unit->position)][] = $unit;
        }

        foreach ($files as $fileUnits) {
            $first = $fileUnits[0];
            $file = $document->createElementNS(self::NAMESPACE, 'file');
            $file->setAttribute('original', self::original($first->model, $first->position));
            $file->setAttribute('source-language', $first->sourceLocale);
            $file->setAttribute('target-language', $first->locale);
            $file->setAttribute('datatype', 'plaintext');
            $xliff->appendChild($file);

            $body = $document->createElementNS(self::NAMESPACE, 'body');
            $file->appendChild($body);
            $groups = [];

            foreach ($fileUnits as $unit) {
                if (! isset($groups[$unit->record])) {
                    $group = $document->createElementNS(self::NAMESPACE, 'group');
                    $group->setAttribute('id', $unit->record);

                    if ($unit->recordTitle !== '') {
                        $group->setAttribute('resname', $unit->recordTitle);
                    }

                    $body->appendChild($groups[$unit->record] = $group);
                }

                $element = $document->createElementNS(self::NAMESPACE, 'trans-unit');
                $element->setAttribute('id', $unit->record.'/'.$unit->segment);
                $element->setAttribute('resname', $unit->field);
                $element->setAttribute('extradata', 's:'.$unit->sourceHash.';t:'.$unit->targetHash);
                $groups[$unit->record]->appendChild($element);

                $source = $document->createElementNS(self::NAMESPACE, 'source');
                $source->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
                self::appendInline($document, $source, $unit->source);
                $element->appendChild($source);

                $target = $document->createElementNS(self::NAMESPACE, 'target');
                $target->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
                $target->setAttribute('state', match ($unit->status) {
                    'translated', 'inherited' => 'translated',
                    'outdated', 'inherited-outdated' => 'needs-review-translation',
                    default => 'needs-translation',
                });
                self::appendInline($document, $target, $unit->target ?? '');
                $element->appendChild($target);

                if ($unit->context !== '') {
                    $note = $document->createElementNS(self::NAMESPACE, 'note');
                    $note->appendChild($document->createTextNode($unit->context));
                    $element->appendChild($note);
                }
            }
        }

        return (string) $document->saveXML();
    }

    /**
     * The units of an XLIFF document, with what each target says now.
     * Sources aren't read back: the fingerprints tell whether they changed.
     *
     * @return list<ExchangeUnit>
     *
     * @throws InvalidExchangeFile
     */
    public static function read(string $xml): array
    {
        $document = new DOMDocument;

        if (trim($xml) === '' || ! @$document->loadXML($xml, LIBXML_NONET)) {
            throw new InvalidExchangeFile('xliff');
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('x', self::NAMESPACE);
        $units = [];

        foreach ($xpath->query('//x:file') ?: [] as $file) {
            /** @var DOMElement $file */
            [$model, $position] = self::parseOriginal($file->getAttribute('original'));
            $locale = $file->getAttribute('target-language');

            foreach ($xpath->query('.//x:trans-unit', $file) ?: [] as $element) {
                /** @var DOMElement $element */
                $id = $element->getAttribute('id');
                $slash = strrpos($id, '/');

                if ($slash === false) {
                    continue;
                }

                preg_match('/s:([0-9a-f]*);t:([0-9a-f]*)/', $element->getAttribute('extradata'), $hashes);
                $target = $xpath->query('x:target', $element)->item(0);

                $units[] = new ExchangeUnit(
                    model: $model,
                    record: substr($id, 0, $slash),
                    locale: $locale,
                    position: $position,
                    segment: substr($id, $slash + 1),
                    source: '',
                    target: $target === null ? null : self::readInline($target),
                    sourceHash: $hashes[1] ?? '',
                    targetHash: $hashes[2] ?? '',
                    field: $element->getAttribute('resname'),
                );
            }
        }

        return $units;
    }

    /**
     * @param  array<string, string>  $position
     */
    private static function original(string $model, array $position): string
    {
        $key = ExchangeUnit::positionKey($position);

        return $key === '' ? $model : $model.'#'.$key;
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private static function parseOriginal(string $original): array
    {
        [$model, $position] = array_pad(explode('#', $original, 2), 2, '');

        return [$model, ExchangeUnit::positionFromKey($position)];
    }

    /**
     * The editor's text with its tags as XLIFF inline elements.
     */
    private static function appendInline(DOMDocument $document, DOMElement $parent, string $text): void
    {
        $stack = [$parent];
        $parts = preg_split('#(</?[a-z]+[1-9][0-9]*/?>)#', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($parts as $part) {
            $current = $stack[array_key_last($stack)];

            if (preg_match('#^<(/?)([a-z]+[1-9][0-9]*)(/?)>$#', $part, $tag)) {
                if ($tag[3] === '/') {
                    $x = $document->createElementNS(self::NAMESPACE, 'x');
                    $x->setAttribute('id', $tag[2]);
                    $current->appendChild($x);
                } elseif ($tag[1] === '/') {
                    if (count($stack) > 1) {
                        array_pop($stack);
                    }
                } else {
                    $g = $document->createElementNS(self::NAMESPACE, 'g');
                    $g->setAttribute('id', $tag[2]);
                    $current->appendChild($g);
                    $stack[] = $g;
                }

                continue;
            }

            $current->appendChild($document->createTextNode($part));
        }
    }

    /**
     * An XLIFF inline element's content as the editor's text.
     */
    private static function readInline(DOMNode $node): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $id = $child->getAttribute('id');
                $name = $child->localName;

                $text .= match (true) {
                    $name === 'g' && $id !== '' => "<{$id}>".self::readInline($child)."</{$id}>",
                    $name === 'x' && $id !== '' => "<{$id}/>",
                    default => self::readInline($child),
                };
            } else {
                $text .= $child->textContent;
            }
        }

        return $text;
    }
}
