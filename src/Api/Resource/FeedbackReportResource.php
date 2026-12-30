<?php

namespace HuseyinFiliz\TraderFeedback\Api\Resource;

use Carbon\Carbon;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Notification\NotificationSyncer;
use Flarum\User\User;
use HuseyinFiliz\TraderFeedback\Events\FeedbackDeleted;
use HuseyinFiliz\TraderFeedback\Events\ReportDismissed;
use HuseyinFiliz\TraderFeedback\Models\Feedback;
use HuseyinFiliz\TraderFeedback\Models\FeedbackReport;
use HuseyinFiliz\TraderFeedback\Notifications\FeedbackReportedBlueprint;
use HuseyinFiliz\TraderFeedback\Services\ModeratorNotificationSyncer;
use HuseyinFiliz\TraderFeedback\Services\StatsService;
use HuseyinFiliz\TraderFeedback\Services\UserSlugResolver;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Laminas\Diactoros\Response\EmptyResponse;
use Tobyz\JsonApiServer\Context as OriginalContext;

/**
 * @extends AbstractDatabaseResource<FeedbackReport>
 */
class FeedbackReportResource extends AbstractDatabaseResource
{
    public function __construct(
        protected TranslatorInterface $translator,
        protected ModeratorNotificationSyncer $moderatorNotifications,
        protected NotificationSyncer $notifications,
        protected StatsService $stats,
        protected UserSlugResolver $slugs,
        protected ConnectionInterface $db
    ) {
    }

    public function type(): string
    {
        return 'feedback-reports';
    }

    public function model(): string
    {
        return FeedbackReport::class;
    }

    public function scope(Builder $query, OriginalContext $context): void
    {
        $actor = $context->getActor();

        if (!$actor->hasPermission('huseyinfiliz-traderfeedback.moderate')) {
            $query->whereRaw('0 = 1');
        }
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->authenticated()
                ->visible(fn (Context $context): bool => $context->getActor()->can('huseyinfiliz-traderfeedback.moderate'))
                ->paginate(defaultLimit: 50, maxLimit: 100)
                ->defaultSort('-createdAt')
                ->defaultInclude(['reporter', 'feedback', 'feedback.fromUser', 'feedback.toUser'])
                ->eagerLoad(['reporter.groups', 'feedback.fromUser.groups', 'feedback.toUser.groups']),
            Endpoint\Show::make()
                ->authenticated()
                ->visible(fn (FeedbackReport $report, Context $context): bool => $context->getActor()->can('huseyinfiliz-traderfeedback.moderate'))
                ->defaultInclude(['reporter', 'feedback', 'feedback.fromUser', 'feedback.toUser']),
            Endpoint\Create::make()
                ->authenticated()
                ->defaultInclude(['reporter', 'feedback']),
            Endpoint\Endpoint::make('dismiss')
                ->route('POST', '/{id}/dismiss')
                ->authenticated()
                ->visible(fn (FeedbackReport $report, Context $context): bool => $context->getActor()->can('huseyinfiliz-traderfeedback.moderate'))
                ->defaultInclude(['reporter', 'feedback', 'feedback.fromUser', 'feedback.toUser'])
                ->action(fn (Context $context): FeedbackReport => $this->dismiss($context)),
            Endpoint\Endpoint::make('reject')
                ->route('POST', '/{id}/reject')
                ->authenticated()
                ->visible(fn (FeedbackReport $report, Context $context): bool => $context->getActor()->can('huseyinfiliz-traderfeedback.moderate'))
                ->action(function (Context $context): null {
                    $this->reject($context);

                    return null;
                })
                ->response(fn (): EmptyResponse => new EmptyResponse(204)),
        ];
    }

    public function fields(): array
    {
        $invalidReason = $this->translator->trans('huseyinfiliz-traderfeedback.api.validation.invalid_report_reason');

        return [
            Schema\Integer::make('feedbackId')
                ->property('feedback_id')
                ->requiredOnCreate()
                ->writableOnCreate(),
            Schema\Str::make('reason')
                ->requiredOnCreate()
                ->writableOnCreate()
                ->deserialize(fn (mixed $value): mixed => is_string($value) ? trim(strip_tags($value)) : $value)
                ->rule('min:1')
                ->rule('max:1000')
                ->validationMessages([
                    'reason.required' => $invalidReason,
                    'reason.min'      => $invalidReason,
                    'reason.max'      => $invalidReason,
                ]),
            Schema\Boolean::make('resolved'),
            Schema\DateTime::make('createdAt')
                ->property('created_at'),
            Schema\DateTime::make('updatedAt')
                ->property('updated_at'),
            Schema\Relationship\ToOne::make('reporter')
                ->type('users')
                ->includable(),
            Schema\Relationship\ToOne::make('feedback')
                ->type('trader-feedbacks')
                ->includable(),
            Schema\Relationship\ToOne::make('resolvedBy')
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
        /** @var FeedbackReport $model */
        $actor = $context->getActor();
        $feedback = Feedback::findOrFail($model->feedback_id);

        $actor->assertCan('view', $feedback);
        $actor->assertCan('report', $feedback);

        $sanitizedReason = (string) $model->reason;
        if ($sanitizedReason === '' || mb_strlen($sanitizedReason) > 1000) {
            throw new ValidationException([
                'reason' => $this->translator->trans('huseyinfiliz-traderfeedback.api.validation.invalid_report_reason'),
            ]);
        }

        $report = $this->db->transaction(function () use ($actor, $feedback, $model, $sanitizedReason): FeedbackReport {
            User::whereKey($actor->id)->select('id')->lockForUpdate()->firstOrFail();

            // Reports are unique per user and feedback, including resolved reports.
            if (FeedbackReport::where('feedback_id', $feedback->id)->where('user_id', $actor->id)->exists()) {
                throw new ValidationException([
                    'feedback' => $this->translator->trans('huseyinfiliz-traderfeedback.api.validation.already_reported'),
                ]);
            }

            if (FeedbackReport::where('user_id', $actor->id)->where('created_at', '>', Carbon::now()->subMinute())->exists()) {
                throw new ValidationException([
                    'rate_limit' => $this->translator->trans('huseyinfiliz-traderfeedback.api.validation.rate_limit_report', ['seconds' => 60]),
                ]);
            }

            $model->user_id = $actor->id;
            $model->feedback_id = $feedback->id;
            $model->reason = $sanitizedReason;
            $model->resolved = false;
            $model->save();

            return $model;
        }, 3);

        $report->load(['reporter', 'feedback.fromUser', 'feedback.toUser']);

        $toUserSlug = $this->slugs->forUser($report->feedback?->toUser);
        $this->moderatorNotifications->syncModerators(
            new FeedbackReportedBlueprint($report, $toUserSlug),
            $actor->id
        );

        return $report;
    }

    protected function dismiss(Context $context): FeedbackReport
    {
        $actor = $context->getActor();
        /** @var FeedbackReport $report */
        $report = $context->model;

        $report->resolved = true;
        $report->resolved_by_id = $actor->id;
        $report->updated_at = Carbon::now();
        $report->save();

        $report->loadMissing(['reporter', 'feedback.fromUser', 'feedback.toUser']);
        $toUserSlug = $this->slugs->forUser($report->feedback?->toUser);

        try {
            $this->notifications->sync(new FeedbackReportedBlueprint($report, $toUserSlug), []);
        } catch (\Throwable) {
            // Ignore notification cleanup errors when dismissing reports.
        }

        $this->events->dispatch(new ReportDismissed($report, $actor));

        return $report;
    }

    protected function reject(Context $context): void
    {
        $actor = $context->getActor();
        /** @var FeedbackReport $report */
        $report = $context->model;
        $report->loadMissing(['reporter', 'feedback.fromUser', 'feedback.toUser']);
        $feedback = $report->feedback;

        $report->resolved = true;
        $report->resolved_by_id = $actor->id;
        $report->updated_at = Carbon::now();
        $report->save();

        $toUserSlug = $this->slugs->forUser($feedback?->toUser);

        try {
            $this->notifications->sync(new FeedbackReportedBlueprint($report, $toUserSlug), []);
        } catch (\Throwable) {
            // Ignore notification cleanup errors when removing reported feedback.
        }

        if ($feedback) {
            $toUserId = (int) $feedback->to_user_id;

            $this->events->dispatch(new FeedbackDeleted($feedback, $actor));

            $feedback->delete();

            $this->stats->updateUserStats($toUserId);
        }
    }
}
