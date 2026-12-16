<?php

namespace Sunlit\Foundation\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\Models\Attachment;
use Sunlit\Foundation\Feedback\Models\Message;
use Sunlit\Foundation\Feedback\Models\Ticket;
use Sunlit\Foundation\Feedback\TicketException;
use Sunlit\Foundation\Feedback\Tickets;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a person sees of feedback: their own tickets, opening a new one (the window in the menu posts
 * here too), the conversation, and editing, closing or deleting their own. Public ideas, which anyone
 * signed in may read, vote on and comment on, share this controller's ticket page.
 */
class FeedbackController extends Controller
{
    public function __construct(private Feedback $feedback, private Tickets $tickets) {}

    public function index(Request $request): View
    {
        $mine = Ticket::query()->where('user_id', (string) $request->user()->getKey());
        $done = $request->query('tab') === 'done';

        return view('foundation::feedback.index', [
            'layout' => SystemAdminController::appLayout(),
            'feedback' => $this->feedback,
            'tab' => $done ? 'done' : 'open',
            'openCount' => (clone $mine)->inStates([Feedback::OPEN, Feedback::PENDING, Feedback::TRACKED])->count(),
            'doneCount' => (clone $mine)->inStates([Feedback::RESOLVED, Feedback::CLOSED])->count(),
            'tickets' => $mine
                ->inStates($done ? [Feedback::RESOLVED, Feedback::CLOSED] : [Feedback::OPEN, Feedback::PENDING, Feedback::TRACKED])
                ->orderByDesc('last_activity_at')
                ->paginate(15)
                ->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $type = $request->query('type');

        return view('foundation::feedback.create', [
            'layout' => SystemAdminController::appLayout(),
            'feedback' => $this->feedback,
            'type' => $this->feedback->type((string) $type) !== null ? $type : ($this->feedback->typeKeys()[0] ?? 'support'),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'max:24'],
            'body' => ['required', 'string', 'max:10000'],
            'subject' => ['nullable', 'string', 'max:200'],
            'expected' => ['nullable', 'string', 'max:5000'],
            'category' => ['nullable', 'string', 'max:64'],
            'is_public' => ['nullable', 'boolean'],
            'page_url' => ['nullable', 'string', 'max:2000'],
            'route' => ['nullable', 'string', 'max:120'],
            'context' => ['nullable'],
            'screenshot' => ['nullable', 'file', 'max:6144'],
            'files' => ['nullable', 'array', 'max:'.(int) config('foundation.feedback.attachments.max_files', 5)],
            'files.*' => ['file'],
        ]);

        $context = $data['context'] ?? null;
        $data['context'] = is_string($context) ? (json_decode($context, true) ?: []) : (array) $context;
        $data['source'] = $request->expectsJson() ? 'widget' : 'form';
        $data['is_public'] = $request->has('is_public') ? $request->boolean('is_public') : null;

        $screenshot = $request->file('screenshot');

        try {
            $ticket = $this->tickets->open(
                $request->user(),
                $data,
                $request->file('files', []),
                $screenshot !== null ? (string) file_get_contents($screenshot->getRealPath()) : null,
            );
        } catch (TicketException $e) {
            return $this->failed($request, $e);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'number' => $ticket->number, 'url' => route('foundation.feedback.show', $ticket->number), 'public' => $ticket->is_public], 201);
        }

        return redirect()->route('foundation.feedback.show', $ticket->number)->with('status', __('Thank you. We have it as #:number, and we will answer here.', ['number' => $ticket->number]));
    }

    public function show(Request $request, int $number): View|RedirectResponse
    {
        $ticket = $this->find($request, $number);
        $user = $request->user();
        $isAuthor = $this->feedback->isAuthor($user, $ticket);

        // The team works from the admin page, unless this is their own ticket.
        if (! $isAuthor && $this->feedback->isStaff($user) && \Illuminate\Support\Facades\Route::has('foundation.admin.feedback.show')) {
            return redirect()->route('foundation.admin.feedback.show', $ticket->number);
        }

        $ticket->load(['thread' => fn ($q) => $q->with(['author', 'attachments']), 'attachments' => fn ($q) => $q->whereNull('message_id')]);

        return view('foundation::feedback.show', [
            'layout' => SystemAdminController::appLayout(),
            'feedback' => $this->feedback,
            'tickets' => $this->tickets,
            'ticket' => $ticket,
            'isAuthor' => $isAuthor,
            'onBoard' => $this->feedback->onBoard($ticket),
            'voted' => $this->tickets->hasVoted($ticket, $user),
            'watching' => $this->tickets->isWatching($ticket, $user),
            'canReply' => ! $ticket->trashed() && ($isAuthor || ($this->feedback->onBoard($ticket) && config('foundation.feedback.ideas.comments', true))),
        ]);
    }

    public function update(Request $request, int $number): RedirectResponse|JsonResponse
    {
        $ticket = $this->find($request, $number);
        $data = $request->validate([
            'subject' => ['sometimes', 'required', 'string', 'max:200'],
            'body' => ['sometimes', 'required', 'string', 'max:10000'],
            'expected' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        return $this->attempt($request, fn () => $this->tickets->edit($ticket, $request->user(), $data), $ticket, __('Saved.'));
    }

    public function destroy(Request $request, int $number): RedirectResponse|JsonResponse
    {
        $ticket = $this->find($request, $number);

        try {
            $this->tickets->delete($ticket, $request->user());
        } catch (TicketException $e) {
            return $this->failed($request, $e);
        }

        return $request->expectsJson()
            ? response()->json(['ok' => true])
            : redirect()->route('foundation.feedback.index')->with('status', __('Deleted. The team can still see it if they need to.'));
    }

    public function reply(Request $request, int $number): RedirectResponse|JsonResponse
    {
        $ticket = $this->find($request, $number);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:10000'],
            'files' => ['nullable', 'array', 'max:'.(int) config('foundation.feedback.attachments.max_files', 5)],
            'files.*' => ['file'],
        ]);

        return $this->attempt($request, fn () => $this->tickets->reply($ticket, $request->user(), (string) ($data['body'] ?? ''), $request->file('files', [])), $ticket, __('Sent.'));
    }

    public function close(Request $request, int $number): RedirectResponse|JsonResponse
    {
        $ticket = $this->find($request, $number);

        return $this->attempt($request, fn () => $this->tickets->close($ticket, $request->user()), $ticket, __('Closed. You can reopen it any time.'));
    }

    public function reopen(Request $request, int $number): RedirectResponse|JsonResponse
    {
        $ticket = $this->find($request, $number);

        return $this->attempt($request, fn () => $this->tickets->reopen($ticket, $request->user()), $ticket, __('Reopened.'));
    }

    public function rate(Request $request, int $number): RedirectResponse|JsonResponse
    {
        $ticket = $this->find($request, $number);
        $data = $request->validate(['rating' => ['required', 'integer', 'min:1', 'max:5'], 'comment' => ['nullable', 'string', 'max:1000']]);

        return $this->attempt($request, fn () => $this->tickets->rate($ticket, $request->user(), (int) $data['rating'], $data['comment'] ?? null), $ticket, __('Thank you for telling us.'));
    }

    public function vote(Request $request, int $number): RedirectResponse|JsonResponse
    {
        $ticket = $this->find($request, $number);
        $on = $request->has('vote') ? $request->boolean('vote') : ! $this->tickets->hasVoted($ticket, $request->user());

        try {
            $votes = $this->tickets->vote($ticket, $request->user(), $on);
        } catch (TicketException $e) {
            return $this->failed($request, $e);
        }

        return $request->expectsJson()
            ? response()->json(['votes' => $votes, 'voted' => $on])
            : back();
    }

    public function watch(Request $request, int $number): RedirectResponse|JsonResponse
    {
        $ticket = $this->find($request, $number);
        $following = $this->tickets->isWatching($ticket, $request->user());

        $following ? $this->tickets->unwatch($ticket, $request->user()) : $this->tickets->watch($ticket, $request->user());

        return $request->expectsJson() ? response()->json(['watching' => ! $following]) : back()->with('status', $following ? __('You will not be told about changes.') : __('You will be told about changes.'));
    }

    public function updateMessage(Request $request, Message $message): RedirectResponse|JsonResponse
    {
        $ticket = $this->visible($request, $message->ticket);
        $data = $request->validate(['body' => ['required', 'string', 'max:10000']]);

        return $this->attempt($request, fn () => $this->tickets->editMessage($message, $request->user(), $data['body']), $ticket, __('Saved.'));
    }

    public function destroyMessage(Request $request, Message $message): RedirectResponse|JsonResponse
    {
        $ticket = $this->visible($request, $message->ticket);

        return $this->attempt($request, function () use ($message, $request) {
            $this->tickets->deleteMessage($message, $request->user());
        }, $ticket, __('Deleted.'));
    }

    /** A file on a ticket: shown inline for images, downloaded otherwise, only to people who may see the ticket. */
    public function attachment(Request $request, Attachment $attachment): Response
    {
        $this->visible($request, $attachment->ticket);
        abort_unless($attachment->exists(), 404);

        $disk = Storage::disk($attachment->disk);
        $inline = $attachment->isImage() && in_array($attachment->mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);

        return response($disk->get($attachment->path), 200, [
            'Content-Type' => $inline ? $attachment->mime : 'application/octet-stream',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.addcslashes($attachment->name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /** The screenshot library, served from the package so a strict content policy never has to allow another site. */
    public function script(): Response
    {
        return response(file_get_contents(\Sunlit\Foundation\Foundation::path('resources/assets/html-to-image.js')), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    /** The widget asks while someone types an idea: is it already on the board? */
    public function similar(Request $request): JsonResponse
    {
        $found = $this->tickets->similar((string) $request->query('q', ''));

        return response()->json($found->map(fn (Ticket $ticket) => [
            'number' => $ticket->number,
            'subject' => $ticket->subject,
            'votes' => $ticket->votes_count,
            'status' => $ticket->statusLabel(),
            'voted' => $this->tickets->hasVoted($ticket, $request->user()),
            'url' => route('foundation.feedback.show', $ticket->number),
            'vote_url' => route('foundation.feedback.vote', $ticket->number),
        ])->values());
    }

    // -----------------------------------------------------------------------------------------

    private function find(Request $request, int $number): Ticket
    {
        return $this->visible($request, Ticket::withTrashed()->where('number', $number)->firstOrFail());
    }

    /** A ticket the signed-in person may open, else a plain 404 (never a hint that it exists). */
    private function visible(Request $request, ?Ticket $ticket): Ticket
    {
        abort_unless($ticket !== null && $this->feedback->canSee($request->user(), $ticket), 404);

        return $ticket;
    }

    private function attempt(Request $request, Closure $action, Ticket $ticket, string $done): RedirectResponse|JsonResponse
    {
        try {
            $action();
        } catch (TicketException $e) {
            return $this->failed($request, $e);
        }

        return $request->expectsJson()
            ? response()->json(['ok' => true])
            : redirect()->route('foundation.feedback.show', $ticket->number)->with('status', $done);
    }

    private function failed(Request $request, TicketException $e): RedirectResponse|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $e->getMessage(), 'errors' => ['body' => [$e->getMessage()]]], 422)
            : back()->withInput()->withErrors(['feedback' => $e->getMessage()]);
    }
}
