<?php

namespace HuseyinFiliz\TraderFeedback\Tests\Unit;

use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\unit\TestCase;
use HuseyinFiliz\TraderFeedback\Services\FeedbackGuard;

class DiscussionUrlTest extends TestCase
{
    private function guard(): FeedbackGuard
    {
        $settings = $this->createStub(SettingsRepositoryInterface::class);
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn (string $key) => $key);

        return new FeedbackGuard($settings, $translator);
    }

    public function test_extracts_id_from_flarum_discussion_url()
    {
        $guard = $this->guard();
        $urls = [
            'https://forum.example.com/d/123-some-discussion-title' => 123,
            'http://localhost/d/456'                                => 456,
            '/d/789-test'                                           => 789,
            'https://community.com/d/999/5'                         => 999,
        ];

        foreach ($urls as $url => $expectedId) {
            $this->assertSame($expectedId, $guard->discussionId($url), "Failed extracting ID from URL: {$url}");
        }
    }

    public function test_handles_numeric_and_empty_discussion_ids()
    {
        $guard = $this->guard();

        $this->assertSame(123, $guard->discussionId('123'));
        $this->assertSame(456, $guard->discussionId(456));
        $this->assertNull($guard->discussionId(null));
        $this->assertNull($guard->discussionId(''));
    }

    public function test_rejects_invalid_discussion_ids()
    {
        $guard = $this->guard();

        foreach (['0', 0, -5, 'not-a-discussion', 'https://example.com/u/admin'] as $invalid) {
            try {
                $guard->discussionId($invalid);
                $this->fail('Expected ValidationException for value: '.var_export($invalid, true));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
