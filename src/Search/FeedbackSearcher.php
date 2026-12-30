<?php

namespace HuseyinFiliz\TraderFeedback\Search;

use Flarum\Search\Database\AbstractSearcher;
use Flarum\Search\SearchCriteria;
use Flarum\User\User;
use HuseyinFiliz\TraderFeedback\Models\Feedback;
use Illuminate\Database\Eloquent\Builder;

class FeedbackSearcher extends AbstractSearcher
{
    public function getQuery(User $actor): Builder
    {
        return Feedback::query()->whereVisibleTo($actor);
    }

    protected function prepareQuery(SearchCriteria $criteria, Builder $query, int $offset, ?int $limit): Builder
    {
        // Default to approved feedback unless the status filter is explicitly supplied.
        // Pending feedback belongs exclusively in the moderation queue, even for moderators.
        if (!array_key_exists('status', $criteria->filters) && !array_key_exists('-status', $criteria->filters)) {
            $query->where('is_approved', true);
        }

        return parent::prepareQuery($criteria, $query, $offset, $limit);
    }
}
