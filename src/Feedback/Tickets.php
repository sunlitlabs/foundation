<?php

namespace Sunlit\Foundation\Feedback;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Feedback\Models\Attachment;
use Sunlit\Foundation\Feedback\Models\Message;
use Sunlit\Foundation\Feedback\Models\Revision;
use Sunlit\Foundation\Feedback\Models\Ticket;
use Sunlit\Foundation\Feedback\Models\Vote;
use Sunlit\Foundation\Feedback\Models\Watcher;
use Sunlit\Foundation\Support\AppVersion;

/**
 * Everything that happens to a ticket, in one place, so the forms, the widget and the MCP tools can
 * not disagree: who may do what, the timeline, who is told, and what is kept when something is edited.
 *
 * Methods that a person is not allowed to do throw TicketException with a message fit to show.
 */
class Tickets
{
    public function __construct(private Feedback $feedback) {}

    // Opening ---------------------------------------------------------------------------------

    /**
     * Open a ticket.
     *
     * @param  array{type: string, body: string, subject?: ?string, expected?: ?string, category?: ?string, is_public?: ?bool, page_url?: ?string, route?: ?string, context?: array<string, mixed>, source?: string}  $data
     * @param  list<UploadedFile>  $files
     * @param  string|null  $screenshot  PNG bytes from the widget
     *
     * @throws TicketException
     */
    public function open(Model $user, array $data, array $files = [], ?string $screenshot = null): Ticket
    {
        $type = (string) ($data['type'] ?? '');
        $config = $this->feedback->type($type) ?? throw new TicketException(__('That kind of feedback is not available.'));
        $body = trim((string) ($data['body'] ?? ''));

        if ($body === '') {
            throw new TicketException(__('Tell us a little about it first.'));
        }

        if (mb_strlen($body) > 10000) {
            throw new TicketException(__('That is a lot to read. Please keep it under 10,000 characters.'));
        }

        $this->guardRate($user);

        $subject = trim((string) ($data['subject'] ?? ''));
        $account = $this->feedback->accountFor($user);
        $public = (bool) ($config['public'] ?? false) && (bool) config('foundation.feedback.ideas.enabled', true)
            && (bool) ($data['is_public'] ?? config('foundation.feedback.ideas.public_by_default', true));
        $now = now();

        $category = filled($data['category'] ?? null) ? (string) $data['category'] : null;
        if ($category !== null && ! in_array($category, $this->feedback->categoriesFor($type), true)) {
            $category = null;
        }

        $ticket = $this->create([
            'type' => $type,
            'status' => $this->feedback->statusFor($type, 'initial'),
            'priority' => 'normal',
            'category' => $category,
            'subject' => Str::limit($subject !== '' ? $subject : $this->subjectFrom($body), 200, '…'),
            'body' => $body,
            'expected' => filled($data['expected'] ?? null) ? Str::limit(trim((string) $data['expected']), 5000, '') : null,
            'user_id' => (string) $user->getKey(),
            'account_type' => $account?->getMorphClass(),
            'account_id' => $account !== null ? (string) $account->getKey() : null,
            'page_url' => Diagnostics::url($data['page_url'] ?? null),
            'app_version' => AppVersion::label(),
            'source' => (string) ($data['source'] ?? 'form'),
            'context' => ($config['diagnostics'] ?? false) ? $this->context($data) : null,
            'is_public' => $public,
            'last_user_activity_at' => $now,
            'last_activity_at' => $now,
        ]);

        $this->watch($ticket, $user, 'author');

        if ($public && config('foundation.feedback.ideas.voting', true)) {
            $this->vote($ticket, $user);
        }

        if ($screenshot !== null && $screenshot !== '') {
            $this->storeScreenshot($ticket, $user, $screenshot);
        }

        foreach (array_slice($files, 0, (int) config('foundation.feedback.attachments.max_files', 5)) as $file) {
            $this->storeFile($ticket, null, $user, $file);
        }

        $this->send(
            $this->feedback->staff('tickets.view')->reject(fn ($staff) => $this->same($staff, $user)),
            new FeedbackNotification(
                FeedbackNotification::NEW_TICKET,
                __('New :type #:number', ['type' => Str::lower($this->feedback->typeLabel($type)), 'number' => $ticket->number]),
                $ticket->subject,
                $this->adminUrl($ticket),
            ),
        );

        return $ticket;
    }

    // Talking ---------------------------------------------------------------------------------

    /**
     * Add a reply. The ticket's author replying reopens it; the team replying can set the status in the same step;
     * anyone else may comment on a public idea.
     *
     * @param  list<UploadedFile>  $files
     *
     * @throws TicketException
     */
    public function reply(Ticket $ticket, Model $author, string $body, array $files = [], ?string $status = null, string $via = 'web'): Message
    {
        $body = trim($body);

        if ($body === '' && $files === []) {
            throw new TicketException(__('Write something first.'));
        }

        if (mb_strlen($body) > 10000) {
            throw new TicketException(__('That is a lot to read. Please keep it under 10,000 characters.'));
        }

        $isAuthor = $this->feedback->isAuthor($author, $ticket);
        $isStaff = ! $isAuthor && $this->feedback->isStaff($author, 'tickets.reply');

        if (! $isAuthor && ! $isStaff) {
            if (! $this->feedback->onBoard($ticket) || ! config('foundation.feedback.ideas.comments', true)) {
                throw new TicketException(__('You cannot reply to this.'));
            }
        }

        if ($ticket->trashed()) {
            throw new TicketException(__('This was deleted.'));
        }

        $message = DB::transaction(function () use ($ticket, $author, $body, $files, $status, $via, $isAuthor, $isStaff) {
            $message = $ticket->messages()->create([
                'user_id' => (string) $author->getKey(),
                'kind' => Message::REPLY,
                'is_staff' => $isStaff,
                'body' => $body !== '' ? $body : null,
                'via' => $via,
            ]);

            foreach (array_slice($files, 0, (int) config('foundation.feedback.attachments.max_files', 5)) as $file) {
                $this->storeFile($ticket, $message, $author, $file);
            }

            $now = now();
            $ticket->last_activity_at = $now;

            if ($isStaff) {
                $ticket->last_staff_activity_at = $now;
                $ticket->first_response_at ??= $now;
            } elseif ($isAuthor) {
                $ticket->last_user_activity_at = $now;
            }

            $ticket->save();

            // An answer from the person puts the ticket back in front of the team.
            if ($isAuthor && in_array($ticket->state(), [Feedback::PENDING, Feedback::RESOLVED, Feedback::CLOSED], true)) {
                $this->changeStatus($ticket, $this->feedback->statusFor($ticket->type, 'reopen'), $author, notify: false);
            }

            if ($isStaff && $status !== null && $status !== '' && $status !== $ticket->status) {
                $this->changeStatus($ticket, $status, $author, notify: false);
            }

            if (! $isAuthor && ! $isStaff) {
                $this->watch($ticket, $author, 'commenter');
            }

            return $message;
        });

        $this->announceReply($ticket->fresh(), $message, $author, $isAuthor, $isStaff);

        return $message;
    }

    /**
     * A note only the team sees. @Name mentions notify that teammate.
     *
     * @throws TicketException
     */
    public function note(Ticket $ticket, Model $author, string $body): Message
    {
        $this->requireStaff($author, 'tickets.reply');
        $body = trim($body);

        if ($body === '') {
            throw new TicketException(__('Write something first.'));
        }

        $message = $ticket->messages()->create([
            'user_id' => (string) $author->getKey(),
            'kind' => Message::NOTE,
            'is_staff' => true,
            'body' => $body,
        ]);

        $mentioned = $this->feedback->staff('tickets.view')
            ->reject(fn ($staff) => $this->same($staff, $author))
            ->filter(fn ($staff) => filled($staff->name ?? null) && mb_stripos($body, '@'.$staff->name) !== false);

        $this->send($mentioned, new FeedbackNotification(
            FeedbackNotification::MENTION,
            __(':name mentioned you on #:number', ['name' => $author->name ?? __('A teammate'), 'number' => $ticket->number]),
            Str::limit($body, 140),
            $this->adminUrl($ticket),
        ));

        return $message;
    }

    // Moving it along -------------------------------------------------------------------------

    /**
     * Set a status. Only a status the ticket's type has; the team, or the author closing or reopening their own.
     *
     * @throws TicketException
     */
    public function setStatus(Ticket $ticket, string $status, Model $actor): Ticket
    {
        $isAuthor = $this->feedback->isAuthor($actor, $ticket);

        if (! $this->feedback->isStaff($actor, 'tickets.reply')) {
            // The person may close their own ticket, or bring it back.
            $allowed = [$this->feedback->statusFor($ticket->type, 'close'), $this->feedback->statusFor($ticket->type, 'reopen')];

            if (! $isAuthor || ! in_array($status, $allowed, true)) {
                throw new TicketException(__('You cannot change that.'));
            }
        }

        $this->changeStatus($ticket, $status, $actor);

        return $ticket->fresh();
    }

    public function close(Ticket $ticket, Model $actor): Ticket
    {
        return $this->setStatus($ticket, $this->feedback->statusFor($ticket->type, 'close'), $actor);
    }

    public function reopen(Ticket $ticket, Model $actor): Ticket
    {
        return $this->setStatus($ticket, $this->feedback->statusFor($ticket->type, 'reopen'), $actor);
    }

    /**
     * Give a ticket to a teammate, or to nobody.
     *
     * @throws TicketException
     */
    public function assign(Ticket $ticket, ?Model $assignee, Model $actor): Ticket
    {
        $this->requireStaff($actor, 'tickets.reply');

        if ($assignee !== null && ! $this->feedback->isStaff($assignee, 'tickets.reply')) {
            throw new TicketException(__('Only someone on the team can have a ticket.'));
        }

        $to = $assignee !== null ? (string) $assignee->getKey() : null;

        if ($to === $ticket->assigned_to) {
            return $ticket;
        }

        $ticket->forceFill(['assigned_to' => $to, 'last_activity_at' => now()])->save();
        $this->event($ticket, $actor, 'assigned', ['to' => $assignee?->name, 'to_id' => $to]);

        if ($assignee !== null) {
            $this->watch($ticket, $assignee, 'assignee');

            if (! $this->same($assignee, $actor)) {
                $this->send(collect([$assignee]), new FeedbackNotification(
                    FeedbackNotification::ASSIGNED,
                    __('#:number is yours', ['number' => $ticket->number]),
                    $ticket->subject,
                    $this->adminUrl($ticket),
                ));
            }
        }

        return $ticket->fresh();
    }

    /**
     * Team changes to the ticket itself: priority, category, tags, whether an idea is public, its kind.
     *
     * @param  array{priority?: string, category?: ?string, tags?: list<string>, is_public?: bool, type?: string}  $attributes
     *
     * @throws TicketException
     */
    public function update(Ticket $ticket, array $attributes, Model $actor): Ticket
    {
        $this->requireStaff($actor, 'tickets.manage');
        $changes = [];

        if (isset($attributes['priority']) && isset($this->feedback->priorities()[$attributes['priority']]) && $attributes['priority'] !== $ticket->priority) {
            $changes['priority'] = $attributes['priority'];
        }

        if (array_key_exists('category', $attributes)) {
            $category = filled($attributes['category']) ? (string) $attributes['category'] : null;
            if ($category === null || in_array($category, $this->feedback->categoriesFor($ticket->type), true)) {
                $changes['category'] = $category;
            }
        }

        if (array_key_exists('tags', $attributes)) {
            $changes['tags'] = collect((array) $attributes['tags'])
                ->map(fn ($tag) => Str::limit(Str::lower(trim((string) $tag)), 30, ''))
                ->filter()->unique()->take(12)->values()->all() ?: null;
        }

        if (array_key_exists('is_public', $attributes) && (bool) ($this->feedback->type($ticket->type)['public'] ?? false)) {
            $changes['is_public'] = (bool) $attributes['is_public'];
        }

        if (isset($attributes['type']) && $attributes['type'] !== $ticket->type && $this->feedback->type($attributes['type']) !== null) {
            $changes['type'] = $attributes['type'];

            if (! in_array($ticket->status, $this->feedback->statusesFor($attributes['type']), true)) {
                $changes['status'] = $this->feedback->statusFor($attributes['type'], 'initial');
            }

            if (! ($this->feedback->type($attributes['type'])['public'] ?? false)) {
                $changes['is_public'] = false;
            }
        }

        if ($changes === []) {
            return $ticket;
        }

        $before = array_intersect_key($ticket->getAttributes(), $changes);
        $ticket->forceFill($changes + ['last_activity_at' => now()])->save();

        foreach (['priority', 'category', 'type', 'is_public', 'tags'] as $field) {
            if (array_key_exists($field, $changes)) {
                $this->event($ticket, $actor, 'changed', ['field' => $field, 'from' => $before[$field] ?? null, 'to' => $changes[$field]]);
            }
        }

        return $ticket->fresh();
    }

    // Editing and deleting --------------------------------------------------------------------

    /**
     * Change what the ticket says. The author, or the team with manage rights. What it said before is kept.
     *
     * @param  array{subject?: string, body?: string, expected?: ?string, category?: ?string}  $attributes
     *
     * @throws TicketException
     */
    public function edit(Ticket $ticket, Model $actor, array $attributes): Ticket
    {
        if (! $this->feedback->isAuthor($actor, $ticket) && ! $this->feedback->isStaff($actor, 'tickets.manage')) {
            throw new TicketException(__('You cannot edit that.'));
        }

        $changes = [];

        foreach (['subject' => 200, 'body' => 10000, 'expected' => 5000] as $field => $max) {
            if (! array_key_exists($field, $attributes)) {
                continue;
            }

            $value = trim((string) $attributes[$field]);

            if (in_array($field, ['subject', 'body'], true) && $value === '') {
                throw new TicketException(__('That cannot be empty.'));
            }

            $value = Str::limit($value, $max, '');

            if ($value !== (string) ($ticket->{$field} ?? '')) {
                $changes[$field] = $value === '' ? null : $value;
            }
        }

        if ($changes === []) {
            return $ticket;
        }

        $this->remember('ticket', $ticket->id, $actor, array_intersect_key($ticket->getAttributes(), $changes));
        $ticket->forceFill($changes + ['edited_at' => now()])->save();

        return $ticket->fresh();
    }

    /**
     * @throws TicketException
     */
    public function editMessage(Message $message, Model $actor, string $body): Message
    {
        $mine = (string) $message->user_id === (string) $actor->getKey();

        if (! $mine && ! $this->feedback->isStaff($actor, 'tickets.manage')) {
            throw new TicketException(__('You cannot edit that.'));
        }

        if ($message->kind === Message::EVENT) {
            throw new TicketException(__('You cannot edit that.'));
        }

        $body = trim($body);

        if ($body === '') {
            throw new TicketException(__('That cannot be empty.'));
        }

        if ($body !== (string) $message->body) {
            $this->remember('message', $message->id, $actor, ['body' => $message->body]);
            $message->forceFill(['body' => Str::limit($body, 10000, ''), 'edited_at' => now()])->save();
        }

        return $message;
    }

    /**
     * Remove a message from view. The team still sees it, marked deleted.
     *
     * @throws TicketException
     */
    public function deleteMessage(Message $message, Model $actor): void
    {
        $mine = (string) $message->user_id === (string) $actor->getKey();

        if ((! $mine && ! $this->feedback->isStaff($actor, 'tickets.manage')) || $message->kind === Message::EVENT) {
            throw new TicketException(__('You cannot delete that.'));
        }

        $message->forceFill(['deleted_by' => (string) $actor->getKey()])->save();
        $message->delete();
    }

    /**
     * Delete a ticket from view. Soft: the team can still open it and bring it back.
     *
     * @throws TicketException
     */
    public function delete(Ticket $ticket, Model $actor): void
    {
        $isAuthor = $this->feedback->isAuthor($actor, $ticket);

        if (! $isAuthor && ! $this->feedback->isStaff($actor, 'tickets.manage')) {
            throw new TicketException(__('You cannot delete that.'));
        }

        $ticket->forceFill(['deleted_by' => (string) $actor->getKey()])->save();
        $ticket->delete();
    }

    /**
     * @throws TicketException
     */
    public function restore(Ticket $ticket, Model $actor): Ticket
    {
        $this->requireStaff($actor, 'tickets.manage');

        $ticket->restore();
        $ticket->forceFill(['deleted_by' => null])->save();

        return $ticket->fresh();
    }

    // The board -------------------------------------------------------------------------------

    /**
     * Vote for an idea (or take the vote back). Returns the new total.
     *
     * @throws TicketException
     */
    public function vote(Ticket $ticket, Model $user, bool $on = true): int
    {
        if (! config('foundation.feedback.ideas.voting', true) || ! $this->feedback->canSee($user, $ticket) || ! ($this->feedback->type($ticket->type)['public'] ?? false)) {
            throw new TicketException(__('You cannot vote on that.'));
        }

        $key = (string) $user->getKey();

        if ($on) {
            Vote::query()->firstOrCreate(['ticket_id' => $ticket->id, 'user_id' => $key]);
            $this->watch($ticket, $user, 'voter');
        } else {
            Vote::query()->where('ticket_id', $ticket->id)->where('user_id', $key)->delete();
        }

        $count = Vote::query()->where('ticket_id', $ticket->id)->count();
        $ticket->forceFill(['votes_count' => $count])->saveQuietly();

        return $count;
    }

    public function hasVoted(Ticket $ticket, ?Model $user): bool
    {
        return $user !== null && Vote::query()->where('ticket_id', $ticket->id)->where('user_id', (string) $user->getKey())->exists();
    }

    /** Follow a ticket: told when it changes. */
    public function watch(Ticket $ticket, Model $user, string $reason = 'manual'): void
    {
        Watcher::query()->firstOrCreate(['ticket_id' => $ticket->id, 'user_id' => (string) $user->getKey()], ['reason' => $reason]);
    }

    public function unwatch(Ticket $ticket, Model $user): void
    {
        Watcher::query()->where('ticket_id', $ticket->id)->where('user_id', (string) $user->getKey())->delete();
    }

    public function isWatching(Ticket $ticket, ?Model $user): bool
    {
        return $user !== null && Watcher::query()->where('ticket_id', $ticket->id)->where('user_id', (string) $user->getKey())->exists();
    }

    /**
     * How it went, from the person who asked, once it is done.
     *
     * @throws TicketException
     */
    public function rate(Ticket $ticket, Model $user, int $rating, ?string $comment = null): Ticket
    {
        if (! $this->feedback->isAuthor($user, $ticket) || ! $ticket->isClosedState()) {
            throw new TicketException(__('You can rate it once it is done.'));
        }

        $ticket->forceFill([
            'rating' => max(1, min(5, $rating)),
            'rating_comment' => filled($comment) ? Str::limit(trim($comment), 1000, '') : null,
            'rated_at' => now(),
        ])->save();

        return $ticket->fresh();
    }

    /**
     * Fold a duplicate into the ticket that already covers it: its votes and followers move across, and
     * its author is told where to follow it now.
     *
     * @throws TicketException
     */
    public function merge(Ticket $duplicate, Ticket $into, Model $actor): Ticket
    {
        $this->requireStaff($actor, 'tickets.manage');

        if ($duplicate->is($into) || $into->merged_into_id !== null) {
            throw new TicketException(__('Pick a ticket that is not itself folded into another.'));
        }

        DB::transaction(function () use ($duplicate, $into, $actor) {
            foreach (Vote::query()->where('ticket_id', $duplicate->id)->get() as $vote) {
                Vote::query()->firstOrCreate(['ticket_id' => $into->id, 'user_id' => $vote->user_id]);
            }

            foreach (Watcher::query()->where('ticket_id', $duplicate->id)->get() as $watcher) {
                Watcher::query()->firstOrCreate(['ticket_id' => $into->id, 'user_id' => $watcher->user_id], ['reason' => $watcher->reason]);
            }

            $into->forceFill(['votes_count' => Vote::query()->where('ticket_id', $into->id)->count()])->saveQuietly();

            $duplicate->forceFill(['merged_into_id' => $into->id])->save();
            $this->changeStatus($duplicate, in_array('duplicate', $this->feedback->statusesFor($duplicate->type), true) ? 'duplicate' : $this->feedback->statusFor($duplicate->type, 'close'), $actor, notify: false);
            $this->event($duplicate, $actor, 'merged', ['into' => $into->number]);
            $this->event($into, $actor, 'absorbed', ['from' => $duplicate->number]);
        });

        if ($duplicate->submitter !== null && ! $this->same($duplicate->submitter, $actor)) {
            $this->send(collect([$duplicate->submitter]), new FeedbackNotification(
                FeedbackNotification::STATUS,
                __('#:number is covered by #:into', ['number' => $duplicate->number, 'into' => $into->number]),
                __('We folded it into an existing one. Follow it there.'),
                $this->userUrl($into),
                mail: true,
            ));
        }

        return $duplicate->fresh();
    }

    // Looking ---------------------------------------------------------------------------------

    /**
     * Public ideas that read like what someone is typing, so they can vote instead of repeating it.
     *
     * @return Collection<int, Ticket>
     */
    public function similar(string $text, int $limit = 4): Collection
    {
        $words = collect(preg_split('/[^\pL\pN]+/u', Str::lower($text)) ?: [])
            ->filter(fn ($word) => mb_strlen($word) >= 4)
            ->unique()->take(8)->values();

        if ($words->isEmpty()) {
            return collect();
        }

        return Ticket::query()->onBoard()
            ->where(function ($query) use ($words) {
                foreach ($words as $word) {
                    $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $word).'%';
                    $query->orWhere('subject', 'like', $like)->orWhere('body', 'like', $like);
                }
            })
            ->orderByDesc('votes_count')
            ->limit($limit)
            ->get();
    }

    // Files -----------------------------------------------------------------------------------

    /**
     * @throws TicketException
     */
    public function storeFile(Ticket $ticket, ?Message $message, ?Model $user, UploadedFile $file): Attachment
    {
        $extension = Str::lower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');
        $allowed = (array) config('foundation.feedback.attachments.extensions', []);

        if (! $file->isValid() || ! in_array($extension, $allowed, true)) {
            throw new TicketException(__('That kind of file is not accepted. Try :types.', ['types' => implode(', ', $allowed)]));
        }

        if ($file->getSize() > (int) config('foundation.feedback.attachments.max_kb', 8192) * 1024) {
            throw new TicketException(__('That file is too big (the limit is :mb MB).', ['mb' => round((int) config('foundation.feedback.attachments.max_kb', 8192) / 1024, 1)]));
        }

        $disk = (string) (config('foundation.feedback.attachments.disk') ?: config('filesystems.default'));
        $path = $file->storeAs('feedback/'.$ticket->number, Str::ulid().'.'.$extension, $disk);

        return Attachment::query()->create([
            'ticket_id' => $ticket->id,
            'message_id' => $message?->id,
            'user_id' => $user !== null ? (string) $user->getKey() : null,
            'kind' => Attachment::FILE,
            'disk' => $disk,
            'path' => $path,
            'name' => Str::limit(basename($file->getClientOriginalName()), 120, ''),
            'mime' => $file->getMimeType(),
            'size' => (int) $file->getSize(),
        ]);
    }

    /**
     * Keep the screenshot the widget took. Quietly ignores anything that is not a reasonably sized PNG.
     */
    public function storeScreenshot(Ticket $ticket, ?Model $user, string $png): ?Attachment
    {
        if (strlen($png) > 6 * 1024 * 1024 || ! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            return null;
        }

        $disk = (string) (config('foundation.feedback.attachments.disk') ?: config('filesystems.default'));
        $path = 'feedback/'.$ticket->number.'/'.Str::ulid().'.png';
        \Illuminate\Support\Facades\Storage::disk($disk)->put($path, $png);

        return Attachment::query()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $user !== null ? (string) $user->getKey() : null,
            'kind' => Attachment::SCREENSHOT,
            'disk' => $disk,
            'path' => $path,
            'name' => 'screenshot.png',
            'mime' => 'image/png',
            'size' => strlen($png),
        ]);
    }

    // Housekeeping (the scheduled commands) ----------------------------------------------------

    /**
     * Close tickets that have been quiet since they were resolved, or since the person was asked something.
     *
     * @return int how many were closed
     */
    public function autoClose(?int $days = null): int
    {
        $days ??= (int) config('foundation.feedback.retention.auto_close_days', 14);

        if ($days <= 0) {
            return 0;
        }

        $closed = 0;

        Ticket::query()
            ->inStates([Feedback::PENDING, Feedback::RESOLVED])
            ->where('last_activity_at', '<', now()->subDays($days))
            ->each(function (Ticket $ticket) use (&$closed) {
                $this->changeStatus($ticket, $this->feedback->statusFor($ticket->type, 'close'), null, notify: false, note: 'auto');
                $closed++;
            });

        return $closed;
    }

    /**
     * Remove screenshots and technical details from tickets that closed long ago, and delete for good what was deleted long ago.
     *
     * @return array{cleared: int, purged: int}
     */
    public function prune(): array
    {
        $cleared = 0;
        $purged = 0;
        $diagnosticsDays = (int) config('foundation.feedback.retention.diagnostics_days', 90);
        $purgeDays = (int) config('foundation.feedback.retention.purge_deleted_days', 180);

        if ($diagnosticsDays > 0) {
            Ticket::query()
                ->inStates([Feedback::RESOLVED, Feedback::CLOSED])
                ->where(fn ($q) => $q->whereNotNull('context')->orWhereHas('attachments', fn ($a) => $a->where('kind', Attachment::SCREENSHOT)))
                ->where(fn ($q) => $q->where('closed_at', '<', now()->subDays($diagnosticsDays))->orWhere(fn ($q) => $q->whereNull('closed_at')->where('resolved_at', '<', now()->subDays($diagnosticsDays))))
                ->each(function (Ticket $ticket) use (&$cleared) {
                    $ticket->attachments()->where('kind', Attachment::SCREENSHOT)->get()->each->delete();
                    $ticket->forceFill(['context' => null])->saveQuietly();
                    $cleared++;
                });
        }

        if ($purgeDays > 0) {
            Ticket::onlyTrashed()->where('deleted_at', '<', now()->subDays($purgeDays))->each(function (Ticket $ticket) use (&$purged) {
                $ticket->attachments()->get()->each->delete();
                Message::withTrashed()->where('ticket_id', $ticket->id)->forceDelete();
                Vote::query()->where('ticket_id', $ticket->id)->delete();
                Watcher::query()->where('ticket_id', $ticket->id)->delete();
                Revision::query()->where('revisable_type', 'ticket')->where('revisable_id', $ticket->id)->delete();
                $ticket->forceDelete();
                $purged++;
            });
        }

        return ['cleared' => $cleared, 'purged' => $purged];
    }

    // Internals -------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function create(array $attributes): Ticket
    {
        for ($try = 0; ; $try++) {
            try {
                return Ticket::query()->create($attributes + ['number' => (int) Ticket::withTrashed()->max('number') + 1]);
            } catch (UniqueConstraintViolationException $e) {
                if ($try >= 4) {
                    throw $e;
                }
            }
        }
    }

    /** Move to a status, keep the timeline, and tell the people who follow it. */
    private function changeStatus(Ticket $ticket, string $status, ?Model $actor, bool $notify = true, ?string $note = null): void
    {
        if (! in_array($status, $this->feedback->statusesFor($ticket->type), true) || $status === $ticket->status) {
            return;
        }

        $from = $ticket->status;
        $state = $this->feedback->stateOf($status);
        $now = now();

        $ticket->forceFill([
            'status' => $status,
            'last_activity_at' => $now,
            'resolved_at' => $state === Feedback::RESOLVED ? $now : (in_array($state, [Feedback::CLOSED], true) ? $ticket->resolved_at : null),
            'closed_at' => $state === Feedback::CLOSED ? $now : null,
        ])->save();

        $this->event($ticket, $actor, 'status', ['from' => $from, 'to' => $status] + ($note !== null ? ['note' => $note] : []));

        if (! $notify) {
            return;
        }

        $recipients = $this->followers($ticket)->reject(fn ($user) => $actor !== null && $this->same($user, $actor));

        // The person who asked hears it as news about their own ticket; voters and followers as an update.
        foreach ($recipients->partition(fn ($user) => $this->feedback->isAuthor($user, $ticket)) as $i => $group) {
            $this->send($group, new FeedbackNotification(
                $i === 0 ? FeedbackNotification::REPLY : FeedbackNotification::STATUS,
                __('#:number is now :status', ['number' => $ticket->number, 'status' => Str::lower($this->feedback->statusLabel($status))]),
                $ticket->subject,
                $this->userUrl($ticket),
                mail: true,
            ));
        }
    }

    /** Tell the right people about a reply: the person when the team answered, the team when the person did. */
    private function announceReply(Ticket $ticket, Message $message, Model $author, bool $isAuthor, bool $isStaff): void
    {
        $excerpt = Str::limit((string) $message->body, 140);

        if ($isStaff) {
            $this->send($this->followers($ticket, onlyNonStaff: true)->reject(fn ($user) => $this->same($user, $author)), new FeedbackNotification(
                FeedbackNotification::REPLY,
                __('A reply to #:number', ['number' => $ticket->number]),
                $excerpt,
                $this->userUrl($ticket),
                mail: true,
            ));

            return;
        }

        if ($isAuthor) {
            $recipients = $ticket->assignee !== null
                ? collect([$ticket->assignee])
                : $this->feedback->staff('tickets.reply');

            $this->send($recipients->reject(fn ($user) => $this->same($user, $author)), new FeedbackNotification(
                FeedbackNotification::ACTIVITY,
                __('#:number has a new reply', ['number' => $ticket->number]),
                $excerpt,
                $this->adminUrl($ticket),
            ));

            return;
        }

        // Someone else commenting on a public idea: the idea's author and its followers hear of it.
        $this->send($this->followers($ticket)->reject(fn ($user) => $this->same($user, $author)), new FeedbackNotification(
            FeedbackNotification::STATUS,
            __('A comment on #:number', ['number' => $ticket->number]),
            $excerpt,
            $this->userUrl($ticket),
        ));
    }

    /**
     * @return Collection<int, Model>
     */
    private function followers(Ticket $ticket, bool $onlyNonStaff = false): Collection
    {
        $ids = Watcher::query()->where('ticket_id', $ticket->id)->pluck('user_id')->all();

        if ($ids === []) {
            return collect();
        }

        $model = app(Admins::class)->model();
        $users = $model::query()->whereIn((new $model)->getKeyName(), $ids)->get();

        return $onlyNonStaff ? $users->reject(fn ($user) => ! $this->feedback->isAuthor($user, $ticket) && $this->feedback->isStaff($user, 'tickets.reply'))->values() : $users->values();
    }

    /** @param array<string, mixed> $data */
    private function event(Ticket $ticket, ?Model $actor, string $what, array $data = []): void
    {
        $ticket->messages()->create([
            'user_id' => $actor !== null ? (string) $actor->getKey() : null,
            'kind' => Message::EVENT,
            'is_staff' => $actor !== null && $this->feedback->isStaff($actor, 'tickets.reply'),
            'data' => ['event' => $what] + $data,
        ]);
    }

    /** @param array<string, mixed> $before */
    private function remember(string $type, int $id, ?Model $actor, array $before): void
    {
        Revision::query()->create([
            'revisable_type' => $type,
            'revisable_id' => $id,
            'user_id' => $actor !== null ? (string) $actor->getKey() : null,
            'before' => $before,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private function context(array $data): ?array
    {
        $context = Diagnostics::clean((array) ($data['context'] ?? []));

        $context['app'] = array_filter([
            'version' => AppVersion::label(),
            'environment' => app()->environment(),
            'route' => Diagnostics::text($data['route'] ?? null, 120),
        ]);

        if (($errors = RecentErrors::forSession()) !== []) {
            $context['server_errors'] = $errors;
        }

        return $context;
    }

    /** One short line from the first thing they wrote. */
    private function subjectFrom(string $body): string
    {
        $first = trim((string) preg_split('/\R/u', $body, 2)[0]);
        $sentence = trim((string) (preg_split('/(?<=[.!?])\s/u', $first, 2)[0] ?? $first));

        return Str::limit($sentence !== '' ? $sentence : $first, 80, '…');
    }

    /** @throws TicketException */
    private function guardRate(Model $user): void
    {
        $key = (string) $user->getKey();
        $perHour = (int) config('foundation.feedback.limits.per_hour', 10);
        $perDay = (int) config('foundation.feedback.limits.per_day', 40);

        $recent = fn (int $hours) => Ticket::withTrashed()->where('user_id', $key)->where('created_at', '>=', now()->subHours($hours))->count();

        if (($perHour > 0 && $recent(1) >= $perHour) || ($perDay > 0 && $recent(24) >= $perDay)) {
            throw new TicketException(__('You have sent a lot just now. Please wait a little before sending more.'));
        }
    }

    /** @throws TicketException */
    private function requireStaff(Model $actor, string $ability): void
    {
        if (! $this->feedback->isStaff($actor, $ability)) {
            throw new TicketException(__('You cannot do that.'));
        }
    }

    private function same(?object $a, ?object $b): bool
    {
        return $a instanceof Model && $b instanceof Model && $a->is($b);
    }

    /** @param  iterable<Model>  $users */
    private function send(iterable $users, FeedbackNotification $notification): void
    {
        $users = collect($users)->filter(fn ($user) => method_exists($user, 'notify'))->values();

        if ($users->isEmpty() || ! Schema::hasTable('notifications')) {
            return;
        }

        rescue(fn () => Notification::send($users, $notification), report: true);
    }

    private function adminUrl(Ticket $ticket): string
    {
        return Route::has('foundation.admin.feedback.show') ? route('foundation.admin.feedback.show', $ticket->number) : url('/');
    }

    private function userUrl(Ticket $ticket): string
    {
        return Route::has('foundation.feedback.show') ? route('foundation.feedback.show', $ticket->number) : url('/');
    }
}
