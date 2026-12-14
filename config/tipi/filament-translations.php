<?php

declare(strict_types=1);

use Tipi\Translations\Filament\Workflow\Models\TranslationAssignment;
use Tipi\Translations\Filament\Workflow\Models\TranslationReview;

return [

    /*
    |--------------------------------------------------------------------------
    | Workflow
    |--------------------------------------------------------------------------
    |
    | Assignment and review history, in two tables of this package:
    | translation_assignments (who translates which locale of a record,
    | until when) and translation_reviews (submissions, approvals and
    | requested changes, with their comments).
    |
    | "tables": set it to true to use them. They are then registered with
    | laravel-tipi/db-schema, like Translations' states table: generate the
    | migrations with `php artisan schema:generate`. Their translatable_id
    | column follows [tipi.translations.polymorphic.key_type].
    |
    | Review itself (TranslationEditor::requireReview()) needs Translations'
    | states and a status enum, not these tables: without them, reviews
    | have no comments or history, and nobody can be assigned.
    |
    | "user_model": the users assigned and reviewing, null for the model of
    | the default auth provider (auth.providers.users.model). User ids are
    | stored as strings, so any key type works.
    |
    */

    'workflow' => [
        'tables' => false,

        'assignment_model' => TranslationAssignment::class,

        'review_model' => TranslationReview::class,

        'user_model' => null,
    ],

];
