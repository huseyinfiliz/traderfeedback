<?php

namespace HuseyinFiliz\TraderFeedback\Api;

use Flarum\Api\Endpoint\Endpoint;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Settings\SettingsRepositoryInterface;
use Tobyz\JsonApiServer\Resource\Resource;

class AddPostBadgeStatsInclude
{
    public function __construct(protected SettingsRepositoryInterface $settings)
    {
    }

    public function __invoke(Endpoint $endpoint, Resource $resource): Endpoint
    {
        if (!(bool) $this->settings->get('huseyinfiliz.traderfeedback.showBadgeInPosts', true)) {
            return $endpoint;
        }

        $relations = $resource instanceof DiscussionResource
            ? ['user.traderStats', 'firstPost.user.traderStats']
            : ['user.traderStats'];

        return $endpoint
            ->addDefaultInclude($relations)
            ->eagerLoad($relations);
    }
}
