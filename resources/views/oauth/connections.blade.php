@php($layout = \Sunlit\Foundation\Mcp\McpOAuth::layout('app'))
<x-dynamic-component :component="$layout" :title="__('Connected apps')">
    <div class="py-12">
        <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
            <div @class(['card' => $layout === 'foundation::layout', 'bg-white p-4 shadow sm:rounded-lg sm:p-8'])>
                <x-foundation::connected-apps />
            </div>
        </div>
    </div>
</x-dynamic-component>
