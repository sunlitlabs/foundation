<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Sunlit\Foundation\Ai\Ai;
use Sunlit\Foundation\Ai\AiSettings;
use Sunlit\Foundation\Ai\AiUsage;
use Sunlit\Foundation\Support\Toast;

/**
 * Admin → AI providers: keys (written, never shown again), the active provider and model,
 * limits, and what has been used. Behind the "ai.manage" ability.
 */
class AiAdminController extends Controller
{
    public function __construct(private readonly AiSettings $settings) {}

    public function show(Ai $ai, AiUsage $usage): View
    {
        $available = $this->settings->migrated();
        [$provider, $model] = $available ? $this->settings->active() : [null, null];

        $providers = [];
        foreach (array_keys(AiSettings::PROVIDERS) as $name) {
            $providers[$name] = [
                'label' => $this->settings->provider($name)->label(),
                'hasKey' => $available && $this->settings->key($name) !== null,
                'models' => $this->settings->suggested($name),
            ];
        }

        $listed = $model !== null && isset($providers[$provider]['models'][$model]);

        return view('foundation::admin.ai', [
            'available' => $available,
            'ready' => $ai->available(),
            'providers' => $providers,
            'choice' => $provider === null ? '' : $provider.'|'.($listed ? $model : ''),
            'otherModel' => $listed ? null : $model,
            'price' => $model === null ? null : $this->settings->ownPrice($provider, $model),
            'limits' => collect(AiSettings::LIMITS)->mapWithKeys(fn ($name) => [$name => $available ? $this->settings->limit($name) : null])->all(),
            'months' => $available ? $usage->months() : [],
            'nearCap' => $usage->nearCap(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->guard();

        $input = $request->validate([
            'choice' => ['nullable', 'string', 'max:200'],
            'other_model' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:\-]+$/'],
            'input_price' => ['nullable', 'numeric', 'gt:0', 'max:10000', 'required_with:output_price'],
            'output_price' => ['nullable', 'numeric', 'gt:0', 'max:10000', 'required_with:input_price'],
            'keys' => ['nullable', 'array'],
            'keys.*' => ['nullable', 'string', 'max:500'],
        ]);

        [$provider, $model] = array_pad(explode('|', (string) ($input['choice'] ?? ''), 2), 2, '');
        $choosing = isset(AiSettings::PROVIDERS[$provider]);
        $input_price = isset($input['input_price']) ? (float) $input['input_price'] : null;
        $output_price = isset($input['output_price']) ? (float) $input['output_price'] : null;

        if ($choosing && $model === '') {
            $model = trim((string) ($input['other_model'] ?? ''));

            if ($model === '') {
                throw ValidationException::withMessages(['other_model' => __('Type the model ID.')]);
            }
        }

        if ($choosing && ! isset($this->settings->suggested($provider)[$model]) && $input_price === null) {
            throw ValidationException::withMessages(['input_price' => __('Give both prices for this model, so spending limits can work.')]);
        }

        foreach (array_keys(AiSettings::PROVIDERS) as $name) {
            if (filled($key = trim((string) ($input['keys'][$name] ?? '')))) {
                $this->settings->setKey($name, $key);
            }
        }

        if ($choosing) {
            $this->settings->setPrice($provider, $model, $input_price, $output_price);
            $this->settings->choose($provider, $model);
        }

        Toast::flash(__('Saved.'));

        return redirect()->route('foundation.admin.ai');
    }

    public function limits(Request $request): RedirectResponse
    {
        $this->guard();

        $money = ['nullable', 'numeric', 'min:0', 'max:1000000'];
        $count = ['nullable', 'integer', 'min:0', 'max:100000000'];

        $input = $request->validate([
            'total_cost' => $money,
            'person_cost' => $money,
            'tenant_cost' => $money,
            'person_requests' => $count,
            'tenant_requests' => $count,
            'person_per_minute' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'total_per_minute' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_file_mb' => ['nullable', 'numeric', 'gt:0', 'max:90'],
            'max_request_mb' => ['nullable', 'numeric', 'gt:0', 'max:90'],
        ]);

        $this->settings->setLimits(array_map(fn ($value) => $value === null ? null : $value + 0, $input));

        Toast::flash(__('Limits saved.'));

        return redirect()->route('foundation.admin.ai')->withFragment('limits');
    }

    public function forget(string $provider): RedirectResponse
    {
        $this->guard();
        abort_unless(isset(AiSettings::PROVIDERS[$provider]), 404);

        $this->settings->setKey($provider, null);

        Toast::flash(__('The :provider key was removed.', ['provider' => $this->settings->provider($provider)->label()]));

        return redirect()->route('foundation.admin.ai');
    }

    public function test(Ai $ai): RedirectResponse
    {
        $this->guard();

        $problem = $ai->testConnection();

        $problem === null
            ? Toast::flash(__('The key works and the model is there.'))
            : Toast::flash($problem, 'error');

        return redirect()->route('foundation.admin.ai');
    }

    private function guard(): void
    {
        abort_unless($this->settings->migrated(), 404);
    }
}
