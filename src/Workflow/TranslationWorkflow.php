<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow;

use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Events\TranslationApproved;
use Tipi\Translations\Filament\Events\TranslationAssigned;
use Tipi\Translations\Filament\Events\TranslationChangesRequested;
use Tipi\Translations\Filament\Events\TranslationSubmitted;
use Tipi\Translations\Filament\Workflow\Models\TranslationAssignment;
use Tipi\Translations\Filament\Workflow\Models\TranslationReview;

/**
 * Assignments, review history, notifications and events: what happens
 * around the editor's review steps. History and assignments need the
 * workflow tables; notifications, a panel with database notifications.
 */
final class TranslationWorkflow
{
    public static function usesTables(): bool
    {
        return WorkflowConfig::current()->tables;
    }

    /*
    |--------------------------------------------------------------------------
    | Review
    |--------------------------------------------------------------------------
    */

    /**
     * After a review step: record it, end the assignments of an approved
     * locale, notify who it concerns and dispatch its event.
     */
    public static function reviewed(RecordEditor $editor, string $locale, string $event, ?string $comment): void
    {
        $record = $editor->record;
        $user = self::currentUser();
        $comment = filled($comment) ? trim((string) $comment) : null;
        $recipients = $event === TranslationReview::SUBMITTED ? $editor->config->getReviewers($record, $locale) : [];

        if (self::usesTables()) {
            if ($event !== TranslationReview::SUBMITTED) {
                $recipients = [
                    self::latestReview($record, $locale, TranslationReview::SUBMITTED)?->user,
                    ...self::assignments($record, $locale)->map(fn (TranslationAssignment $assignment): ?Model => $assignment->assignee)->all(),
                ];
            }

            $model = WorkflowConfig::current()->reviewModel;
            $model::query()->create([
                'translatable_type' => $record->getMorphClass(),
                'translatable_id' => $model::translatableKey($record->getKey()),
                'locale_code' => $locale,
                'event' => $event,
                'user_id' => $user === null ? null : $model::userKey($user),
                'comment' => $comment,
            ]);

            if ($event === TranslationReview::APPROVED) {
                WorkflowConfig::current()->assignmentModel::query()->forRecord($record, $locale)->delete();
            }
        }

        $name = $editor->locales()->get($locale)?->name ?? $locale;

        self::notify($recipients, __("tipi-filament-translations::editor.review.notifications.{$event}", [
            'user' => self::userName($user),
            'locale' => $name,
            'record' => $editor->recordTitle(),
        ]), $comment, self::editorUrl($editor->config->getResource(), $record, $locale));

        event(match ($event) {
            TranslationReview::SUBMITTED => new TranslationSubmitted($record, $locale, $user, $comment),
            TranslationReview::APPROVED => new TranslationApproved($record, $locale, $user, $comment),
            default => new TranslationChangesRequested($record, $locale, $user, $comment),
        });
    }

    /**
     * The latest step of a locale's review, or of one kind of step.
     */
    public static function latestReview(Model $record, string $locale, ?string $event = null): ?TranslationReview
    {
        if (! self::usesTables()) {
            return null;
        }

        return WorkflowConfig::current()->reviewModel::query()
            ->forRecord($record, $locale)
            ->when($event !== null, fn (Builder $query): Builder => $query->where('event', $event))
            ->with('user')
            ->latest('id')
            ->first();
    }

    /**
     * The latest steps of a locale's review, newest first.
     *
     * @return Collection<int, TranslationReview>
     */
    public static function history(Model $record, string $locale, int $limit = 10): Collection
    {
        if (! self::usesTables()) {
            return new Collection;
        }

        return WorkflowConfig::current()->reviewModel::query()
            ->forRecord($record, $locale)
            ->with('user')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Assignment
    |--------------------------------------------------------------------------
    */

    /**
     * The assignments of a record, or of one of its locales, soonest due
     * first.
     *
     * @return Collection<int, TranslationAssignment>
     */
    public static function assignments(Model $record, ?string $locale = null): Collection
    {
        if (! self::usesTables()) {
            return new Collection;
        }

        return WorkflowConfig::current()->assignmentModel::query()
            ->forRecord($record, $locale)
            ->with('assignee')
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * The assignments of many records, by record key and locale, for
     * tables: one query.
     *
     * @param  class-string<Model>|Model  $model
     * @param  list<int|string>  $keys
     * @return array<string, array<string, list<TranslationAssignment>>>
     */
    public static function assignmentsOf(Model|string $model, array $keys): array
    {
        if (! self::usesTables() || $keys === []) {
            return [];
        }

        $instance = $model instanceof Model ? $model : new $model;
        $assignmentModel = WorkflowConfig::current()->assignmentModel;
        $byRecord = [];

        $assignments = $assignmentModel::query()
            ->where('translatable_type', $instance->getMorphClass())
            ->whereIn('translatable_id', array_map($assignmentModel::translatableKey(...), $keys))
            ->with('assignee')
            ->orderBy('id')
            ->get();

        foreach ($assignments as $assignment) {
            $byRecord[(string) $assignment->translatable_id][$assignment->locale_code][] = $assignment;
        }

        return $byRecord;
    }

    /**
     * Assign users a locale of a record. With $sync, the locale's other
     * assignees are unassigned; otherwise they stay. Only users the editor
     * may assign (TranslationEditor::assignableUsers()) are; existing
     * assignments get the new due date and comment.
     *
     * @param  list<int|string>  $users  user keys
     * @return list<string> the keys of the users newly assigned
     */
    public static function assign(RecordEditor $editor, string $locale, array $users, ?CarbonInterface $due = null, ?string $comment = null, bool $sync = false): array
    {
        $record = $editor->record;
        $model = WorkflowConfig::current()->assignmentModel;
        $users = self::assignable($editor, $locale, $users);
        $existing = $model::query()->forRecord($record, $locale)->get()->keyBy('assignee_id');
        $assigner = self::currentUser();
        $comment = filled($comment) ? trim((string) $comment) : null;
        $new = [];

        if ($sync) {
            $model::query()->forRecord($record, $locale)->whereNotIn('assignee_id', $users)->delete();
        }

        foreach ($users as $user) {
            $assignment = $existing->get($user) ?? new $model([
                'translatable_type' => $record->getMorphClass(),
                'translatable_id' => $model::translatableKey($record->getKey()),
                'locale_code' => $locale,
                'assignee_id' => $user,
            ]);

            $isNew = ! $assignment->exists;

            $assignment->fill([
                'assigned_by_id' => $isNew ? ($assigner === null ? null : $model::userKey($assigner)) : $assignment->assigned_by_id,
                'due_at' => $due,
                'comment' => $comment,
            ])->save();

            if ($isNew) {
                $new[] = $user;
                event(new TranslationAssigned($record, $assignment, $assigner));
            }
        }

        if ($new !== []) {
            $userModel = WorkflowConfig::current()->userModel();

            self::notify(
                $userModel::query()->whereKey($new)->get()->all(),
                __('tipi-filament-translations::editor.assign.notification', [
                    'user' => self::userName($assigner),
                    'locale' => $editor->locales()->get($locale)?->name ?? $locale,
                    'record' => $editor->recordTitle(),
                ]),
                implode("\n", array_filter([
                    $due === null ? null : __('tipi-filament-translations::editor.assign.due', ['date' => $due->isoFormat('LL')]),
                    $comment,
                ])) ?: null,
                self::editorUrl($editor->config->getResource(), $record, $locale),
            );
        }

        return $new;
    }

    public static function unassign(Model $record, string $locale, int|string $user): void
    {
        $model = WorkflowConfig::current()->assignmentModel;

        $model::query()->forRecord($record, $locale)->where('assignee_id', $model::userKey($user))->delete();
    }

    /**
     * Of the given user keys, those the editor may assign the locale.
     *
     * @param  list<int|string>  $users
     * @return list<string>
     */
    public static function assignable(RecordEditor $editor, string $locale, array $users): array
    {
        $users = array_values(array_unique(array_map(fn (int|string $user): string => (string) $user, $users)));

        if ($users === []) {
            return [];
        }

        $candidates = $editor->config->getAssignableUsers($editor->record, $locale);

        $keys = $candidates instanceof Builder
            ? $candidates->whereKey($users)->get()->map(fn (Model $user): string => (string) $user->getKey())->all()
            : array_map(fn (Model $user): string => (string) $user->getKey(), array_filter([...$candidates], fn (mixed $user): bool => $user instanceof Model));

        return array_values(array_intersect($users, $keys));
    }

    /*
    |--------------------------------------------------------------------------
    | People and links
    |--------------------------------------------------------------------------
    */

    public static function currentUser(): ?Model
    {
        $user = Filament::auth()->user();

        return $user instanceof Model ? $user : null;
    }

    public static function userName(?Model $user): string
    {
        if ($user === null) {
            return __('tipi-filament-translations::editor.review.someone');
        }

        return $user instanceof Authenticatable ? Filament::getUserName($user) : (string) $user->getKey();
    }

    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), array_slice($words, 0, 2)));

        return Str::upper($initials === '' ? '?' : $initials);
    }

    /**
     * Where a locale of a record is edited: the resource's translations
     * page, or its table.
     *
     * @param  class-string<resource>|null  $resource
     */
    public static function editorUrl(?string $resource, Model $record, string $locale): ?string
    {
        if ($resource === null) {
            return null;
        }

        if ($resource::hasPage('translations')) {
            return $resource::getUrl('translations', ['record' => $record, 'locale' => $locale]);
        }

        return $resource::hasPage('index') ? $resource::getUrl('index') : null;
    }

    /**
     * Database notifications, when the panel has them. The current user is
     * never notified of their own steps.
     *
     * @param  iterable<Model|null>  $users
     */
    private static function notify(iterable $users, string $title, ?string $body, ?string $url): void
    {
        if (Filament::getCurrentPanel()?->hasDatabaseNotifications() !== true) {
            return;
        }

        $current = self::currentUser();
        $recipients = [];

        foreach ($users as $user) {
            if ($user instanceof Model && method_exists($user, 'notify') && ($current === null || ! $user->is($current))) {
                $recipients[$user::class.':'.$user->getKey()] = $user;
            }
        }

        if ($recipients === []) {
            return;
        }

        Notification::make()
            ->title($title)
            ->body($body)
            ->icon('heroicon-o-language')
            ->actions($url === null ? [] : [
                Action::make('open')->label(__('tipi-filament-translations::editor.review.open'))->url($url)->markAsRead(),
            ])
            ->sendToDatabase(array_values($recipients));
    }
}
