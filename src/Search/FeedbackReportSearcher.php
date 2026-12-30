<?php

namespace HuseyinFiliz\TraderFeedback\Search;

use Flarum\Search\Database\AbstractSearcher;
use Flarum\User\User;
use HuseyinFiliz\TraderFeedback\Models\FeedbackReport;
use Illuminate\Database\Eloquent\Builder;

class FeedbackReportSearcher extends AbstractSearcher
{
    public function getQuery(User $actor): Builder
    {
        $actor->assertCan('huseyinfiliz-traderfeedback.moderate');

        return FeedbackReport::query()->where('resolved', false);
    }
}
