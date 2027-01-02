<?php

namespace HuseyinFiliz\TraderFeedback\Api;

use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\User\User;

class UserResourceFields
{
    public function __invoke(): array
    {
        return [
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
        ];
    }
}
