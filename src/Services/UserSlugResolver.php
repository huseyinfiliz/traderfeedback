<?php

namespace HuseyinFiliz\TraderFeedback\Services;

use Flarum\Http\SlugManager;
use Flarum\User\User;

class UserSlugResolver
{
    public function __construct(protected SlugManager $slugManager)
    {
    }

    public function forUser(?User $user): ?string
    {
        if (!$user) {
            return null;
        }

        try {
            return $this->slugManager->forResource(User::class)->toSlug($user) ?: ($user->username ?: (string) $user->id);
        } catch (\Throwable) {
            return $user->username ?: (string) $user->id;
        }
    }
}
