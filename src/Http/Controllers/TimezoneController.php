<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Sunlit\Foundation\Support\Timezone;
use Sunlit\Foundation\Support\Toast;

class TimezoneController
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'timezone' => ['nullable', 'string', Rule::in(Timezone::identifiers())],
        ]);

        $user = $request->user();
        $user->timezone = $data['timezone'] ?? null;
        $user->save();

        Toast::flash(__('Time zone saved.'));

        return back();
    }
}
