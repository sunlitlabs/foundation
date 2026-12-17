<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Sunlit\Foundation\Queue\FailedJobs;

/** Retry and delete failed queue jobs from the Admin page (ability queue.manage). */
class FailedJobsController extends Controller
{
    public function retry(FailedJobs $jobs, string $job): RedirectResponse
    {
        return $jobs->retry($job)
            ? back()->with('status', __('The job is back on the queue.'))
            : back()->withErrors(['queue' => __('That job could not be retried. It may be gone already; if not, the log says why.')]);
    }

    public function retryAll(FailedJobs $jobs): RedirectResponse
    {
        $results = array_map($jobs->retry(...), $jobs->ids() ?? []);
        $done = count(array_filter($results));
        $left = count($results) - $done;

        $response = back()->with('status', trans_choice(':count job is back on the queue.|:count jobs are back on the queue.', $done));

        return $left === 0 ? $response : $response->withErrors(['queue' => trans_choice(':count job could not be retried; the log says why.|:count jobs could not be retried; the log says why.', $left)]);
    }

    public function destroy(FailedJobs $jobs, string $job): RedirectResponse
    {
        return $jobs->delete($job)
            ? back()->with('status', __('The failed job is deleted.'))
            : back()->withErrors(['queue' => __('That job is gone already.')]);
    }

    public function clear(FailedJobs $jobs): RedirectResponse
    {
        $jobs->clear();

        return back()->with('status', __('All failed jobs are deleted.'));
    }
}
