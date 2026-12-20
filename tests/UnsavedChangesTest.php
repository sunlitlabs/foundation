<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Sunlit\Foundation\Support\Concerns\GuardsUnsavedChanges;
use Sunlit\Foundation\Support\UnsavedChanges;

class UnsavedChangesTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('foundation.admin.roles.enabled', false);
        $app['config']->set('auth.providers.users.model', User::class);
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
    }

    public function test_the_component_renders_an_accessible_dialog_with_clear_wording(): void
    {
        $html = Blade::render('<x-foundation::unsaved-changes />');

        $this->assertStringContainsString('<dialog id="foundation-unsaved-dialog"', $html);
        $this->assertStringContainsString('role="alertdialog"', $html);
        $this->assertStringContainsString('aria-labelledby="foundation-unsaved-title"', $html);
        $this->assertStringContainsString('aria-describedby="foundation-unsaved-message"', $html);
        $this->assertStringContainsString('You have unsaved changes. Leave without saving?', $html);
        $this->assertStringContainsString('Leave without saving', $html);
        $this->assertMatchesRegularExpression('/value="stay" autofocus/', $html, 'Staying is the default, focused choice.');
        $this->assertStringContainsString('<form method="dialog"', $html, 'Escape and the buttons close it natively.');
        $this->assertStringContainsString('wire:ignore', $html, 'Livewire refreshes leave the dialog alone.');
        $this->assertStringContainsString('data-event="'.UnsavedChanges::EVENT.'"', $html);
        $this->assertStringContainsString('data-errors=""', $html);
    }

    public function test_the_script_covers_unload_links_submits_livewire_and_alpine(): void
    {
        $html = Blade::render('<x-foundation::unsaved-changes />');

        foreach (["'beforeunload'", "'livewire:navigate'", "'livewire:navigated'", "hook('effects'", "directive('unsaved'", "magic('unsaved'",
            "'[data-unsaved-confirm]'", "'[data-unsaved-discard]'", "'[data-unsaved-ignore]'", 'data-unsaved-dirty', 'window.FoundationUnsaved =', 'data-navigate-once'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    public function test_a_discard_on_a_wire_navigate_link_is_honoured_without_asking_and_never_while_asking(): void
    {
        // wire:navigate navigates on mouseup or Enter keydown, before the click: the discard is
        // noted when pressed and applied at livewire:navigate; the click never cleans while the
        // question is open, so choosing "Stay" keeps the form unsaved.
        $html = Blade::render('<x-foundation::unsaved-changes />');

        $this->assertStringContainsString("document.addEventListener('mousedown', function (e) {", $html);
        $this->assertStringContainsString("if (e.key !== 'Enter') return;", $html);
        $this->assertStringContainsString('armed = { link: link, scope: discardScope(discard) };', $html);
        $this->assertStringContainsString("(discarded && ! pending && ! detail.history && url && sameUrl(url, discarded.link.href)) ? scoped(discarded.scope) : []", $html);
        $this->assertStringContainsString("if (pending) return;\n        // wire:navigate links", $html);
        $this->assertStringContainsString('if (navigating(e.target)) return;', $html);

        // The discarded form is left out when deciding to ask, and cleaned only when no question is needed.
        $navigate = substr($html, strpos($html, "addEventListener('livewire:navigate'"));
        $this->assertStringContainsString("skip.indexOf(g) === -1 && g.dirty()", $navigate);
        $this->assertStringContainsString("if (leaving || ! unsaved) { skip.forEach(function (g) { g.clean(); }); return; }", $navigate);
        $this->assertStringNotContainsString('clean(discarded.scope)', $html);
    }

    public function test_a_discard_note_outlives_the_press_until_livewire_navigates(): void
    {
        // Livewire 3 and 4 navigate one animation frame after mouseup (links.js:
        // requestAnimationFrame(() => whenReleased())), so the note must not be cleared on
        // mouseup or by a 0 ms timer: it lasts until livewire:navigate uses it, the next press,
        // or a fallback timeout.
        $html = Blade::render('<x-foundation::unsaved-changes />');

        $this->assertStringNotContainsString("addEventListener('mouseup'", $html);
        $this->assertStringNotContainsString('disarmSoon', $html);
        $this->assertStringNotContainsString('armed = null; }, 0)', $html);
        $this->assertStringContainsString('var ARM_MS = 1000;', $html);
        $this->assertStringContainsString('armTimer = setTimeout(disarm, ARM_MS);', $html);

        $navigate = substr($html, strpos($html, "addEventListener('livewire:navigate'"));
        $this->assertStringContainsString("var discarded = armed;\n        disarm();", $navigate);
    }

    public function test_mark_saved_is_read_before_a_redirect_in_the_same_response(): void
    {
        // Livewire 3.8 and 4.4 redirect inside an 'effect' listener (navigate: true fires
        // livewire:navigate at once) and send dispatches three microtasks later; the 'commit'
        // hook's succeed comes later still. Only the 'effects' hook runs before the redirect.
        $html = Blade::render('<x-foundation::unsaved-changes />');

        $this->assertStringNotContainsString("hook('commit'", $html);
        $this->assertStringContainsString("window.Livewire.hook('effects', function (component, effects) {", $html);
        $this->assertStringContainsString('if (d && d.name === eventName()) saved(d.params);', $html);
    }

    public function test_the_script_tag_takes_a_csp_nonce(): void
    {
        $html = Blade::render('<x-foundation::unsaved-changes nonce="abc123" />');

        $this->assertStringContainsString('<script data-navigate-once  nonce="abc123" >', $html);
    }

    public function test_the_nonce_falls_back_to_the_vite_one_for_package_pages(): void
    {
        Vite::useCspNonce('from-vite');

        $this->assertStringContainsString('nonce="from-vite"', Blade::render('<x-foundation::unsaved-changes />'));
    }

    public function test_no_nonce_attribute_without_one(): void
    {
        $this->assertStringNotContainsString('nonce=', Blade::render('<x-foundation::unsaved-changes />'));
    }

    public function test_it_attaches_marked_elements_without_alpine(): void
    {
        $html = Blade::render('<x-foundation::unsaved-changes />');

        $this->assertStringContainsString("if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', attachAll);", $html);
        $this->assertStringContainsString("if (el.hasAttribute('x-unsaved')) attachMarked(el);", $html);
    }

    public function test_it_renders_once_a_page_however_often_it_is_included(): void
    {
        $html = Blade::render('<x-foundation::unsaved-changes /><div><x-foundation::unsaved-changes /></div>');

        $this->assertSame(1, substr_count($html, 'id="foundation-unsaved-dialog"'));
        $this->assertSame(1, substr_count($html, 'window.FoundationUnsaved ='));
    }

    public function test_a_passed_nonce_goes_on_the_script_and_the_styles(): void
    {
        $html = Blade::render('<x-foundation::unsaved-changes nonce="abc" />');

        $this->assertSame(2, substr_count($html, 'nonce="abc"'));
        $this->assertMatchesRegularExpression('/<script data-navigate-once\s+nonce="abc"/', $html);
        $this->assertMatchesRegularExpression('/<link rel="stylesheet" href="\/foundation\/unsaved\.css\?v=\w+"\s+nonce="abc"/', $html);
    }

    public function test_without_a_passed_nonce_it_uses_the_apps_csp_nonce(): void
    {
        $this->assertStringNotContainsString('nonce=', Blade::render('<x-foundation::unsaved-changes />'));

        view()->flushState();
        Vite::useCspNonce('from-vite');

        $this->assertSame(2, substr_count(Blade::render('<x-foundation::unsaved-changes />'), 'nonce="from-vite"'));
    }

    public function test_it_needs_neither_alpine_nor_tailwind(): void
    {
        $html = Blade::render('<x-foundation::unsaved-changes />');

        $this->assertStringContainsString("addEventListener('DOMContentLoaded', attachAll)", $html);
        $this->assertStringContainsString('<div data-unsaved-actions', $html);
        $this->assertStringContainsString('href="/foundation/unsaved.css?v=', $html);
        $this->assertStringContainsString('.fu-dialog::backdrop', $this->get('/foundation/unsaved.css')->assertOk()->getContent());
        $this->assertStringContainsString('class="fu-button fu-stay"', $html);
    }

    public function test_a_page_that_came_back_with_errors_starts_unsaved(): void
    {
        view()->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['site_name' => 'Required.'])));

        $this->assertStringContainsString('data-errors="1"', Blade::render('<x-foundation::unsaved-changes />'));
    }

    public function test_the_wording_is_translatable(): void
    {
        // addLines() splits keys on dots, so use a dot-free line; the message goes through the same __().
        app('translator')->addLines(['*.Stay on this page' => 'Auf dieser Seite bleiben'], 'de');
        app()->setLocale('de');

        $this->assertSame('Auf dieser Seite bleiben', UnsavedChanges::wording()['stay']);
    }

    public function test_mark_saved_dispatches_the_event_for_the_component_or_a_named_form(): void
    {
        $component = new class
        {
            use GuardsUnsavedChanges;

            /** @var list<array{0: string, 1: array<string, mixed>}> */
            public array $sent = [];

            public function getId(): string
            {
                return 'abc123';
            }

            public function dispatch(string $event, mixed ...$params): void
            {
                $this->sent[] = [$event, $params];
            }
        };

        $component->markSaved();
        $component->markSaved('profile');

        $this->assertSame([
            [UnsavedChanges::EVENT, ['component' => 'abc123', 'form' => null]],
            [UnsavedChanges::EVENT, ['component' => 'abc123', 'form' => 'profile']],
        ], $component->sent);
    }

    public function test_the_package_settings_pages_guard_their_forms(): void
    {
        $admin = $this->makeUser(['is_admin' => true]);

        $html = $this->actingAs($admin)->get('/admin/system/users')->assertOk()->getContent();

        $this->assertStringContainsString('x-unsaved', $html);
        $this->assertSame(1, substr_count($html, 'id="foundation-unsaved-dialog"'));
    }
}
