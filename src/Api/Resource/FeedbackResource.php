<?php

namespace HuseyinFiliz\TraderFeedback\Api\Resource;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Locale\TranslatorInterface;
use Flarum\Notification\NotificationSyncer;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use HuseyinFiliz\TraderFeedback\Events\FeedbackApproved;
use HuseyinFiliz\TraderFeedback\Events\FeedbackCreated;
use HuseyinFiliz\TraderFeedback\Events\FeedbackDeleted;
use HuseyinFiliz\TraderFeedback\Events\FeedbackRejected;
use HuseyinFiliz\TraderFeedback\Events\FeedbackUpdated;
use HuseyinFiliz\TraderFeedback\Models\Feedback;
use HuseyinFiliz\TraderFeedback\Notifications\FeedbackApprovedBlueprint;
use HuseyinFiliz\TraderFeedback\Notifications\FeedbackNeedsApprovalBlueprint;
use HuseyinFiliz\TraderFeedback\Notifications\FeedbackRejectedBlueprint;
use HuseyinFiliz\TraderFeedback\Notifications\NewFeedbackBlueprint;
use HuseyinFiliz\TraderFeedback\Services\FeedbackGuard;
use HuseyinFiliz\TraderFeedback\Services\StatsService;
use HuseyinFiliz\TraderFeedback\Services\UserSlugResolver;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\EmptyResponse;
use Psr\Log\LoggerInterface;
use Tobyz\JsonApiServer\Context as OriginalContext;

/**
 * @extends AbstractDatabaseResource<Feedback>
 */
class FeedbackResource extends AbstractDatabaseResource
{
    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected TranslatorInterface $translator,
        protected FeedbackGuard $guard,
        protected StatsService $stats,
        protected NotificationSyncer $notifications,
        protected UserSlugResolver $slugs,
        protected LoggerInterface $log,
        protected ConnectionInterface $db
    ) {
    }

    public function type(): string
    {
        return 'trader-feedbacks';
    }

    public function model(): string
    {
        return Feedback::class;
    }

    public function scope(Builder $query, OriginalContext $context): void
    {
        $actor = $context->getActor();

        $query->whereVisibleTo($actor);

        if (!$actor->hasPermission('huseyinfiliz-traderfeedback.moderate')) {
            $query->where('is_approved', true);
        }
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->paginate(defaultLimit: 20, maxLimit: 100)
                ->defaultSort('-createdAt')
                ->defaultInclude(['fromUser', 'toUser', 'discussion'])
                ->eagerLoad(['fromUser.groups', 'toUser.groups', 'discussion.state']),
            Endpoint\Show::make()
                ->defaultInclude(['fromUser', 'toUser', 'discussion'])
                ->eagerLoad(['fromUser.groups', 'toUser.groups', 'discussion.state']),
            Endpoint\Create::make()
                ->authenticated()
                ->can('huseyinfiliz-traderfeedback.give')
                ->before(fn (Context $context) => $this->guard->assertEligible($context->getActor()))
                ->defaultInclude(['fromUser', 'toUser', 'discussion'])
                ->eagerLoad(['toUser.groups', 'discussion.state']),
            Endpoint\Update::make()
                ->authenticated()
                ->can('edit')
                ->defaultInclude(['fromUser', 'toUser', 'discussion'])
                ->eagerLoad(['fromUser.groups', 'toUser.groups', 'discussion.state']),
            Endpoint\Delete::make()
                ->authenticated()
                ->can('delete'),
            Endpoint\Endpoint::make('approve')
                ->route('POST', '/{id}/approve')
                ->authenticated()
                ->visible(fn (Feedback $feedback, Context $context): bool => $context->getActor()->can('huseyinfiliz-traderfeedback.moderate'))
                ->defaultInclude(['fromUser', 'toUser', 'discussion'])
                ->action(fn (Context $context): Feedback => $this->approve($context)),
            Endpoint\Endpoint::make('reject')
                ->route('POST', '/{id}/reject')
                ->authenticated()
                ->visible(fn (Feedback $feedback, Context $context): bool => $context->getActor()->can('huseyinfiliz-traderfeedback.moderate'))
                ->action(function (Context $context): null {
                    $this->reject($context);

                    return null;
                })
                ->response(fn (): EmptyResponse => new EmptyResponse(204)),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('type')
                ->requiredOnCreate()
                ->rule('filled', fn (Context $context): bool => $context->updating())
                ->writable()
                ->in([Feedback::TYPE_POSITIVE, Feedback::TYPE_NEUTRAL, Feedback::TYPE_NEGATIVE])
                ->validationMessages([
                    'type.in' => $this->translator->trans('huseyinfiliz-traderfeedback.api.validation.invalid_type'),
                ]),
            Schema\Str::make('role')
                ->requiredOnCreate()
                ->rule('filled', fn (Context $context): bool => $context->updating())
                ->writable()
                ->in([Feedback::ROLE_BUYER, Feedback::ROLE_SELLER, Feedback::ROLE_TRADER])
                ->validationMessages([
                    'role.in' => $this->translator->trans('huseyinfiliz-traderfeedback.api.validation.invalid_role'),
                ]),
            Schema\Str::make('comment')
                ->requiredOnCreate()
                ->rule('filled', fn (Context $context): bool => $context->updating())
                ->writable()
                ->deserialize(fn (mixed $value): mixed => is_string($value) ? trim(strip_tags($value)) : $value)
                ->rule(fn (): string => 'min:'.max(1, (int) $this->settings->get('huseyinfiliz.traderfeedback.minLength', 10)))
                ->rule(function (): string {
                    $minLength = max(1, (int) $this->settings->get('huseyinfiliz.traderfeedback.minLength', 10));
                    $maxLength = max($minLength, (int) $this->settings->get('huseyinfiliz.traderfeedback.maxLength', 1000));

                    return 'max:'.$maxLength;
                }),
            Schema\Boolean::make('isApproved')
                ->property('is_approved'),
            Schema\DateTime::make('createdAt')
                ->property('created_at'),
            Schema\DateTime::make('updatedAt')
                ->property('updated_at'),
            Schema\Integer::make('fromUserId')
                ->property('from_user_id'),
            Schema\Integer::make('toUserId')
                ->property('to_user_id')
                ->requiredOnCreate()
                ->writableOnCreate()
                ->rule('exists:users,id')
                ->validationMessages([
                    'toUserId.required' => $this->translator->trans('huseyinfiliz-traderfeedback.api.validation.user_required'),
                    'toUserId.exists'   => $this->translator->trans('huseyinfiliz-traderfeedback.api.validation.user_not_found'),
                ]),
            Schema\Integer::make('approvedById')
                ->property('approved_by_id')
                ->nullable(),
            Schema\Attribute::make('discussionId')
                ->property('discussion_id')
                ->nullable()
                ->writableOnCreate()
                ->deserialize(fn (mixed $value): ?int => $this->guard->discussionId($value))
                ->get(fn (Feedback $feedback): ?int => $feedback->relationLoaded('discussion') && $feedback->discussion ? (int) $feedback->discussion_id : null),
            Schema\Boolean::make('discussionExists')
                ->get(fn (Feedback $feedback): bool => $feedback->relationLoaded('discussion') && $feedback->discussion !== null),
            Schema\Boolean::make('canViewDiscussion')
                // DiscussionResource scopes the eager-loaded relation to the actor, including private and hidden discussions.
                ->get(fn (Feedback $feedback, Context $context): bool => $context->getActor()->can('viewForum')
                    && $feedback->relationLoaded('discussion')
                    && $feedback->discussion !== null),
            Schema\Boolean::make('canEdit')
                ->get(fn (Feedback $feedback, Context $context): bool => $context->getActor()->can('edit', $feedback)),
            Schema\Boolean::make('canDelete')
                ->get(fn (Feedback $feedback, Context $context): bool => $context->getActor()->can('delete', $feedback)),
            Schema\Boolean::make('canReport')
                ->get(fn (Feedback $feedback, Context $context): bool => $context->getActor()->can('report', $feedback)),
            Schema\Boolean::make('canModerate')
                ->get(fn (Feedback $feedback, Context $context): bool => $context->getActor()->hasPermission('huseyinfiliz-traderfeedback.moderate')),
            Schema\Relationship\ToOne::make('fromUser')
                ->type('users')
                ->includable(),
            Schema\Relationship\ToOne::make('toUser')
                ->type('users')
                ->includable(),
            Schema\Relationship\ToOne::make('discussion')
                ->type('discussions')
                ->includable(),
            Schema\Relationship\ToOne::make('approvedBy')
                ->type('users')
                ->includable(),
        ];
    }

    public function sorts(): array
    {
        return [
            SortColumn::make('createdAt')
                ->column('created_at'),
        ];
    }

    public function create(object $model, OriginalContext $context): object
    {
        /** @var Feedback $model */
        $actor = $context->getActor();
        $discussionId = $model->discussion_id ? (int) $model->discussion_id : null;

        $this->guard->assertType((string) $model->type);
        $this->guard->assertDiscussion($actor, $discussionId);

        return $this->db->transaction(function () use ($actor, $model, $discussionId): Feedback {
            // Serialize submissions by actor, including the first submission with no existing feedback row.
            User::whereKey($actor->id)->select('id')->lockForUpdate()->firstOrFail();
            $this->guard->assertCanCreate($actor, (int) $model->to_user_id, $discussionId);

            $model->from_user_id = $actor->id;
            $model->is_approved = !(bool) $this->settings->get('huseyinfiliz.traderfeedback.requireApproval', false);
            $model->save();
            $model->setRelation('fromUser', $actor);

            return $model;
        }, 3);
    }

    public function created(object $model, OriginalContext $context): ?object
    {
        /** @var Feedback $model */
        $this->events->dispatch(new FeedbackCreated($model, $context->getActor()));

        return $model;
    }

    public function update(object $model, OriginalContext $context): object
    {
        /** @var Feedback $model */
        $actor = $context->getActor();
        $dirty = Arr::only($model->getDirty(), ['type', 'comment', 'role']);

        if (isset($dirty['type'])) {
            $this->guard->assertType((string) $dirty['type']);
        }

        $this->db->transaction(function () use ($model, $actor, $dirty): void {
            $locked = Feedback::whereKey($model->id)->lockForUpdate()->firstOrFail();
            $model->setRawAttributes($locked->getAttributes(), true);
            $model->fill($dirty);

            if ($model->isDirty(['type', 'comment', 'role'])) {
                if (!$actor->hasPermission('huseyinfiliz-traderfeedback.moderate')
                    && (bool) $this->settings->get('huseyinfiliz.traderfeedback.requireApproval', false)) {
                    $model->is_approved = false;
                    $model->approved_by_id = null;
                }

                $model->save();
            }
        }, 3);

        return $model;
    }

    public function updated(object $model, OriginalContext $context): ?object
    {
        /** @var Feedback $model */
        if ($model->wasChanged()) {
            $this->events->dispatch(new FeedbackUpdated($model, $context->getActor()));
        }

        return $model;
    }

    public function delete(object $model, OriginalContext $context): void
    {
        /** @var Feedback $model */
        $toUserId = (int) $model->to_user_id;
        $isApproved = (bool) $model->is_approved;

        $model->delete();

        $this->events->dispatch(new FeedbackDeleted($model, $context->getActor()));

        if ($isApproved) {
            $this->stats->updateUserStats($toUserId);
        }
    }

    protected function approve(Context $context): Feedback
    {
        $actor = $context->getActor();
        /** @var Feedback $feedback */
        $feedback = $context->model;
        $feedback->loadMissing(['fromUser', 'toUser']);

        $wasApproved = (bool) $feedback->is_approved;

        $feedback->is_approved = true;
        $feedback->approved_by_id = $actor->id;
        $feedback->save();

        $this->stats->updateUserStats((int) $feedback->to_user_id);

        if (!$wasApproved) {
            $toUserSlug = $this->slugs->forUser($feedback->toUser);

            try {
                if ($feedback->fromUser) {
                    $this->notifications->sync(
                        new FeedbackApprovedBlueprint($feedback, $toUserSlug),
                        [$feedback->fromUser]
                    );
                }

                if ($feedback->toUser) {
                    $this->notifications->sync(
                        new NewFeedbackBlueprint($feedback, $toUserSlug),
                        [$feedback->toUser]
                    );
                }

                $this->notifications->sync(
                    new FeedbackNeedsApprovalBlueprint($feedback, $toUserSlug),
                    []
                );
            } catch (\Throwable $e) {
                $this->log->error('Failed to send approval notifications', [
                    'feedback_id' => $feedback->id,
                    'error'       => $e->getMessage(),
                ]);
            }

            $this->events->dispatch(new FeedbackApproved($feedback, $actor));
        }

        $feedback->load([
            'fromUser.groups',
            'toUser.groups',
            'discussion' => fn ($query) => $query->whereVisibleTo($actor)->with('state'),
        ]);

        return $feedback;
    }

    protected function reject(Context $context): void
    {
        $actor = $context->getActor();
        /** @var Feedback $feedback */
        $feedback = $context->model;
        $feedback->loadMissing(['fromUser', 'toUser']);

        $toUserSlug = $this->slugs->forUser($feedback->toUser);

        if ($feedback->fromUser) {
            try {
                $this->notifications->sync(
                    new FeedbackRejectedBlueprint($feedback, $toUserSlug),
                    [$feedback->fromUser]
                );
            } catch (\Throwable $e) {
                $this->log->error('Failed to send rejection notification', [
                    'feedback_id' => $feedback->id,
                    'error'       => $e->getMessage(),
                ]);
            }
        }

        try {
            $this->notifications->sync(
                new FeedbackNeedsApprovalBlueprint($feedback, $toUserSlug),
                []
            );
        } catch (\Throwable) {
            // Ignore notification cleanup errors when rejecting pending feedback.
        }

        $feedback->is_approved = false;
        $feedback->delete();

        $this->stats->updateUserStats((int) $feedback->to_user_id);

        $this->events->dispatch(new FeedbackRejected($feedback, $actor));
    }
}
