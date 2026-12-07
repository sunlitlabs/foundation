<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Sunlit\Foundation\Feedback\Models\Attachment;
use Sunlit\Foundation\Feedback\Models\Ticket;

class FeedbackPagesTest extends FeedbackTestCase
{
    public function test_you_must_be_signed_in(): void
    {
        $this->get('/feedback')->assertRedirect('/login');
        $this->post('/feedback', ['type' => 'bug', 'body' => 'x'])->assertRedirect('/login');
    }

    public function test_the_list_shows_only_your_own_tickets_in_open_and_done(): void
    {
        $pat = $this->person('Pat');
        $stan = $this->person('Stan');
        $mine = $this->open($pat, ['body' => 'My printer is broken.']);
        $this->open($stan, ['body' => 'Stans secret question.']);
        $done = $this->open($pat, ['body' => 'An old question.']);
        $this->tickets()->close($done, $pat);

        $this->actingAs($pat)->get('/feedback')->assertOk()->assertSee('My printer is broken.')->assertDontSee('Stans secret question.')->assertDontSee('An old question.');
        $this->actingAs($pat)->get('/feedback?tab=done')->assertOk()->assertSee('An old question.')->assertDontSee('My printer is broken.');
        $this->actingAs($pat)->get('/feedback')->assertSee('Report a problem')->assertSee('Suggest an idea')->assertSee('Ask a question')->assertSee('Browse and vote on ideas');
    }

    public function test_a_report_is_sent_from_the_form_with_a_file_and_lands_on_its_page(): void
    {
        $pat = $this->person();

        $response = $this->actingAs($pat)->post('/feedback', [
            'type' => 'bug',
            'body' => 'The save button does nothing.',
            'expected' => 'It should save.',
            'files' => [UploadedFile::fake()->image('shot.png', 30, 30)],
            'context' => json_encode(['env' => ['user_agent' => 'TestBrowser/1.0']]),
        ]);

        $ticket = Ticket::query()->sole();
        $response->assertRedirect("/feedback/{$ticket->number}")->assertSessionHas('status');
        $this->assertSame('TestBrowser/1.0', $ticket->context['env']['user_agent']);
        $this->assertSame('form', $ticket->source);
        $this->assertSame(1, $ticket->attachments()->count());

        $this->actingAs($pat)->get("/feedback/{$ticket->number}")->assertOk()->assertSee('The save button does nothing.')->assertSee('It should save.')->assertSee('New');
    }

    public function test_the_window_posts_json_with_a_screenshot_and_gets_a_number_back(): void
    {
        $pat = $this->person();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $file = UploadedFile::fake()->createWithContent('screenshot.png', $png);

        $this->actingAs($pat)->postJson('/feedback', [
            'type' => 'bug',
            'body' => 'It broke',
            'screenshot' => $file,
            'context' => json_encode(['errors' => [['message' => 'boom']]]),
        ])->assertCreated()->assertJson(['ok' => true, 'number' => 1]);

        $ticket = Ticket::query()->sole();
        $this->assertSame('widget', $ticket->source);
        $this->assertSame('screenshot', Attachment::query()->sole()->kind);
    }

    public function test_the_window_gets_a_readable_error_when_the_report_is_empty_or_too_frequent(): void
    {
        $pat = $this->person();

        $this->actingAs($pat)->postJson('/feedback', ['type' => 'bug', 'body' => ''])->assertUnprocessable()->assertJsonValidationErrors('body');

        config(['foundation.feedback.limits.per_hour' => 1]);
        $this->actingAs($pat)->postJson('/feedback', ['type' => 'bug', 'body' => 'one'])->assertCreated();
        $this->actingAs($pat)->postJson('/feedback', ['type' => 'bug', 'body' => 'two'])->assertUnprocessable()->assertJsonPath('message', 'You have sent a lot just now. Please wait a little before sending more.');
    }

    public function test_nobody_else_can_open_your_ticket_and_it_looks_like_it_does_not_exist(): void
    {
        $pat = $this->person();
        $stan = $this->person('Stan');
        $ticket = $this->open($pat);

        $this->actingAs($stan)->get("/feedback/{$ticket->number}")->assertNotFound();
        $this->actingAs($stan)->post("/feedback/{$ticket->number}/reply", ['body' => 'hi'])->assertNotFound();
        $this->actingAs($stan)->delete("/feedback/{$ticket->number}")->assertNotFound();
        $this->actingAs($stan)->get('/feedback/999')->assertNotFound();
    }

    public function test_you_can_reply_edit_close_reopen_and_rate_your_own(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $ticket = $this->open($pat);

        $this->actingAs($pat)->post("/feedback/{$ticket->number}/reply", ['body' => 'More detail: it is a Brother.'])->assertRedirect("/feedback/{$ticket->number}");
        $this->actingAs($pat)->get("/feedback/{$ticket->number}")->assertSee('More detail: it is a Brother.');

        $this->actingAs($pat)->patch("/feedback/{$ticket->number}", ['subject' => 'Printer offline', 'body' => 'Changed my mind.'])->assertSessionHas('status');
        $this->assertSame('Printer offline', $ticket->fresh()->subject);
        $this->actingAs($pat)->get("/feedback/{$ticket->number}")->assertSee('edited');

        $this->tickets()->setStatus($ticket->fresh(), 'resolved', $sam);
        $this->actingAs($pat)->get("/feedback/{$ticket->number}")->assertSee('How did we do?')->assertSee('Reopen');
        $this->actingAs($pat)->post("/feedback/{$ticket->number}/rate", ['rating' => 4, 'comment' => 'Quick'])->assertSessionHas('status');
        $this->assertSame(4, $ticket->fresh()->rating);

        $this->actingAs($pat)->post("/feedback/{$ticket->number}/reopen")->assertRedirect();
        $this->assertSame('open', $ticket->fresh()->status);
        $this->actingAs($pat)->post("/feedback/{$ticket->number}/close")->assertRedirect();
        $this->assertSame('closed', $ticket->fresh()->status);
    }

    public function test_deleting_your_ticket_hides_it_from_you_but_not_from_the_team(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $ticket = $this->open($pat, ['body' => 'Please ignore this.']);

        $this->actingAs($pat)->delete("/feedback/{$ticket->number}")->assertRedirect('/feedback');

        $this->actingAs($pat)->get("/feedback/{$ticket->number}")->assertNotFound();
        $this->actingAs($pat)->get('/feedback')->assertDontSee('Please ignore this.');
        $this->assertTrue(Ticket::withTrashed()->whereKey($ticket->id)->exists());
        $this->assertTrue(app(\Sunlit\Foundation\Feedback\Feedback::class)->canSee($sam, Ticket::withTrashed()->find($ticket->id)));
    }

    public function test_a_teammate_opening_a_ticket_goes_to_the_team_page_unless_it_is_their_own(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $ticket = $this->open($pat);
        $own = $this->open($sam, ['body' => 'My own question.']);

        $this->actingAs($sam)->get("/feedback/{$ticket->number}")->assertRedirect("/admin/feedback/{$ticket->number}");
        $this->actingAs($sam)->get("/feedback/{$own->number}")->assertOk();
    }

    public function test_the_ideas_board_lists_public_ideas_and_takes_votes_and_comments(): void
    {
        $pat = $this->person();
        $stan = $this->person('Stan');
        $loud = $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Add dark mode everywhere.']);
        $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'A private wish.', 'is_public' => false]);
        $this->open($pat, ['body' => 'A support question.']);

        $this->actingAs($stan)->get('/feedback/ideas')->assertOk()->assertSee('Add dark mode everywhere.')->assertDontSee('A private wish.')->assertDontSee('A support question.');

        $this->actingAs($stan)->post("/feedback/{$loud->number}/vote", ['vote' => 1])->assertRedirect();
        $this->assertSame(2, $loud->fresh()->votes_count);
        $this->actingAs($stan)->post("/feedback/{$loud->number}/vote", ['vote' => 1]);
        $this->assertSame(2, $loud->fresh()->votes_count, 'once per person');
        $this->actingAs($stan)->postJson("/feedback/{$loud->number}/vote", ['vote' => 0])->assertJson(['votes' => 1, 'voted' => false]);

        $this->actingAs($stan)->get("/feedback/{$loud->number}")->assertOk()->assertSee('Add dark mode everywhere.')->assertSee('Add a comment');
        $this->actingAs($stan)->post("/feedback/{$loud->number}/reply", ['body' => 'Yes please!'])->assertRedirect();
        $this->actingAs($pat)->get("/feedback/{$loud->number}")->assertSee('Yes please!');
        $this->actingAs($stan)->get('/feedback/ideas?q=dark')->assertSee('Add dark mode everywhere.');
        $this->actingAs($stan)->get('/feedback/ideas?q=nothing-like-it')->assertSee('No ideas match that.');
    }

    public function test_planned_and_shipped_ideas_have_their_own_tabs(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $planned = $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Planned thing.']);
        $shipped = $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Shipped thing.']);
        $this->tickets()->setStatus($planned, 'planned', $sam);
        $this->tickets()->setStatus($shipped, 'shipped', $sam);

        $this->actingAs($pat)->get('/feedback/ideas?show=planned')->assertSee('Planned thing.')->assertDontSee('Shipped thing.');
        $this->actingAs($pat)->get('/feedback/ideas?show=shipped')->assertSee('Shipped thing.')->assertDontSee('Planned thing.');
        $this->actingAs($pat)->get('/feedback/ideas')->assertDontSee('Planned thing.')->assertDontSee('Shipped thing.');
    }

    public function test_similar_ideas_are_offered_as_json(): void
    {
        $pat = $this->person();
        $this->tickets()->open($pat, ['type' => 'feature', 'body' => 'Please add a dark theme.']);

        $this->actingAs($this->person('Stan'))->getJson('/feedback/similar?q='.urlencode('I want a dark mode theme'))
            ->assertOk()->assertJsonPath('0.subject', 'Please add a dark theme.')->assertJsonPath('0.votes', 1);
    }

    public function test_files_are_served_only_to_people_who_may_see_the_ticket(): void
    {
        $pat = $this->person();
        $stan = $this->person('Stan');
        $sam = $this->staff();
        $ticket = $this->open($pat);
        $attachment = $this->tickets()->storeFile($ticket, null, $pat, UploadedFile::fake()->image('photo.png', 20, 20));

        $this->actingAs($pat)->get("/feedback/attachments/{$attachment->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'image/png');
        $this->actingAs($sam)->get("/feedback/attachments/{$attachment->id}")->assertOk();
        $this->actingAs($stan)->get("/feedback/attachments/{$attachment->id}")->assertNotFound();

        $text = $this->tickets()->storeFile($ticket, null, $pat, UploadedFile::fake()->createWithContent('notes.txt', '<script>alert(1)</script>'));
        $this->actingAs($pat)->get("/feedback/attachments/{$text->id}")->assertOk()->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('Content-Disposition', 'attachment; filename="notes.txt"');
    }

    public function test_the_new_ticket_page_offers_the_three_kinds_and_help_links(): void
    {
        config(['foundation.feedback.help_links' => [['label' => 'Getting started', 'url' => '/help']]]);
        $pat = $this->person();

        $this->actingAs($pat)->get('/feedback/new?type=bug')->assertOk()->assertSee('What happened?')->assertSee('What did you expect to happen?')->assertSee('We never collect what you type into forms');
        $this->actingAs($pat)->get('/feedback/new?type=feature')->assertOk()->assertSee('What would you like?')->assertSee('ideas board');
        $this->actingAs($pat)->get('/feedback/new?type=support')->assertOk()->assertSee('How can we help?')->assertSee('Getting started');
        $this->actingAs($pat)->get('/feedback/new?type=nope')->assertOk()->assertSee('What happened?');
    }
}
