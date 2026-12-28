<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Blade;
use InvalidArgumentException;
use Sunlit\Foundation\Support\Concerns\SendsToasts;
use Sunlit\Foundation\Support\Toast;

class ToastTest extends TestCase
{
    public function test_a_toast_has_a_message_a_tone_and_an_optional_action(): void
    {
        $this->assertSame(['message' => 'Saved.', 'tone' => 'success', 'action' => null], Toast::make('Saved.'));
        $this->assertSame(['label' => 'View', 'url' => 'https://example.test/x'], Toast::make('Bought.', 'info', ['label' => 'View', 'url' => 'https://example.test/x'])['action']);
    }

    public function test_unknown_tones_and_half_actions_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Toast::make('Hm.', 'party');
    }

    public function test_an_action_needs_a_label_and_a_url(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Toast::make('Hm.', 'info', ['label' => 'View']);
    }

    public function test_flashed_toasts_wait_for_the_next_page_and_pile_up(): void
    {
        Toast::flash('Saved.');
        Toast::flash('Could not send the email.', 'error');

        $this->assertSame(['Saved.', 'Could not send the email.'], array_column(Toast::pending(), 'message'));
        $this->assertSame('error', Toast::pending()[1]['tone']);
    }

    public function test_the_component_renders_the_waiting_toasts_and_listens_for_more(): void
    {
        Toast::flash('Bought a rope <script>.');

        $html = Blade::render('<x-foundation::toasts position="inset-x-0 bottom-20" />');

        $this->assertStringContainsString('x-on:toast.window', $html);
        $this->assertStringContainsString('bottom-20', $html);
        $this->assertStringContainsString('Bought a rope', $html);
        $this->assertStringNotContainsString('<script>.', $html, 'Messages are escaped into the data, and shown with x-text.');
    }

    public function test_a_toast_with_an_action_stays_longer_and_its_same_app_link_navigates(): void
    {
        $html = Blade::render('<x-foundation::toasts />');

        $this->assertStringContainsString("item.tone === 'error' || item.action ? 9000 : 4500", $html);
        $this->assertStringContainsString('navigates(item.action.url) === true', $html);
        $this->assertStringContainsString('navigates(item.action.url) === false', $html);
        $this->assertSame(1, preg_match_all('/<a [^>]*\swire:navigate\s/', $html), 'Only the same-app copy of the link.');
        $this->assertSame(2, preg_match_all('/<a [^>]*min-h-11/', $html));
    }

    public function test_the_trait_dispatches_a_toast_event(): void
    {
        $component = new class
        {
            use SendsToasts;

            /** @var list<array{0: string, 1: array<string, mixed>}> */
            public array $sent = [];

            public function dispatch(string $event, mixed ...$params): void
            {
                $this->sent[] = [$event, $params];
            }
        };

        $component->toast('Bought a rope.');

        $this->assertSame([['toast', ['message' => 'Bought a rope.', 'tone' => 'success', 'action' => null]]], $component->sent);
    }
}
