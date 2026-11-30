<?php

namespace Sunlit\Foundation\Admin;

use DomainException;

/**
 * Thrown by Admins::grant()/revoke() when the change is not allowed: the app decides admins
 * with its own rule, the account is the last admin, or someone tries to demote themselves.
 * The message is written for people and safe to show.
 */
class CannotChangeAdmin extends DomainException {}
