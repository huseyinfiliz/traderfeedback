<?php

namespace HuseyinFiliz\TraderFeedback\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * @implements FilterInterface<DatabaseSearchState>
 */
class FeedbackStatusFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'status';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $status = $this->asString($value);
        $wantsPending = ($status === 'pending' && !$negate) || ($status !== 'pending' && $negate);

        if ($wantsPending) {
            $state->getActor()->assertCan('huseyinfiliz-traderfeedback.moderate');
            $state->getQuery()->where('is_approved', false);

            return;
        }

        $state->getQuery()->where('is_approved', true);
    }
}
