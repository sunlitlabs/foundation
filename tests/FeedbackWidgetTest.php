<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Blade;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\RecentErrors;

class FeedbackWidgetTest extends FeedbackTestCase
{
    public function test_the_window_is_only_rendered_for_signed_in_people_and_when_feedback_is_on(): void
    {
        $this->assertSame('', trim(Blade::render('<x-foundation::feedback />')));

        $this->actingAs($this->person());
        $html = Blade::render('<x-foundation::feedback />');

        $this->assertStringContainsString('foundationFeedbackData', $html);
        $this->assertStringContainsString('open-feedback', $html);
        $this->assertStringContainsString('Report a problem', $html);
        $this->assertStringContainsString(route('foundation.feedback.store'), preg_replace('~\\\\+/~', '/', $html));
        $this->assertStringNotContainsString('fixed bottom-4', $html, 'no floating button unless asked for');

        config(['foundation.feedback.widget.floating' => true]);
        $this->assertStringContainsString('fixed bottom-4', Blade::render('<x-foundation::feedback />'));

        config(['foundation.feedback.enabled' => false]);
        app(Feedback::class)->flush();
        $this->assertSame('', trim(Blade::render('<x-foundation::feedback />')));
    }

    public function test_the_capture_script_is_included_once_however_many_times_the_window_is(): void
    {
        $this->actingAs($this->person());

        $html = Blade::render('<x-foundation::feedback /><x-foundation::feedback />');

        $this->assertSame(1, substr_count($html, 'window.foundationFeedback = {'));
    }

    public function test_the_menu_link_opens_the_window_or_falls_back_to_the_page(): void
    {
        $html = Blade::render('<x-foundation::feedback-link type="bug" class="x">Report</x-foundation::feedback-link>');

        $this->assertStringContainsString('href="'.route('foundation.feedback.index').'"', $html);
        $this->assertStringContainsString('open-feedback', $html);
        $this->assertStringContainsString('Report', $html);
    }

    public function test_the_screenshot_library_is_served_by_the_app_to_signed_in_people(): void
    {
        $this->get('/feedback/assets/html-to-image.js')->assertRedirect('/login');

        $response = $this->actingAs($this->person())->get('/feedback/assets/html-to-image.js')->assertOk();

        $this->assertStringContainsString('javascript', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('htmlToImage', $response->getContent());
    }

    public function test_recent_server_errors_are_remembered_per_session_and_attached_to_a_report(): void
    {
        $pat = $this->person();
        $this->actingAs($pat)->withSession(['x' => 1])->get('/feedback');

        $this->app['request']->setLaravelSession($this->app['session.store']);
        RecentErrors::remember(new \RuntimeException('Disk exploded for ann@example.test'));
        RecentErrors::remember(new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('ordinary'));

        $errors = RecentErrors::forSession();
        $this->assertCount(1, $errors);
        $this->assertSame('RuntimeException', $errors[0]['error']);
        $this->assertSame('Disk exploded for [email]', $errors[0]['message']);

        $ticket = $this->tickets()->open($pat, ['type' => 'bug', 'body' => 'It crashed']);
        $this->assertSame('RuntimeException', $ticket->context['server_errors'][0]['error']);
    }
}
