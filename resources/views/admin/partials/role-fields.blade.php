{{-- The fields of a role: name, description, who it reports to, and what it may do. $locked (System Admin) keeps both of the last two. --}}
@php
    $held = $role?->abilities ?? [];
    $own = $role?->key;
    $locked = $locked ?? false;
    $beneath = $own ? array_keys($roles->descendants($own)) : [];
@endphp
<div>
    <label for="{{ $prefix }}label" class="block text-sm font-medium text-gray-700">{{ __('Name') }}</label>
    <x-foundation::input :id="$prefix.'label'" name="label" :value="old('label', $role ? __($role->label) : '')" required maxlength="80" class="mt-1 block w-full" />
</div>
<div>
    <label for="{{ $prefix }}description" class="block text-sm font-medium text-gray-700">{{ __('What it is for') }}</label>
    <x-foundation::input :id="$prefix.'description'" name="description" :value="old('description', $role?->description)" maxlength="300" class="mt-1 block w-full" />
</div>
@if ($locked)
    <p class="rounded-md bg-white px-3 py-2 text-sm text-gray-600">{{ __('This role always holds everything and stays at the top, so the install can never lose its way in. You can rename it.') }}</p>
@else
<div>
    <label for="{{ $prefix }}reports_to" class="block text-sm font-medium text-gray-700">{{ __('Reports to') }}</label>
    <select id="{{ $prefix }}reports_to" name="reports_to" class="mt-1 block min-h-11 w-full rounded-md border-gray-300 shadow-sm">
        <option value="">{{ __('Nobody (a top level)') }}</option>
        @foreach ($tree as $row)
            @continue($row['role']->key === $own || in_array($row['role']->key, $beneath, true))
            <option value="{{ $row['role']->key }}" @selected(old('reports_to', $role?->reportsTo) === $row['role']->key)>{{ str_repeat('— ', $row['depth']) }}{{ __($row['role']->label) }}</option>
        @endforeach
    </select>
    <p class="mt-1 text-xs text-gray-500">{{ __('The role above can give and take away this one, and holds everything it holds.') }}</p>
</div>
<fieldset>
    <legend class="text-sm font-medium text-gray-700">{{ __('What it may do') }}</legend>
    <div class="mt-2 grid gap-4 sm:grid-cols-2">
        @foreach ($catalog as $group => $abilities)
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __($group) }}</p>
                @foreach ($abilities as $key => $label)
                    <label class="flex min-h-11 items-start gap-2 text-sm text-gray-800">
                        <input type="checkbox" name="abilities[]" value="{{ $key }}" class="mt-1 rounded border-gray-300" @checked(in_array($key, old('abilities', $held), true))>
                        <span>{{ __($label) }}</span>
                    </label>
                @endforeach
            </div>
        @endforeach
    </div>
</fieldset>
@endif
