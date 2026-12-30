<?php

namespace HuseyinFiliz\TraderFeedback;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource;
use Flarum\Api\Schema;
use Flarum\Api\Serializer as ApiSerializer;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Post\Post;
use Flarum\Search\Database\DatabaseSearchDriver;
use Flarum\User\User;
use HuseyinFiliz\TraderFeedback\Access\FeedbackPolicy;
use HuseyinFiliz\TraderFeedback\Access\ScopeForumVisibility;
use HuseyinFiliz\TraderFeedback\Api\Resource\FeedbackReportResource;
use HuseyinFiliz\TraderFeedback\Api\Resource\FeedbackResource;
use HuseyinFiliz\TraderFeedback\Api\Resource\TraderStatsResource;
use HuseyinFiliz\TraderFeedback\Events\FeedbackCreated;
use HuseyinFiliz\TraderFeedback\Events\FeedbackUpdated;
use HuseyinFiliz\TraderFeedback\Listeners\AddUserPreferencesListener;
use HuseyinFiliz\TraderFeedback\Listeners\FeedbackCreatedListener;
use HuseyinFiliz\TraderFeedback\Listeners\FeedbackUpdatedListener;
use HuseyinFiliz\TraderFeedback\Listeners\UserDeletedListener;
use HuseyinFiliz\TraderFeedback\Listeners\UserDeletingListener;
use HuseyinFiliz\TraderFeedback\Models\Feedback;
use HuseyinFiliz\TraderFeedback\Models\FeedbackReport;
use HuseyinFiliz\TraderFeedback\Models\TraderStats;
use HuseyinFiliz\TraderFeedback\Notifications\FeedbackApprovedBlueprint;
use HuseyinFiliz\TraderFeedback\Notifications\FeedbackNeedsApprovalBlueprint;
use HuseyinFiliz\TraderFeedback\Notifications\FeedbackRejectedBlueprint;
use HuseyinFiliz\TraderFeedback\Notifications\FeedbackReportedBlueprint;
use HuseyinFiliz\TraderFeedback\Notifications\NewFeedbackBlueprint;
use HuseyinFiliz\TraderFeedback\Search\FeedbackReportSearcher;
use HuseyinFiliz\TraderFeedback\Search\FeedbackSearcher;
use HuseyinFiliz\TraderFeedback\Search\Filter\FeedbackReportUserFilter;
use HuseyinFiliz\TraderFeedback\Search\Filter\FeedbackStatusFilter;
use HuseyinFiliz\TraderFeedback\Search\Filter\FeedbackTypeFilter;
use HuseyinFiliz\TraderFeedback\Search\Filter\FeedbackUserFilter;
use Illuminate\Support\Arr;

return [
    // Register assets and routes for the forum frontend
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/resources/less/forum.less')
        ->route('/u/{username}/feedbacks', 'user.feedbacks'),

    // Register assets for the admin frontend
    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/resources/less/admin.less'),

    // Register locales
    new Extend\Locales(__DIR__.'/resources/locale'),

    // Settings defaults and forum serialization (declared before Conditional extenders)
    (new Extend\Settings())
        ->default('huseyinfiliz.traderfeedback.requireApproval', false)
        ->default('huseyinfiliz.traderfeedback.allowNegative', true)
        ->default('huseyinfiliz.traderfeedback.requireDiscussion', false)
        ->default('huseyinfiliz.traderfeedback.onePerDiscussion', false)
        ->default('huseyinfiliz.traderfeedback.minLength', 10)
        ->default('huseyinfiliz.traderfeedback.maxLength', 1000)
        ->default('huseyinfiliz.traderfeedback.minDays', 0)
        ->default('huseyinfiliz.traderfeedback.minPosts', 0)

        // Post/Discussion feedback action defaults
        ->default('huseyinfiliz.traderfeedback.showFeedbackInPostMenu', false)
        ->default('huseyinfiliz.traderfeedback.showFeedbackBelowReply', false)
        ->default('huseyinfiliz.traderfeedback.showFeedbackInPostFooter', false)
        ->default('huseyinfiliz.traderfeedback.footerOnlyFirstPost', false)
        ->default('huseyinfiliz.traderfeedback.feedbackActionTagFilter', '[]')
        ->default('huseyinfiliz.traderfeedback.feedbackOnlyWhenLocked', false)

        ->default('huseyinfiliz.traderfeedback.showBadgeInPosts', true)

        // Badge display settings
        ->default('huseyinfiliz.traderfeedback.badgeCustomPrefix', '')
        ->default('huseyinfiliz.traderfeedback.badgeFormat', 'percentage')
        ->default('huseyinfiliz.traderfeedback.badgeCustomFormat', '{total} ({score}%) - {positive}P / {neutral}N / {negative}N')
        ->default('huseyinfiliz.traderfeedback.badgeTagFilter', '[]')
        ->default('huseyinfiliz.traderfeedback.badgeOnlyFirstPost', false)

        // Serialize to forum
        ->serializeToForum('huseyinfiliz.traderfeedback.requireApproval', 'huseyinfiliz.traderfeedback.requireApproval', 'boolval')
        ->serializeToForum('huseyinfiliz.traderfeedback.allowNegative', 'huseyinfiliz.traderfeedback.allowNegative', 'boolval')
        ->serializeToForum('huseyinfiliz.traderfeedback.requireDiscussion', 'huseyinfiliz.traderfeedback.requireDiscussion', 'boolval')
        ->serializeToForum('huseyinfiliz.traderfeedback.onePerDiscussion', 'huseyinfiliz.traderfeedback.onePerDiscussion', 'boolval')
        ->serializeToForum('huseyinfiliz.traderfeedback.minLength', 'huseyinfiliz.traderfeedback.minLength', 'intval')
        ->serializeToForum('huseyinfiliz.traderfeedback.maxLength', 'huseyinfiliz.traderfeedback.maxLength', 'intval')

        // Post/Discussion feedback action serialization
        ->serializeToForum('huseyinfiliz.traderfeedback.showFeedbackInPostMenu', 'huseyinfiliz.traderfeedback.showFeedbackInPostMenu', 'boolval')
        ->serializeToForum('huseyinfiliz.traderfeedback.showFeedbackBelowReply', 'huseyinfiliz.traderfeedback.showFeedbackBelowReply', 'boolval')
        ->serializeToForum('huseyinfiliz.traderfeedback.showFeedbackInPostFooter', 'huseyinfiliz.traderfeedback.showFeedbackInPostFooter', 'boolval')
        ->serializeToForum('huseyinfiliz.traderfeedback.footerOnlyFirstPost', 'huseyinfiliz.traderfeedback.footerOnlyFirstPost', 'boolval')
        ->serializeToForum('huseyinfiliz.traderfeedback.feedbackActionTagFilter', 'huseyinfiliz.traderfeedback.feedbackActionTagFilter')
        ->serializeToForum('huseyinfiliz.traderfeedback.feedbackOnlyWhenLocked', 'huseyinfiliz.traderfeedback.feedbackOnlyWhenLocked', 'boolval')

        ->serializeToForum('huseyinfiliz.traderfeedback.showBadgeInPosts', 'huseyinfiliz.traderfeedback.showBadgeInPosts', 'boolval')

        // Badge display serialization
        ->serializeToForum('huseyinfiliz.traderfeedback.badgeCustomPrefix', 'huseyinfiliz.traderfeedback.badgeCustomPrefix')
        ->serializeToForum('huseyinfiliz.traderfeedback.badgeFormat', 'huseyinfiliz.traderfeedback.badgeFormat')
        ->serializeToForum('huseyinfiliz.traderfeedback.badgeCustomFormat', 'huseyinfiliz.traderfeedback.badgeCustomFormat')
        ->serializeToForum('huseyinfiliz.traderfeedback.badgeTagFilter', 'huseyinfiliz.traderfeedback.badgeTagFilter')
        ->serializeToForum('huseyinfiliz.traderfeedback.badgeOnlyFirstPost', 'huseyinfiliz.traderfeedback.badgeOnlyFirstPost', 'boolval'),

    // Extend the User model with relationships
    (new Extend\Model(User::class))
        ->hasMany('feedbacksReceived', Feedback::class, 'to_user_id')
        ->hasMany('feedbacksGiven', Feedback::class, 'from_user_id')
        ->hasMany('pendingFeedbacksReceived', Feedback::class, 'to_user_id')
        ->relationship('feedbackReportsReceived', fn (User $user) => $user->hasManyThrough(
            FeedbackReport::class,
            Feedback::class,
            'to_user_id',
            'feedback_id'
        ))
        ->hasOne('traderStats', TraderStats::class, 'user_id'),

    // Extend the Feedback model with relationships
    (new Extend\Model(Feedback::class))
        ->belongsTo('fromUser', User::class, 'from_user_id')
        ->belongsTo('toUser', User::class, 'to_user_id')
        ->belongsTo('approvedBy', User::class, 'approved_by_id')
        ->belongsTo('discussion', Discussion::class, 'discussion_id'),

    // Register official JSON:API Resources
    new Extend\ApiResource(FeedbackResource::class),
    new Extend\ApiResource(TraderStatsResource::class),
    new Extend\ApiResource(FeedbackReportResource::class),

    // Register Database searchers and filters for JSON:API Resources
    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addSearcher(Feedback::class, FeedbackSearcher::class)
        ->addFilter(FeedbackSearcher::class, FeedbackUserFilter::class)
        ->addFilter(FeedbackSearcher::class, FeedbackTypeFilter::class)
        ->addFilter(FeedbackSearcher::class, FeedbackStatusFilter::class)
        ->addSearcher(FeedbackReport::class, FeedbackReportSearcher::class)
        ->addFilter(FeedbackReportSearcher::class, FeedbackReportUserFilter::class),

    (new Extend\ModelVisibility(Feedback::class))
        ->scope(ScopeForumVisibility::class),

    (new Extend\ModelVisibility(TraderStats::class))
        ->scope(ScopeForumVisibility::class),

    // Extend UserResource in Flarum 2
    (new Extend\ApiResource(Resource\UserResource::class))
        ->fields(fn () => [
            Schema\Relationship\ToOne::make('traderStats')
                ->type('trader-stats')
                ->includable(),
            Schema\Relationship\ToMany::make('feedbacksReceived')
                ->type('trader-feedbacks')
                ->includable(),
            Schema\Relationship\ToMany::make('feedbacksGiven')
                ->type('trader-feedbacks')
                ->includable(),
            Schema\Boolean::make('canGiveFeedback')
                ->get(fn (User $user, Context $context) => (bool) (
                    $context->getActor()->id &&
                    $context->getActor()->hasPermission('huseyinfiliz-traderfeedback.give') &&
                    $context->getActor()->id !== $user->id
                )),
            Schema\Boolean::make('canReportFeedback')
                ->get(fn (User $user, Context $context) => (bool) $context->getActor()->hasPermission('huseyinfiliz-traderfeedback.report')),
            Schema\Boolean::make('canDeleteFeedback')
                ->get(fn (User $user, Context $context) => (bool) $context->getActor()->hasPermission('huseyinfiliz-traderfeedback.delete')),
            Schema\Boolean::make('canModerateFeedback')
                ->get(fn (User $user, Context $context) => (bool) $context->getActor()->hasPermission('huseyinfiliz-traderfeedback.moderate')),
            Schema\Integer::make('traderFeedbackCount')
                ->countRelation('feedbacksReceived', fn ($query) => $query->where('is_approved', true)),
            Schema\Integer::make('pendingFeedbackCount')
                ->visible(fn (User $user, Context $context) => $context->getActor()->hasPermission('huseyinfiliz-traderfeedback.moderate'))
                ->countRelation('pendingFeedbacksReceived', fn ($query) => $query->where('is_approved', false)),
            Schema\Integer::make('pendingReportCount')
                ->visible(fn (User $user, Context $context) => $context->getActor()->hasPermission('huseyinfiliz-traderfeedback.moderate'))
                ->countRelation('feedbackReportsReceived', fn ($query) => $query->where('resolved', false)),
        ])
        ->endpoint(Endpoint\Show::class, fn (Endpoint\Show $endpoint) => $endpoint->addDefaultInclude(['traderStats'])->eagerLoad(['traderStats']))
        ->endpoint(Endpoint\Index::class, fn (Endpoint\Index $endpoint) => $endpoint->addDefaultInclude(['traderStats'])->eagerLoad(['traderStats'])),

    // Add discussion participants endpoint to core DiscussionResource
    (new Extend\ApiResource(Resource\DiscussionResource::class))
        ->endpoints(fn () => [
            Endpoint\Endpoint::make('traderParticipants')
                ->route('GET', '/{id}/trader-participants')
                ->authenticated()
                ->visible(fn (Context $context): bool => $context->getActor()->can('huseyinfiliz-traderfeedback.give'))
                ->action(function (Context $context): array {
                    $actor = $context->getActor();
                    /** @var Discussion $discussion */
                    $discussion = $context->model;
                    $search = Arr::get($context->request->getQueryParams(), 'filter.q');

                    $posts = Post::whereVisibleTo($actor)
                        ->where('discussion_id', $discussion->id)
                        ->where('type', 'comment')
                        ->where('is_private', false)
                        ->select('user_id');

                    $query = User::whereVisibleTo($actor)
                        ->whereIn('users.id', $posts)
                        ->where('users.id', '!=', $actor->id)
                        ->with('groups');

                    if (is_string($search) && $search !== '') {
                        $query->where('users.username', 'like', '%'.$search.'%');
                    }

                    $participants = $query->limit(100)->get();

                    $serializer = new ApiSerializer($context);
                    $userResource = $context->resource('users');

                    foreach ($participants as $user) {
                        $serializer->addPrimary($userResource, $user, []);
                    }

                    [$data] = $serializer->serialize();

                    return ['data' => $data];
                }),
        ]),

    // Eager-load traderStats on posts and discussions only when post badges are enabled
    (new Extend\Conditional())
        ->whenSetting('huseyinfiliz.traderfeedback.showBadgeInPosts', true, fn () => [
            (new Extend\ApiResource(Resource\DiscussionResource::class))
                ->endpoint(Endpoint\Show::class, fn (Endpoint\Show $endpoint) => $endpoint
                    ->addDefaultInclude(['user.traderStats', 'firstPost.user.traderStats'])
                    ->eagerLoad(['user.traderStats', 'firstPost.user.traderStats'])),
            (new Extend\ApiResource(Resource\PostResource::class))
                ->endpoint(Endpoint\Index::class, fn (Endpoint\Index $endpoint) => $endpoint
                    ->addDefaultInclude(['user.traderStats'])
                    ->eagerLoad(['user.traderStats']))
                ->endpoint(Endpoint\Show::class, fn (Endpoint\Show $endpoint) => $endpoint
                    ->addDefaultInclude(['user.traderStats'])
                    ->eagerLoad(['user.traderStats'])),
        ]),

    // Register notification preferences
    (new Extend\User())
        ->registerPreference('notify_newFeedback_alert', 'boolval', true)
        ->registerPreference('notify_feedbackApproved_alert', 'boolval', true)
        ->registerPreference('notify_feedbackRejected_alert', 'boolval', true)
        ->registerPreference('notify_feedbackNeedsApproval_alert', 'boolval', true)
        ->registerPreference('notify_feedbackReported_alert', 'boolval', true),

    // Model policies
    (new Extend\Policy())
        ->modelPolicy(Feedback::class, FeedbackPolicy::class),

    // Notification type registration
    (new Extend\Notification())
        ->type(NewFeedbackBlueprint::class, ['alert'])
        ->type(FeedbackApprovedBlueprint::class, ['alert'])
        ->type(FeedbackRejectedBlueprint::class, ['alert'])
        ->type(FeedbackNeedsApprovalBlueprint::class, ['alert'])
        ->type(FeedbackReportedBlueprint::class, ['alert']),

    // Flarum Audit integration
    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-audit', fn () => [
            (new \Flarum\Audit\Extend\Audit())
                ->listen(
                    Events\FeedbackApproved::class,
                    'traderfeedback.approved',
                    fn (Events\FeedbackApproved $event) => [
                        'feedback_id' => $event->feedback->id,
                        'author'      => $event->feedback->fromUser->username ?? 'Unknown',
                        'recipient'   => $event->feedback->toUser->username ?? 'Unknown',
                        'user_id'     => $event->feedback->to_user_id,
                    ]
                )
                ->listen(
                    Events\FeedbackRejected::class,
                    'traderfeedback.rejected',
                    fn (Events\FeedbackRejected $event) => [
                        'feedback_id' => $event->feedback->id,
                        'author'      => $event->feedback->fromUser->username ?? 'Unknown',
                        'recipient'   => $event->feedback->toUser->username ?? 'Unknown',
                        'user_id'     => $event->feedback->to_user_id,
                    ]
                )
                ->listen(
                    Events\FeedbackDeleted::class,
                    'traderfeedback.deleted',
                    fn (Events\FeedbackDeleted $event) => [
                        'feedback_id' => $event->feedback->id,
                        'author'      => $event->feedback->fromUser->username ?? 'Unknown',
                        'recipient'   => $event->feedback->toUser->username ?? 'Unknown',
                        'user_id'     => $event->feedback->to_user_id,
                    ]
                )
                ->listen(
                    Events\ReportDismissed::class,
                    'traderfeedback.report_dismissed',
                    fn (Events\ReportDismissed $event) => [
                        'report_id'   => $event->report->id,
                        'feedback_id' => $event->report->feedback_id,
                        'recipient'   => $event->report->feedback->toUser->username ?? 'Unknown',
                        'user_id'     => $event->report->feedback?->to_user_id,
                    ]
                ),
        ]),

    // Event listeners
    (new Extend\Event())
        ->listen(\Flarum\User\Event\Saving::class, AddUserPreferencesListener::class)
        ->listen(\Flarum\User\Event\Deleted::class, UserDeletedListener::class)
        ->listen('eloquent.deleting: '.User::class, UserDeletingListener::class)
        ->listen(FeedbackCreated::class, FeedbackCreatedListener::class)
        ->listen(FeedbackUpdated::class, FeedbackUpdatedListener::class),
];
