<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Tipi\Translations\Filament\Workflow\Models\TranslationAssignment;
use Tipi\Translations\Filament\Workflow\Models\TranslationReview;

/**
 * The workflow options ([tipi.filament-translations.workflow]), each with
 * its default when it isn't configured.
 */
final readonly class WorkflowConfig
{
    public const string KEY = 'tipi.filament-translations.workflow';

    /**
     * @param  class-string<TranslationAssignment>  $assignmentModel
     * @param  class-string<TranslationReview>  $reviewModel
     * @param  class-string<Model>|null  $userModel
     */
    public function __construct(
        public bool $tables = false,
        public string $assignmentModel = TranslationAssignment::class,
        public string $reviewModel = TranslationReview::class,
        public ?string $userModel = null,
    ) {}

    public static function current(): self
    {
        $config = config(self::KEY);

        if ($config === null) {
            return new self;
        }

        if (! is_array($config)) {
            throw new InvalidArgumentException('['.self::KEY.'] must be an array.');
        }

        $unknown = array_diff(array_keys($config), ['tables', 'assignment_model', 'review_model', 'user_model']);

        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown option ['.self::KEY.'.'.reset($unknown).'].');
        }

        return new self(
            tables: (bool) ($config['tables'] ?? false),
            assignmentModel: self::model($config, 'assignment_model', TranslationAssignment::class),
            reviewModel: self::model($config, 'review_model', TranslationReview::class),
            userModel: isset($config['user_model']) ? self::model($config, 'user_model', Model::class) : null,
        );
    }

    /**
     * The model of the users assigned and reviewing.
     *
     * @return class-string<Model>
     */
    public function userModel(): string
    {
        $model = $this->userModel ?? config('auth.providers.users.model');

        if (! is_string($model) || ! is_a($model, Model::class, true)) {
            throw new InvalidArgumentException('Set ['.self::KEY.'.user_model] to the users\' Eloquent model.');
        }

        return $model;
    }

    /**
     * @template T of Model
     *
     * @param  array<array-key, mixed>  $config
     * @param  class-string<T>  $parent
     * @return class-string<T>
     */
    private static function model(array $config, string $key, string $parent): string
    {
        $model = $config[$key] ?? $parent;

        if (! is_string($model) || ! is_a($model, $parent, true)) {
            throw new InvalidArgumentException('['.self::KEY.".{$key}] must be a subclass of [{$parent}].");
        }

        return $model;
    }
}
