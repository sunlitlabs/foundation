<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Contracts\View\View;
use Sunlit\Foundation\Legal\Legal;

/**
 * The generic privacy policy and SMS terms. Publish the views (tag foundation-views) to edit
 * the wording; the company, contact and dates come from config('foundation.legal').
 */
class LegalController
{
    public function privacy(Legal $legal): View
    {
        return view('foundation::legal.privacy', $legal->viewData());
    }

    public function smsTerms(Legal $legal): View
    {
        return view('foundation::legal.sms-terms', $legal->viewData());
    }
}
