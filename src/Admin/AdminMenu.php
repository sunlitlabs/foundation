<?php

namespace Sunlit\Foundation\Admin;

use Closure;
use Illuminate\Support\Facades\Route;

/**
 * The menu of the Admin area, the same in every app. Foundation's own pages are registered here
 * out of the box, and an app adds its screens with `Admins::link()` (or `add()` for a section of
 * its own). Items only show to people whose roles grant the item's ability.
 *
 * ```php
 * app(AdminMenu::class)->add(__('Stock'), 'admin.stock', ability: 'admin', section: 'Shop', badge: fn () => Stock::low()->count());
 * ```
 */
class AdminMenu
{
    public const OVERVIEW = 'Overview';

    public const APP = 'App';

    /** Sections before the app's own are Overview, then the app; these follow, in this order. */
    private const ORDER = [self::OVERVIEW, self::APP, 'People', 'Site', 'Support', 'Monitoring'];

    /** @var list<array{section: string, label: string, target: string, ability: string, description: ?string, badge: ?Closure, when: ?Closure, match: list<string>, order: int}> */
    private array $items = [];

    public function __construct()
    {
        $this->registerDefaults();
    }

    /**
     * @param  string  $target  a route name or a URL
     * @param  string  $ability  what a role needs to see it ("panel" is any admin role)
     * @param  ?string  $section  the heading it sits under; null for the app's own section
     * @param  ?Closure  $badge  a count for items that need attention (nothing shows at zero)
     * @param  ?Closure  $when  hide the item while this returns false
     * @param  list<string>  $match  route name patterns that keep it highlighted (default: its own name and sub-pages)
     */
    public function add(string $label, string $target, string $ability = 'admin', ?string $section = null, ?string $description = null, ?Closure $badge = null, ?Closure $when = null, array $match = [], int $order = 50): void
    {
        $this->items[] = [
            'section' => $section ?? self::APP,
            'label' => $label,
            'target' => $target,
            'ability' => $ability,
            'description' => $description,
            'badge' => $badge,
            'when' => $when,
            'match' => $match !== [] ? $match : (Route::has($target) || ! str_contains($target, '/') ? [$target, $target.'.*'] : []),
            'order' => $order,
        ];
    }

    /**
     * What this person may open, by section.
     *
     * @return list<array{label: string, items: list<array{label: string, url: string, description: ?string, active: bool, badge: ?int}>}>
     */
    public function sections(?object $user): array
    {
        $roles = app(AdminRoles::class);
        $sections = [];

        foreach ($this->items as $item) {
            if (! $roles->can($user, $item['ability'])) {
                continue;
            }

            if ($item['when'] !== null && ! $this->safely($item['when'])) {
                continue;
            }

            $isRoute = Route::has($item['target']);

            // A route that is not registered (the page is turned off) is skipped; URLs always show.
            if (! $isRoute && ! str_contains($item['target'], '/') && ! str_starts_with($item['target'], 'http')) {
                continue;
            }

            $count = $item['badge'] !== null ? $this->safely($item['badge']) : null;

            $sections[$item['section']][] = [
                'label' => $item['label'],
                'url' => $isRoute ? route($item['target']) : url($item['target']),
                'description' => $item['description'],
                'active' => $this->active($item, $isRoute),
                'badge' => is_numeric($count) && (int) $count > 0 ? (int) $count : null,
                'order' => $item['order'],
            ];
        }

        $out = [];
        foreach ($this->sortedKeys(array_keys($sections)) as $key) {
            $rows = $sections[$key];
            usort($rows, fn ($a, $b) => $a['order'] <=> $b['order']);
            $out[] = [
                'label' => $key === self::APP ? (string) config('app.name') : __($key),
                'key' => $key,
                'items' => array_map(fn ($row) => array_diff_key($row, ['order' => 1]), $rows),
            ];
        }

        return $out;
    }

    /** The app's own screens (from `Admins::link()`), for code that lists only those. */
    public function appLinks(?object $user): array
    {
        foreach ($this->sections($user) as $section) {
            if ($section['key'] === self::APP) {
                return $section['items'];
            }
        }

        return [];
    }

    /** Total of the badges: what the menu button on a phone shows when anything is waiting. */
    public function attention(?object $user): int
    {
        return (int) collect($this->sections($user))->flatMap(fn ($s) => $s['items'])->sum(fn ($i) => $i['badge'] ?? 0);
    }

    private function active(array $item, bool $isRoute): bool
    {
        if (! $isRoute) {
            return request()->is(ltrim((string) parse_url($item['target'], PHP_URL_PATH), '/'));
        }

        // The Overview page lives at the area's root, which every other page's name begins with.
        if ($item['target'] === 'foundation.admin') {
            return request()->routeIs('foundation.admin');
        }

        return $item['match'] !== [] && request()->routeIs(...$item['match']);
    }

    /** @param  list<string>  $keys */
    private function sortedKeys(array $keys): array
    {
        usort($keys, function (string $a, string $b): int {
            $ia = array_search($a, self::ORDER, true);
            $ib = array_search($b, self::ORDER, true);

            return ($ia === false ? 99 : $ia) <=> ($ib === false ? 99 : $ib) ?: strcmp($a, $b);
        });

        return $keys;
    }

    private function safely(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (\Throwable) {
            return false;
        }
    }

    private function registerDefaults(): void
    {
        $roles = fn () => app(AdminRoles::class)->enabled();

        $this->add(__('Overview'), 'foundation.admin', 'panel', self::OVERVIEW, order: 0);

        $this->add(__('People'), 'foundation.admin.users', 'people.view', 'People', __('Everyone with an account, and which admin role each holds.'), match: ['foundation.admin.users', 'foundation.admin.users.*'], order: 10);
        $this->add(__('Invitations'), 'foundation.admin.invitations', 'people.manage', 'People', __('Invite people by link, text or email, and see what has been sent.'), order: 20);
        $this->add(__('Roles'), 'foundation.admin.roles', 'roles.manage', 'People', __('The levels of admin, what each may do, and new ones.'), when: $roles, order: 30);

        $this->add(__('Site'), 'foundation.admin.site', 'setup.manage', 'Site', __('The site name, who may create an account, and who may invite.'), order: 10);
        $this->add(__('Setup'), 'foundation.admin.setup', 'setup.manage', 'Site', __('Keys and connections: texting, push notifications.'), when: fn () => \Sunlit\Foundation\Settings\SystemSetup::groups() !== [], order: 20);
        $this->add(__('AI providers'), 'foundation.admin.ai', 'ai.manage', 'Site', __('AI keys, the model this app uses, limits and what has been used.'),
            badge: fn () => app(\Sunlit\Foundation\Ai\AiUsage::class)->nearCap() ? 1 : 0, order: 25);
        $this->add(__('AI access'), 'foundation.admin.mcp', 'mcp.manage', 'Site', __('The MCP addresses, your tokens, and how to connect Claude, ChatGPT and other agents.'), order: 30);
        $this->add(__('Connected apps'), 'foundation.connected-apps.admin', 'mcp.manage', 'Site', __('AI apps people connected over OAuth, and blocking them.'), when: fn () => \Sunlit\Foundation\Mcp\McpOAuth::enabled(), order: 40);
        $this->add(__('Texting'), 'foundation.admin.texting', 'texting.manage', 'Site', __('Send a test text and check that replies come back.'), order: 50);

        $this->add(__('Feedback'), 'foundation.admin.feedback', 'tickets.view', 'Support', __('Problems, ideas and questions from people, and your answers.'),
            badge: fn () => app(\Sunlit\Foundation\Feedback\Feedback::class)->attentionCount(), match: ['foundation.admin.feedback', 'foundation.admin.feedback.show', 'foundation.admin.feedback.people', 'foundation.admin.feedback.accounts'], order: 10);
        $this->add(__('Saved replies'), 'foundation.admin.feedback.canned', 'tickets.manage', 'Support', __('Answers you give often.'), order: 20);
    }
}
