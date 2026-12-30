<?php

namespace HuseyinFiliz\TraderFeedback\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;
use HuseyinFiliz\TraderFeedback\Models\Feedback;

/**
 * @implements FilterInterface<DatabaseSearchState>
 */
class FeedbackTypeFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'type';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $type = $this->asString($value);
        $allowed = [Feedback::TYPE_POSITIVE, Feedback::TYPE_NEUTRAL, Feedback::TYPE_NEGATIVE];

        if (!in_array($type, $allowed, true)) {
            return;
        }

        $state->getQuery()->where('type', $negate ? '!=' : '=', $type);
    }
}
