<?php

namespace Sunlit\Foundation\Console;

use Illuminate\Console\Command;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\Tickets;

/**
 * Daily housekeeping for feedback: close tickets that went quiet after being resolved or after the
 * person was asked something, then remove old screenshots and technical details and tickets that were
 * deleted long ago. The limits are foundation.feedback.retention. Scheduled automatically.
 */
class FeedbackTidyCommand extends Command
{
    protected $signature = 'foundation:feedback-tidy';

    protected $description = 'Close quiet tickets and remove old screenshots, details and deleted tickets';

    public function handle(Feedback $feedback, Tickets $tickets): int
    {
        if (! $feedback->enabled()) {
            $this->line('Feedback is not turned on.');

            return self::SUCCESS;
        }

        $closed = $tickets->autoClose();
        $pruned = $tickets->prune();

        $this->info("Closed {$closed} quiet ticket(s); cleared details from {$pruned['cleared']}; removed {$pruned['purged']} deleted ticket(s).");

        return self::SUCCESS;
    }
}
