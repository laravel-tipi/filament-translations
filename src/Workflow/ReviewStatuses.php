<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow;

use BackedEnum;
use InvalidArgumentException;
use Tipi\Translations\Filament\Enums\ReviewStatus;
use Tipi\Translations\Models\TranslationState;

/**
 * The cases of the application's status enum that review sets (see
 * TranslationEditor::reviewStatuses()). Without "changes requested", a
 * locale goes back to "draft"; without "draft", to no status.
 */
final readonly class ReviewStatuses
{
    public const string DRAFT = 'draft';

    public const string IN_REVIEW = 'in_review';

    public const string CHANGES_REQUESTED = 'changes_requested';

    public const string APPROVED = 'approved';

    public function __construct(
        public ?BackedEnum $draft,
        public BackedEnum $inReview,
        public ?BackedEnum $changesRequested,
        public BackedEnum $approved,
    ) {
        $enum = TranslationState::statusEnum();

        foreach ([$draft, $inReview, $changesRequested, $approved] as $status) {
            if ($status !== null && ($enum === null || ! $status instanceof $enum)) {
                throw new InvalidArgumentException(sprintf(
                    'Review statuses must be cases of the status enum [tipi.translations.states.status_enum], %s given.',
                    $enum === null ? 'but none is configured' : '['.$status::class.'] instead of ['.$enum.']',
                ));
            }
        }
    }

    /**
     * The package's ReviewStatus, when it is the configured status enum.
     */
    public static function fromConfiguredEnum(): self
    {
        $enum = TranslationState::statusEnum();

        if ($enum !== ReviewStatus::class) {
            throw new InvalidArgumentException($enum === null
                ? 'Review needs a status enum: set [tipi.translations.states.status_enum] to '.ReviewStatus::class.' or to your own enum, mapped with TranslationEditor::reviewStatuses().'
                : "Map the cases of [{$enum}] that review sets with TranslationEditor::reviewStatuses().");
        }

        return new self(ReviewStatus::Draft, ReviewStatus::InReview, ReviewStatus::ChangesRequested, ReviewStatus::Approved);
    }

    /**
     * The status after changes are requested.
     */
    public function afterChangesRequested(): ?BackedEnum
    {
        return $this->changesRequested ?? $this->draft;
    }

    /**
     * What a stored status means for review: draft, in_review,
     * changes_requested, approved, or null (none, or another case).
     */
    public function roleOf(BackedEnum|string|null $status): ?string
    {
        if ($status === null) {
            return null;
        }

        $value = $status instanceof BackedEnum ? $status->value : $status;

        return match (true) {
            $value === $this->inReview->value => self::IN_REVIEW,
            $value === $this->approved->value => self::APPROVED,
            $this->changesRequested !== null && $value === $this->changesRequested->value => self::CHANGES_REQUESTED,
            $this->draft !== null && $value === $this->draft->value => self::DRAFT,
            default => null,
        };
    }
}
