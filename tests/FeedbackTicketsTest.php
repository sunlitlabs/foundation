<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Sunlit\Foundation\Feedback\Diagnostics;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\FeedbackNotification;
use Sunlit\Foundation\Feedback\Models\Attachment;
use Sunlit\Foundation\Feedback\Models\Message;
use Sunlit\Foundation\Feedback\Models\Revision;
use Sunlit\Foundation\Feedback\Models\Ticket;
use Sunlit\Foundation\Feedback\TicketException;

class FeedbackTicketsTest extends FeedbackTestCase
{
    private function sentKind(User $to, string $kind): bool
    {
        $sent = false;

        Notification::assertSentTo($to, FeedbackNotification::class, function (FeedbackNotification $n) use ($kind, &$sent) {
            return $n->kind() === $kind;
        });

        return true;
    }

    public function test_opening_a_ticket_numbers_it_derives_a_subject_and_tells_the_team(): void
    {
        $pat = $this->person();
        $sam = $this->staff();

        $first = $this->open($pat);
        $second = $this->open($pat, ['body' => 'Another thing']);

        $this->assertSame(1, $first->number);
        $this->assertSame(2, $second->number);
        $this->assertSame('My printer will not connect.', $first->subject, 'the first sentence becomes the subject');
        $this->assertSame('open', $first->status);
        $this->assertSame('normal', $first->priority);
        $this->assertTrue($this->tickets()->isWatching($first, $pat));

        $this->sentKind($sam, FeedbackNotification::NEW_TICKET);
        Notification::assertNotSentTo($pat, FeedbackNotification::class);
    }

    public function test_a_ticket_needs_a_known_type_some_words_and_a_reasonable_pace(): void
    {
        $pat = $this->person();

        try {
            $this->tickets()->open($pat, ['type' => 'nonsense', 'body' => 'x']);
            $this->fail('Unknown type.');
        } catch (TicketException) {
        }

        try {
            $this->tickets()->open($pat, ['type' => 'bug', 'body' => "   \n "]);
            $this->fail('Empty body.');
        } catch (TicketException) {
        }

        config(['foundation.feedback.limits.per_hour' => 2]);
        $this->open($pat);
        $this->open($pat);

        $this->expectException(TicketException::class);
        $this->open($pat);
    }

    public function test_the_technical_details_are_cleaned_and_only_kept_for_kinds_that_want_them(): void
    {
        $pat = $this->person();

        $bug = $this->tickets()->open($pat, [
            'type' => 'bug',
            'body' => 'It broke',
            'route' => 'printers.index',
            'page_url' => 'https://example.test/printers?page=2&token=abc123&api_key=zzz#top',
            'context' => [
                'env' => ['user_agent' => 'Mozilla/5.0 (X11)', 'viewport' => '390x844', 'timezone' => 'America/Chicago', 'ignored' => 'x'],
                'page' => ['url' => 'https://example.test/printers?secret=shh&ok=1', 'title' => 'Printers for ann@example.test'],
                'errors' => [['message' => 'TypeError: x is undefined for bob@example.test', 'source' => '/build/app.js?key=1', 'line' => 12]],
                'requests' => [['method' => 'post', 'path' => '/livewire/update', 'status' => 500, 'ms' => 120]],
                'steps' => [['kind' => 'click', 'label' => 'Save'], ['kind' => 'weird', 'label' => 'dropped kind']],
                'password' => 'never kept',
            ],
        ]);

        $context = $bug->context;
        $this->assertSame('Mozilla/5.0 (X11)', $context['env']['user_agent']);
        $this->assertArrayNotHasKey('ignored', $context['env']);
        $this->assertArrayNotHasKey('password', $context);
        $this->assertSame('https://example.test/printers?secret=[hidden]&ok=1', $context['page']['url']);
        $this->assertSame('Printers for [email]', $context['page']['title']);
        $this->assertSame('TypeError: x is undefined for [email]', $context['errors'][0]['message']);
        $this->assertSame('POST', $context['requests'][0]['method']);
        $this->assertCount(2, $context['steps']);
        $this->assertArrayNotHasKey('kind', $context['steps'][1]);
        $this->assertSame('printers.index', $context['app']['route']);
        $this->assertSame('https://example.test/printers?page=2&token=[hidden]&api_key=[hidden]', $bug->page_url);

        $idea = $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Dark mode please', 'context' => ['env' => ['user_agent' => 'x']]]);
        $this->assertNull($idea->context, 'ideas carry no technical details');
    }

    public function test_diagnostics_are_capped_so_a_noisy_page_cannot_fill_the_table(): void
    {
        $cleaned = Diagnostics::clean(['errors' => array_fill(0, 50, ['message' => str_repeat('x', 1000)])]);

        $this->assertCount(20, $cleaned['errors']);
        $this->assertLessThanOrEqual(301, mb_strlen($cleaned['errors'][0]['message']));
    }

    public function test_the_team_replies_and_sets_the_status_in_one_step_and_the_person_is_told(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $ticket = $this->open($pat);

        $this->tickets()->reply($ticket, $sam, 'Have you tried turning it off?', status: 'waiting');

        $ticket->refresh();
        $this->assertSame('waiting', $ticket->status);
        $this->assertNotNull($ticket->first_response_at);
        $this->assertNotNull($ticket->last_staff_activity_at);
        $this->assertTrue($ticket->messages()->where('kind', 'reply')->sole()->is_staff);
        $this->sentKind($pat, FeedbackNotification::REPLY);
    }

    public function test_the_person_answering_puts_a_waiting_ticket_back_in_front_of_the_team(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $ticket = $this->open($pat);
        $this->tickets()->assign($ticket, $sam, $sam);
        $this->tickets()->reply($ticket, $sam, 'Any luck?', status: 'waiting');

        $this->tickets()->reply($ticket->fresh(), $pat, 'Yes, still stuck.');

        $this->assertSame('open', $ticket->fresh()->status);
        $this->assertFalse($ticket->fresh()->messages()->where('kind', 'reply')->reorder('id', 'desc')->first()->is_staff);
        $this->sentKind($sam, FeedbackNotification::ACTIVITY);
    }

    public function test_strangers_cannot_reply_to_a_private_ticket_but_can_comment_on_a_public_idea(): void
    {
        $pat = $this->person();
        $stranger = $this->person('Stan');
        $private = $this->open($pat);
        $idea = $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Dark mode please']);

        try {
            $this->tickets()->reply($private, $stranger, 'Hello?');
            $this->fail('Strangers cannot reply to a private ticket.');
        } catch (TicketException) {
        }

        $comment = $this->tickets()->reply($idea, $stranger, 'I want this too');
        $this->assertFalse($comment->is_staff);
        $this->assertTrue($this->tickets()->isWatching($idea, $stranger));
        $this->sentKind($pat, FeedbackNotification::STATUS);
    }

    public function test_notes_are_for_the_team_and_mentions_tell_the_teammate(): void
    {
        $pat = $this->person();
        $sam = $this->staff('Sam');
        $kim = $this->staff('Kim');
        $ticket = $this->open($pat);

        $this->tickets()->note($ticket, $sam, 'Looks like the driver. @Kim can you check?');

        $this->assertSame(1, $ticket->messages()->where('kind', 'note')->count());
        $this->assertCount(0, $ticket->thread()->where('kind', 'note')->get(), 'the person never sees notes');
        $this->sentKind($kim, FeedbackNotification::MENTION);
        Notification::assertNotSentTo($pat, FeedbackNotification::class, fn ($n) => $n->kind() === FeedbackNotification::MENTION);

        $this->expectException(TicketException::class);
        $this->tickets()->note($ticket, $pat, 'sneaky');
    }

    public function test_status_follows_the_types_own_list_and_the_person_may_only_close_or_reopen(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $ticket = $this->open($pat);

        $this->tickets()->setStatus($ticket, 'resolved', $sam);
        $this->assertNotNull($ticket->fresh()->resolved_at);

        $this->tickets()->reopen($ticket->fresh(), $pat);
        $this->assertSame('open', $ticket->fresh()->status);
        $this->assertNull($ticket->fresh()->resolved_at);

        $this->tickets()->close($ticket->fresh(), $pat);
        $this->assertSame('closed', $ticket->fresh()->status);
        $this->assertNotNull($ticket->fresh()->closed_at);

        // A bug status is not a support status: ignored, nothing changes.
        $this->tickets()->setStatus($ticket->fresh(), 'planned', $sam);
        $this->assertSame('closed', $ticket->fresh()->status);

        $this->expectException(TicketException::class);
        $this->tickets()->setStatus($ticket->fresh(), 'resolved', $pat);
    }

    public function test_only_teammates_can_have_a_ticket_and_the_timeline_remembers(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $kim = $this->staff('Kim');
        $ticket = $this->open($pat);

        $this->tickets()->assign($ticket, $kim, $sam);

        $this->assertSame((string) $kim->id, $ticket->fresh()->assigned_to);
        $this->assertSame('assigned', $ticket->messages()->where('kind', 'event')->reorder('id', 'desc')->first()->data['event']);
        $this->sentKind($kim, FeedbackNotification::ASSIGNED);

        $this->expectException(TicketException::class);
        $this->tickets()->assign($ticket, $pat, $sam);
    }

    public function test_priority_tags_visibility_and_kind_are_for_those_who_manage_tickets(): void
    {
        $pat = $this->person();
        $support = $this->staff('Sam', 'support');
        $admin = $this->staff('Al', 'admin');
        $idea = $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Dark mode please']);

        $this->tickets()->update($idea, ['priority' => 'high', 'tags' => ['UI', ' ui ', 'theme'], 'is_public' => false], $admin);
        $idea->refresh();

        $this->assertSame('high', $idea->priority);
        $this->assertSame(['ui', 'theme'], $idea->tags);
        $this->assertFalse($idea->is_public);

        $this->tickets()->update($idea, ['type' => 'support'], $admin);
        $this->assertSame('support', $idea->fresh()->type);
        $this->assertSame('open', $idea->fresh()->status, 'a status the new kind does not have is replaced by its first');

        $this->expectException(TicketException::class);
        $this->tickets()->update($idea, ['priority' => 'low'], $support);
    }

    public function test_editing_keeps_what_it_said_before_and_only_the_author_or_managers_may(): void
    {
        $pat = $this->person();
        $stan = $this->person('Stan');
        $ticket = $this->open($pat);

        $this->tickets()->edit($ticket, $pat, ['body' => 'My printer will not connect. Tried a different cable.']);

        $ticket->refresh();
        $this->assertNotNull($ticket->edited_at);
        $this->assertSame('My printer will not connect. I tried twice.', Revision::query()->where('revisable_type', 'ticket')->sole()->before['body']);

        $reply = $this->tickets()->reply($ticket, $pat, 'First words');
        $this->tickets()->editMessage($reply, $pat, 'Better words');
        $this->assertSame('First words', Revision::query()->where('revisable_type', 'message')->sole()->before['body']);

        $this->expectException(TicketException::class);
        $this->tickets()->edit($ticket, $stan, ['body' => 'Hacked']);
    }

    public function test_deleting_is_soft_the_team_still_sees_it_and_managers_restore_it(): void
    {
        $pat = $this->person();
        $support = $this->staff('Sam', 'support');
        $admin = $this->staff('Al', 'admin');
        $feedback = app(Feedback::class);
        $ticket = $this->open($pat);

        $this->tickets()->delete($ticket, $pat);

        $ticket = Ticket::withTrashed()->find($ticket->id);
        $this->assertTrue($ticket->trashed());
        $this->assertSame((string) $pat->id, $ticket->deleted_by);
        $this->assertFalse($feedback->canSee($pat, $ticket));
        $this->assertTrue($feedback->canSee($support, $ticket));

        try {
            $this->tickets()->restore($ticket, $support);
            $this->fail('Support cannot restore.');
        } catch (TicketException) {
        }

        $this->tickets()->restore($ticket, $admin);
        $this->assertFalse(Ticket::find($ticket->id)->trashed());
    }

    public function test_voting_is_once_per_person_and_only_on_public_ideas(): void
    {
        $pat = $this->person();
        $stan = $this->person('Stan');
        $idea = $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Dark mode please']);
        $private = $this->open($pat);

        $this->assertSame(1, $idea->fresh()->votes_count, 'the author starts it with a vote');

        $this->assertSame(2, $this->tickets()->vote($idea, $stan));
        $this->assertSame(2, $this->tickets()->vote($idea, $stan));
        $this->assertTrue($this->tickets()->hasVoted($idea, $stan));
        $this->assertSame(1, $this->tickets()->vote($idea, $stan, false));

        $this->expectException(TicketException::class);
        $this->tickets()->vote($private, $stan);
    }

    public function test_a_private_idea_is_not_on_the_board(): void
    {
        $pat = $this->person();
        $stan = $this->person('Stan');
        $quiet = $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Keep this one quiet', 'is_public' => false]);
        $loud = $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Tell everyone']);
        $feedback = app(Feedback::class);

        $this->assertFalse($feedback->canSee($stan, $quiet));
        $this->assertTrue($feedback->canSee($stan, $loud));
        $this->assertSame([$loud->id], Ticket::query()->onBoard()->pluck('id')->all());
    }

    public function test_only_the_author_rates_and_only_once_it_is_done(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $ticket = $this->open($pat);

        try {
            $this->tickets()->rate($ticket, $pat, 5);
            $this->fail('Not done yet.');
        } catch (TicketException) {
        }

        $this->tickets()->setStatus($ticket, 'resolved', $sam);
        $rated = $this->tickets()->rate($ticket->fresh(), $pat, 9, 'Thanks');

        $this->assertSame(5, $rated->rating, 'clamped to 1-5');
        $this->assertSame('Thanks', $rated->rating_comment);
    }

    public function test_merging_a_duplicate_moves_its_votes_and_followers_and_tells_its_author(): void
    {
        $pat = $this->person();
        $stan = $this->person('Stan');
        $admin = $this->staff('Al', 'admin');
        $original = $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Dark mode please']);
        $copy = $this->tickets()->open($stan, ['type' => 'feature', 'body' => 'A dark theme would be great']);

        $this->tickets()->merge($copy, $original, $admin);

        $this->assertSame(2, $original->fresh()->votes_count);
        $this->assertTrue($this->tickets()->isWatching($original, $stan));
        $this->assertSame('duplicate', $copy->fresh()->status);
        $this->assertSame($original->id, $copy->fresh()->merged_into_id);
        $this->assertFalse(app(Feedback::class)->onBoard($copy->fresh()));
        $this->sentKind($stan, FeedbackNotification::STATUS);
    }

    public function test_similar_ideas_are_found_while_someone_types(): void
    {
        $pat = $this->person();
        $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Please add a dark theme']);
        $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Export everything to spreadsheet']);
        $this->open($pat, ['body' => 'dark screen on the printer']);

        $found = $this->tickets()->similar('I would love a dark mode theme');

        $this->assertCount(1, $found);
        $this->assertSame('Please add a dark theme', $found->first()->subject);
        $this->assertCount(0, $this->tickets()->similar('hi'));
    }

    public function test_files_are_kept_for_accepted_types_and_a_screenshot_must_really_be_a_png(): void
    {
        $pat = $this->person();
        $ticket = $this->open($pat);

        $attachment = $this->tickets()->storeFile($ticket, null, $pat, UploadedFile::fake()->image('photo.png', 40, 40));
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertTrue($attachment->isImage());

        try {
            $this->tickets()->storeFile($ticket, null, $pat, UploadedFile::fake()->create('virus.exe', 10));
            $this->fail('Not an accepted type.');
        } catch (TicketException) {
        }

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $shot = $this->tickets()->storeScreenshot($ticket, $pat, $png);
        $this->assertSame(Attachment::SCREENSHOT, $shot->kind);
        $this->assertNull($this->tickets()->storeScreenshot($ticket, $pat, '<script>alert(1)</script>'));
    }

    public function test_quiet_tickets_close_themselves_and_old_details_are_cleared(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $ticket = $this->open($pat);
        $this->tickets()->setStatus($ticket, 'resolved', $sam);
        $recent = $this->open($pat, ['body' => 'Another']);

        Ticket::query()->whereKey($ticket->id)->update(['last_activity_at' => now()->subDays(20)]);

        $this->assertSame(1, $this->tickets()->autoClose());
        $this->assertSame('closed', $ticket->fresh()->status);
        $this->assertSame('open', $recent->fresh()->status);

        $bug = $this->tickets()->open($pat, ['type' => 'bug', 'body' => 'Broke', 'context' => ['env' => ['user_agent' => 'x']]]);
        $this->tickets()->storeScreenshot($bug, $pat, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $this->tickets()->setStatus($bug, 'closed', $sam);
        Ticket::query()->whereKey($bug->id)->update(['closed_at' => now()->subDays(100)]);

        $result = $this->tickets()->prune();

        $this->assertSame(1, $result['cleared']);
        $this->assertNull($bug->fresh()->context);
        $this->assertSame(0, $bug->attachments()->count());
        $this->assertSame('Broke', $bug->fresh()->body, 'the words stay');
    }

    public function test_deleted_tickets_are_removed_for_good_after_a_while(): void
    {
        $pat = $this->person();
        $ticket = $this->open($pat);
        $this->tickets()->delete($ticket, $pat);
        Ticket::withTrashed()->whereKey($ticket->id)->update(['deleted_at' => now()->subDays(200)]);

        $this->assertSame(1, $this->tickets()->prune()['purged']);
        $this->assertSame(0, Ticket::withTrashed()->count());
        $this->assertSame(0, Message::withTrashed()->count());
    }

    public function test_the_queue_counts_what_waits_for_the_team_and_only_for_the_team(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $feedback = app(Feedback::class);

        $this->open($pat);
        $second = $this->open($pat, ['body' => 'Second']);
        $this->tickets()->reply($second, $sam, 'On it', status: 'waiting');

        $this->assertSame(1, $feedback->attentionCount($sam));
        $this->assertSame(0, $feedback->attentionCount($pat));
    }
}
