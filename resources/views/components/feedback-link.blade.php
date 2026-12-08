@props(['type' => null])

{{--
    A menu link that opens the feedback window (and goes to the Help and feedback page when the window
    is not on the page). Slot is the label. type: bug, feature or support to open straight to one.
--}}
@if (app(\Sunlit\Foundation\Feedback\Feedback::class)->enabled())
    <a href="{{ route('foundation.feedback.index') }}" x-data
       x-on:click="if (window.foundationFeedbackData) { $event.preventDefault(); $dispatch('open-feedback', { type: @js($type) }) }"
       {{ $attributes }}>{{ $slot->isEmpty() ? __('Help and feedback') : $slot }}</a>
@endif
