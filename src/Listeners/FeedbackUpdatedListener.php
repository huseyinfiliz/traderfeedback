<?php

namespace HuseyinFiliz\TraderFeedback\Listeners;

use Flarum\Notification\Notification;
use Flarum\Notification\NotificationSyncer;
use HuseyinFiliz\TraderFeedback\Events\FeedbackUpdated;
use HuseyinFiliz\TraderFeedback\Notifications\FeedbackApprovedBlueprint;
use HuseyinFiliz\TraderFeedback\Notifications\FeedbackNeedsApprovalBlueprint;
use HuseyinFiliz\TraderFeedback\Services\ModeratorNotificationSyncer;
use HuseyinFiliz\TraderFeedback\Services\StatsService;
use HuseyinFiliz\TraderFeedback\Services\UserSlugResolver;

class FeedbackUpdatedListener
{
    public function __construct(
        protected NotificationSyncer $notifications,
        protected StatsService $stats,
        protected ModeratorNotificationSyncer $moderatorNotifications,
        protected UserSlugResolver $slugs
    ) {
    }

    public function handle(FeedbackUpdated $event)
    {
        $feedback = $event->feedback;
        $actor = $event->actor;

        $this->stats->updateUserStats($feedback->to_user_id);

        $feedback->loadMissing(['fromUser', 'toUser']);
        $toUserSlug = $this->slugs->forUser($feedback->toUser);

        if (!$feedback->is_approved) {
            // Blueprint matching includes data, which has changed along with the feedback.
            $query = Notification::whereSubject($feedback)
                ->whereIn('type', ['newFeedback', 'feedbackApproved', 'feedbackNeedsApproval']);

            $userIds = (clone $query)
                ->where('is_deleted', false)
                ->pluck('user_id')
                ->all();

            $query->update(['is_deleted' => true]);

            if ($userIds) {
                Notification::forgetCachedCounts($userIds);
            }

            $this->moderatorNotifications->syncModerators(new FeedbackNeedsApprovalBlueprint($feedback, $toUserSlug), $actor->id);

            return;
        }

        if ($feedback->fromUser && $feedback->fromUser->id !== $actor->id) {
            $this->notifications->sync(
                new FeedbackApprovedBlueprint($feedback, $toUserSlug),
                [$feedback->fromUser]
            );
        }
    }
}
