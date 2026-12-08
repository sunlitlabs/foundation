<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\Models\CannedReply;

/**
 * Saved answers the team can drop into a reply. {name} and {number} are filled in when one is used.
 * Needs tickets.manage.
 */
class AdminCannedRepliesController extends Controller
{
    public function index(Feedback $feedback): View
    {
        return view('foundation::admin.feedback.canned', [
            'layout' => SystemAdminController::layout(),
            'feedback' => $feedback,
            'replies' => CannedReply::query()->orderBy('title')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        CannedReply::query()->create($this->validated($request) + ['created_by' => (string) $request->user()->getKey()]);

        return back()->with('status', __('Saved.'));
    }

    public function update(Request $request, CannedReply $reply): RedirectResponse
    {
        $reply->update($this->validated($request));

        return back()->with('status', __('Saved.'));
    }

    public function destroy(CannedReply $reply): RedirectResponse
    {
        $reply->delete();

        return back()->with('status', __('Deleted.'));
    }

    /** @return array{title: string, body: string, type: ?string} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:5000'],
            'type' => ['nullable', 'string', 'max:24'],
        ]);

        return ['title' => $data['title'], 'body' => $data['body'], 'type' => $data['type'] ?? null];
    }
}
