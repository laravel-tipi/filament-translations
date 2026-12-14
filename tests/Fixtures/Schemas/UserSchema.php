<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Attributes\Unique;
use Tipi\DbSchema\Schema;

/**
 * Laravel's users table, with what the fixture policies read: the locales
 * a translator may translate (null: all), whether they may edit and
 * whether they review translations.
 */
#[Table('users')]
#[Timestamps]
final class UserSchema extends Schema
{
    #[Id]
    public int $id;

    #[Column(length: 255)]
    public string $name;

    #[Column(length: 255)]
    #[Unique]
    public string $email;

    #[Column(type: 'timestamp')]
    public ?string $email_verified_at;

    #[Column(length: 255)]
    public string $password;

    #[Column(length: 100)]
    public ?string $remember_token;

    #[Column(type: 'json')]
    public ?array $translator_locales;

    #[Column(default: true)]
    public bool $can_edit;

    #[Column(default: false)]
    public bool $can_review;
}
