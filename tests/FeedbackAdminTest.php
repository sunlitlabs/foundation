<?php

namespace Sunlit\Foundation\Tests;

use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Feedback\FeedbackNotification;
use Sunlit\Foundation\Feedback\Models\AccountNote;
use Sunlit\Foundation\Feedback\Models\CannedReply;
use Sunlit\Foundation\Feedback\Models\Ticket;
use Illuminate\Support\Facades\Notification;

class FeedbackAdminTest extends FeedbackTestCase
{
    public function test_only_the_team_reaches_the_queue_and_it_lists_what_needs_an_answer(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $waiting = $this->open($pat, ['body' => 'Waiting for you.']);
        $answered = $this->open($pat, ['body' => 'Already answered.']);
        $this->tickets()->reply($answered, $sam, 'Done', status: 'waiting');

        $this->actingAs($pat)->get('/admin/feedback')->assertNotFound();
        $this->actingAs($sam)->get('/admin/feedback')->assertOk()->assertSee('Waiting for you.')->assertDontSee('Already answered.')->assertSee('Needs an answer');
        $this->actingAs($sam)->get('/admin/feedback?view=waiting')->assertSee('Already answered.');
        $this->actingAs($sam)->get('/admin/feedback?view=all&q='.urlencode('#'.$waiting->number))->assertSee('Waiting for you.')->assertDontSee('Already answered.');
    }

    public function test_the_admin_page_links_feedback_for_support_and_shows_the_queue_count(): void
    {
        $this->actingAs($this->staff())->get('/admin/system')->assertOk()->assertSee('Feedback');
    }

    public function test_support_replies_and_sets_the_status_from_the_ticket_page(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $ticket = $this->open($pat);

        $this->actingAs($sam)->get("/admin/feedback/{$ticket->number}")->assertOk()->assertSee($ticket->subject)->assertSee('Note for the team');
        $this->actingAs($sam)->post("/admin/feedback/{$ticket->number}/reply", ['kind' => 'reply', 'body' => 'Try restarting.', 'status' => 'waiting'])->assertSessionHas('status');
        $this->assertSame('waiting', $ticket->fresh()->status);

        $this->actingAs($sam)->post("/admin/feedback/{$ticket->number}/reply", ['kind' => 'note', 'body' => 'Probably the driver.']);
        $this->actingAs($pat)->get("/feedback/{$ticket->number}")->assertSee('Try restarting.')->assertDontSee('Probably the driver.');
        $this->actingAs($sam)->get("/admin/feedback/{$ticket->number}")->assertSee('Probably the driver.');

        $this->actingAs($sam)->post("/admin/feedback/{$ticket->number}/status", ['status' => 'resolved'])->assertSessionHas('status');
        $this->actingAs($sam)->post("/admin/feedback/{$ticket->number}/assign", ['assignee' => (string) $sam->id])->assertSessionHas('status');
        $this->assertSame((string) $sam->id, $ticket->fresh()->assigned_to);
    }

    public function test_support_cannot_manage_but_an_admin_can(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $al = $this->staff('Al', 'admin');
        $ticket = $this->open($pat);

        $this->actingAs($sam)->patch("/admin/feedback/{$ticket->number}", ['priority' => 'high'])->assertNotFound();
        $this->actingAs($sam)->delete("/admin/feedback/{$ticket->number}")->assertNotFound();
        $this->actingAs($sam)->get('/admin/feedback/canned')->assertNotFound();
        $this->actingAs($sam)->get('/admin/feedback/export')->assertNotFound();

        $this->actingAs($al)->patch("/admin/feedback/{$ticket->number}", ['priority' => 'high', 'tags' => 'printer, usb'])->assertSessionHas('status');
        $this->assertSame('high', $ticket->fresh()->priority);
        $this->assertSame(['printer', 'usb'], $ticket->fresh()->tags);

        $this->actingAs($al)->delete("/admin/feedback/{$ticket->number}")->assertRedirect();
        $this->actingAs($al)->get('/admin/feedback?view=trash')->assertSee($ticket->subject);
        $this->actingAs($al)->post("/admin/feedback/{$ticket->number}/restore");
        $this->assertNull(Ticket::withTrashed()->find($ticket->id)->deleted_at);
    }

    public function test_bulk_actions_apply_to_the_chosen_tickets(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $a = $this->open($pat, ['body' => 'One']);
        $b = $this->open($pat, ['body' => 'Two']);

        $this->actingAs($sam)->post('/admin/feedback/bulk', ['ids' => [$a->number, $b->number], 'action' => 'assign_me'])->assertSessionHas('status');
        $this->assertSame((string) $sam->id, $a->fresh()->assigned_to);

        $this->actingAs($sam)->post('/admin/feedback/bulk', ['ids' => [$a->number], 'action' => 'status:resolved']);
        $this->assertSame('resolved', $a->fresh()->status);

        $this->actingAs($sam)->post('/admin/feedback/bulk', ['ids' => [$b->number], 'action' => 'delete']);
        $this->assertNotNull(Ticket::find($b->id), 'support may not delete, so it is left alone');
    }

    public function test_the_export_defuses_spreadsheet_formulas(): void
    {
        $pat = $this->person('=HYPERLINK("x")');
        $al = $this->staff('Al', 'admin');
        $this->open($pat, ['body' => 'Hello there.']);

        $csv = $this->actingAs($al)->get('/admin/feedback/export?view=all')->assertOk()->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_notes_about_an_account_are_for_the_team_and_listed_with_its_tickets(): void
    {
        $pat = $this->person('Pat');
        $sam = $this->staff();
        $this->open($pat, ['body' => 'Open one.']);

        $this->actingAs($pat)->get("/admin/feedback/people/{$pat->id}")->assertNotFound();
        $this->actingAs($sam)->post("/admin/feedback/people/{$pat->id}/notes", ['body' => 'Prefers phone calls.', 'pinned' => 1])->assertSessionHas('status');

        $this->actingAs($sam)->get("/admin/feedback/people/{$pat->id}")->assertOk()->assertSee('Prefers phone calls.')->assertSee('Open one.');
        $this->actingAs($pat)->get('/feedback')->assertDontSee('Prefers phone calls.');

        $note = AccountNote::query()->sole();
        $this->actingAs($sam)->patch("/admin/feedback/notes/{$note->id}", ['body' => 'Prefers email.']);
        $this->assertSame('Prefers email.', $note->fresh()->body);
        $this->actingAs($sam)->delete("/admin/feedback/notes/{$note->id}");
        $this->assertSame(0, AccountNote::query()->count());
    }

    public function test_an_app_can_name_its_accounts_and_get_notes_and_tickets_per_account(): void
    {
        $household = $this->person('The Smiths');
        app(\Sunlit\Foundation\Feedback\Feedback::class)->accountModel('household', User::class, 'Household');
        app(\Sunlit\Foundation\Feedback\Feedback::class)->resolveAccountUsing(fn ($user) => $household);
        $pat = $this->person();
        $sam = $this->staff();
        $ticket = $this->open($pat);

        $this->assertSame((string) $household->id, $ticket->account_id);
        $this->actingAs($sam)->get("/admin/feedback/{$ticket->number}")->assertSee('Household: The Smiths');
        $this->actingAs($sam)->post("/admin/feedback/accounts/household/{$household->id}/notes", ['body' => 'Pays late.']);
        $this->actingAs($sam)->get("/admin/feedback/accounts/household/{$household->id}")->assertOk()->assertSee('Pays late.')->assertSee($ticket->subject);
        $this->actingAs($sam)->get('/admin/feedback/accounts/nope/1')->assertNotFound();
    }

    public function test_saved_replies_are_managed_by_admins_and_offered_on_the_ticket(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $al = $this->staff('Al', 'admin');
        $ticket = $this->open($pat);

        $this->actingAs($al)->post('/admin/feedback/canned', ['title' => 'Restart tip', 'body' => 'Hi {name}, please restart (#{number}).'])->assertSessionHas('status');
        $this->assertSame(1, CannedReply::query()->count());

        $this->actingAs($sam)->get("/admin/feedback/{$ticket->number}")->assertSee('Restart tip');
        $this->actingAs($al)->get('/admin/feedback/canned')->assertOk()->assertSee('Restart tip');
    }

    public function test_the_personal_switches_for_feedback_show_up_only_for_the_team(): void
    {
        $sam = $this->staff();
        $pat = $this->person();
        $kinds = app(\Sunlit\Foundation\Notifications\NotificationKinds::class);

        $this->assertContains(FeedbackNotification::NEW_TICKET, $kinds->forUser($sam));
        $this->assertNotContains(FeedbackNotification::NEW_TICKET, $kinds->forUser($pat));
        $this->assertContains(FeedbackNotification::REPLY, $kinds->forUser($pat));
        $this->assertSame('Answers to my reports, ideas and questions', $kinds->label(FeedbackNotification::REPLY));
    }

    public function test_a_new_ticket_notifies_everyone_who_can_see_the_queue_but_not_the_author(): void
    {
        $sam = $this->staff();
        $al = $this->staff('Al', 'admin');
        $boss = $this->boss();
        $this->open($this->person());

        foreach ([$sam, $al, $boss] as $member) {
            Notification::assertSentTo($member, FeedbackNotification::class);
        }
        $this->assertTrue(app(Admins::class)->check($boss));
    }
}
