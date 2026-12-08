<?php

namespace Sunlit\Foundation\Feedback;

use DomainException;

/**
 * Thrown when a ticket change is not allowed (a closed ticket, too many reports, a file that is
 * not accepted). The message is written for people and safe to show.
 */
class TicketException extends DomainException {}
