<?php

namespace HuseyinFiliz\TraderFeedback\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * @implements FilterInterface<DatabaseSearchState>
 */
class FeedbackReportUserFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'user';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $userId = $this->asInt($value);

        $state->getQuery()->whereHas('feedback', function ($query) use ($userId, $negate) {
            $query->where('to_user_id', $negate ? '!=' : '=', $userId);
        });
    }
}
