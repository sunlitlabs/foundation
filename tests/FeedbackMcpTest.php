<?php

namespace Sunlit\Foundation\Tests;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Sunlit\Foundation\Feedback\Mcp\AccountNotes;
use Sunlit\Foundation\Feedback\Mcp\AddPersonNote;
use Sunlit\Foundation\Feedback\Mcp\AddTicketNote;
use Sunlit\Foundation\Feedback\Mcp\AssignTicket;
use Sunlit\Foundation\Feedback\Mcp\FeedbackTool;
use Sunlit\Foundation\Feedback\Mcp\GetTicket;
use Sunlit\Foundation\Feedback\Mcp\ListTickets;
use Sunlit\Foundation\Feedback\Mcp\ReplyToTicket;
use Sunlit\Foundation\Feedback\Mcp\SetTicketStatus;
use Sunlit\Foundation\Feedback\Mcp\TicketStats;
use Sunlit\Foundation\Feedback\Mcp\UpdateTicket;
use Sunlit\Foundation\Feedback\Models\AccountNote;
use Sunlit\Foundation\Foundation;

class FeedbackMcpTest extends FeedbackTestCase
{
    /** @param  array<string, mixed>  $arguments */
    private function tool(FeedbackTool $tool, User $as, array $arguments = []): Response|ResponseFactory
    {
        $this->actingAs($as);

        return $tool->handle(new Request($arguments));
    }

    /** @return array<string, mixed> */
    private function data(Response|ResponseFactory $response): array
    {
        $this->assertNotInstanceOf(Response::class, $response, 'expected data, got an error');

        return $response->getStructuredContent();
    }

    public function test_the_app_gets_the_tools_to_put_on_its_server(): void
    {
        $tools = Foundation::mcpTools();

        $this->assertContains(ListTickets::class, $tools);
        $this->assertContains(AddPersonNote::class, $tools);
        $this->assertCount(10, $tools);

        config(['foundation.feedback.enabled' => false]);
        $this->assertSame([], Foundation::mcpTools());
    }

    public function test_tools_are_listed_only_to_roles_that_may_use_them(): void
    {
        $this->actingAs($this->staff('Sam', 'support'));
        $request = new Request;

        $this->assertTrue((new ListTickets)->shouldRegister($request));
        $this->assertTrue((new ReplyToTicket)->shouldRegister($request));
        $this->assertFalse((new UpdateTicket)->shouldRegister($request), 'managing needs more than support');

        $this->actingAs($this->staff('Al', 'admin'));
        $this->assertTrue((new UpdateTicket)->shouldRegister($request));

        $this->actingAs($this->person());
        $this->assertFalse((new ListTickets)->shouldRegister($request));
    }

    public function test_a_person_without_a_role_is_refused_at_call_time_too(): void
    {
        $pat = $this->person();
        $this->open($pat);

        $response = $this->tool(new ListTickets, $pat);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertTrue($response->isError());
    }

    public function test_support_lists_reads_replies_and_closes_through_the_tools(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $ticket = $this->open($pat, ['body' => 'Printer is offline. Please help.']);

        $listed = $this->data($this->tool(new ListTickets, $sam));
        $this->assertSame($ticket->number, $listed['tickets'][0]['number']);
        $this->assertSame('Pat', $listed['tickets'][0]['person']);

        $got = $this->data($this->tool(new GetTicket, $sam, ['number' => $ticket->number]));
        $this->assertSame('Printer is offline. Please help.', $got['body']);

        $reply = $this->data($this->tool(new ReplyToTicket, $sam, ['number' => $ticket->number, 'body' => 'Restart it.', 'status' => 'waiting']));
        $this->assertSame('waiting', $reply['status']);
        $this->assertSame('reply', $ticket->messages()->where('is_staff', true)->first()->kind);
        $this->assertSame('mcp', $ticket->messages()->where('kind', 'reply')->first()->via);

        $this->tool(new AddTicketNote, $sam, ['number' => $ticket->number, 'body' => 'Driver issue']);
        $this->assertSame(1, $ticket->messages()->where('kind', 'note')->count());

        $status = $this->data($this->tool(new SetTicketStatus, $sam, ['number' => $ticket->number, 'status' => 'resolved']));
        $this->assertSame('resolved', $status['status']);

        $assigned = $this->data($this->tool(new AssignTicket, $sam, ['number' => $ticket->number, 'assignee' => 'me']));
        $this->assertSame('Sam', $assigned['assigned_to']);
    }

    public function test_unknown_tickets_and_bad_statuses_are_plain_errors(): void
    {
        $sam = $this->staff();

        $this->assertTrue($this->tool(new GetTicket, $sam, ['number' => 999])->isError());
        $this->assertTrue($this->tool(new ReplyToTicket, $sam, ['number' => 999, 'body' => 'x'])->isError());

        $ticket = $this->open($this->person());
        $this->tool(new SetTicketStatus, $sam, ['number' => $ticket->number, 'status' => 'not-a-status']);
        $this->assertSame('open', $ticket->fresh()->status);
    }

    public function test_only_managers_change_priority_and_tags(): void
    {
        $ticket = $this->open($this->person());

        $this->assertTrue($this->tool(new UpdateTicket, $this->staff('Sam', 'support'), ['number' => $ticket->number, 'priority' => 'urgent'])->isError());

        $updated = $this->data($this->tool(new UpdateTicket, $this->staff('Al', 'admin'), ['number' => $ticket->number, 'priority' => 'urgent', 'tags' => ['VIP']]));
        $this->assertSame('urgent', $updated['priority']);
        $this->assertSame(['vip'], $updated['tags']);
    }

    public function test_notes_about_a_person_can_be_read_and_added_by_the_team(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $this->open($pat);

        $this->tool(new AddPersonNote, $sam, ['user_id' => (string) $pat->id, 'body' => 'Calls on Tuesdays', 'pinned' => true]);
        $this->assertSame(1, AccountNote::query()->count());

        $notes = $this->data($this->tool(new AccountNotes, $sam, ['user_id' => (string) $pat->id]));
        $this->assertSame('Calls on Tuesdays', $notes['notes'][0]['body']);
        $this->assertCount(1, $notes['tickets']);
    }

    public function test_stats_describe_the_queue(): void
    {
        $pat = $this->person();
        $sam = $this->staff();
        $a = $this->open($pat);
        $this->open($pat, ['body' => 'Another']);
        $this->tickets()->reply($a, $sam, 'Hi');

        $stats = $this->data($this->tool(new TicketStats, $sam));

        $this->assertSame(2, $stats['waiting_for_the_team']);
        $this->assertSame(2, $stats['by_type']['support']);
        $this->assertNotNull($stats['average_hours_to_first_answer']);
    }
}
