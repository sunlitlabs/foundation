<?php

namespace Sunlit\Foundation\Sms\Contracts;

use Illuminate\Http\Request;
use Sunlit\Foundation\Sms\Sms;
use Symfony\Component\HttpFoundation\Response;

/**
 * A provider whose webhook carries more than texts (consent changes, say). The inbound controller
 * offers it each verified request first; returning a response means the request was an event and is
 * done, null means carry on and parse it as a text.
 */
interface HandlesInboundEvents
{
    public function handleEvent(Request $request, Sms $sms): ?Response;
}
