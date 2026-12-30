<?php

namespace HuseyinFiliz\TraderFeedback\Api\Resource;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use HuseyinFiliz\TraderFeedback\Models\Feedback;
use HuseyinFiliz\TraderFeedback\Models\FeedbackReport;
use HuseyinFiliz\TraderFeedback\Models\TraderStats;
use HuseyinFiliz\TraderFeedback\Services\StatsService;
use Illuminate\Database\Eloquent\Builder;
use Laminas\Diactoros\Response\JsonResponse;
use Tobyz\JsonApiServer\Context as OriginalContext;

/**
 * @extends AbstractDatabaseResource<TraderStats>
 */
class TraderStatsResource extends AbstractDatabaseResource
{
    public function __construct(protected StatsService $stats)
    {
    }

    public function type(): string
    {
        return 'trader-stats';
    }

    public function model(): string
    {
        return TraderStats::class;
    }

    public function scope(Builder $query, OriginalContext $context): void
    {
        $query->whereVisibleTo($context->getActor());
    }

    public function getId(object $model, OriginalContext $context): string
    {
        return $model->exists ? (string) $model->getKey() : 'user-'.$model->user_id;
    }

    public function find(string $id, OriginalContext $context): ?object
    {
        /** @var Context $context */
        if ($context->endpoint instanceof Endpoint\Endpoint && $context->endpoint->name === 'forUser') {
            $context->getActor()->assertCan('viewForum');

            if (!ctype_digit($id)) {
                return null;
            }

            return $this->stats->forUser((int) $id);
        }

        return parent::find($id, $context);
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Endpoint::make('summary')
                ->route('GET', '/summary')
                ->authenticated()
                ->visible(fn (Context $context): bool => $context->getActor()->can('huseyinfiliz-traderfeedback.moderate'))
                ->action(fn (Context $context): array => $this->summary())
                ->response(fn (Context $context, array $data): JsonResponse => new JsonResponse($data)),
            Endpoint\Endpoint::make('forUser')
                ->route('GET', '/user/{id}')
                ->visible(fn (TraderStats $stats, Context $context): bool => $context->getActor()->can('viewForum'))
                ->action(fn (Context $context): TraderStats => $context->model),
            Endpoint\Index::make()
                ->paginate(),
            Endpoint\Show::make(),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Integer::make('positiveCount')
                ->property('positive_count'),
            Schema\Integer::make('negativeCount')
                ->property('negative_count'),
            Schema\Integer::make('neutralCount')
                ->property('neutral_count'),
            Schema\Number::make('score'),
            Schema\DateTime::make('lastUpdated')
                ->property('last_updated'),
            Schema\Relationship\ToOne::make('user')
                ->type('users')
                ->includable(),
        ];
    }

    /**
     * Build the moderator summary payload without exposing per-user records.
     */
    protected function summary(): array
    {
        $counts = Feedback::where('is_approved', true)
            ->selectRaw('type, count(*) as count')
            ->groupBy('type')
            ->pluck('count', 'type');

        $positive = (int) ($counts['positive'] ?? 0);
        $neutral = (int) ($counts['neutral'] ?? 0);
        $negative = (int) ($counts['negative'] ?? 0);
        $total = $positive + $neutral + $negative;

        $pendingFeedbacks = Feedback::where('is_approved', false)->count();
        $pendingReports = FeedbackReport::where('resolved', false)->count();

        return [
            'data' => [
                'type'       => 'trader-stats-summary',
                'id'         => 'summary',
                'attributes' => [
                    'total'            => $total,
                    'positive'         => $positive,
                    'neutral'          => $neutral,
                    'negative'         => $negative,
                    'pendingFeedbacks' => $pendingFeedbacks,
                    'pendingReports'   => $pendingReports,
                ],
            ],
        ];
    }
}
