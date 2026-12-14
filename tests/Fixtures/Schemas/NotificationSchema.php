<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Schemas;

use DateTimeInterface;
use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\ForeignId;
use Tipi\DbSchema\Attributes\Index;
use Tipi\DbSchema\Attributes\PrimaryKey;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

/**
 * Laravel's notifications table, for Filament's database notifications.
 */
#[Table('notifications')]
#[Timestamps]
#[PrimaryKey(columns: ['id'])]
#[Index(columns: ['notifiable_type', 'notifiable_id'])]
final class NotificationSchema extends Schema
{
    #[Column(type: 'uuid')]
    public string $id;

    #[Column(length: 255)]
    public string $type;

    #[Column(length: 255)]
    public string $notifiable_type;

    #[ForeignId]
    public int $notifiable_id;

    /** JSON: Filament reads data->>'format', which PostgreSQL allows on JSON only. */
    #[Column(type: 'json')]
    public array $data;

    #[Column(type: 'timestamp')]
    public ?DateTimeInterface $read_at;
}
