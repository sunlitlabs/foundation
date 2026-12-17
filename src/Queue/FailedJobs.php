<?php

namespace Sunlit\Foundation\Queue;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Throwable;

/**
 * The queue's failed jobs, through Laravel's failer, so any failed-job driver works. Payloads are
 * read only to name the job class and are never handed out.
 */
class FailedJobs
{
    /**
     * Ids, newest first; null when there is nowhere to read them from (no failed_jobs table, say).
     *
     * @return list<string>|null
     */
    public function ids(): ?array
    {
        try {
            return array_map('strval', array_values(app('queue.failer')->ids()));
        } catch (Throwable) {
            return null;
        }
    }

    public function count(): int
    {
        return count($this->ids() ?? []);
    }

    /**
     * @param  list<string>  $ids
     * @return list<array{id: string, failed_at: ?Carbon, queue: string, job: string, error: string}>
     */
    public function describe(array $ids): array
    {
        $rows = [];

        foreach ($ids as $id) {
            if ($job = app('queue.failer')->find($id)) {
                $rows[] = [
                    'id' => $id,
                    'failed_at' => $this->time($job->failed_at ?? null),
                    'queue' => (string) ($job->queue ?? ''),
                    'job' => (string) (json_decode((string) ($job->payload ?? ''), true)['displayName'] ?? __('Unknown job')),
                    'error' => Str::limit(trim(Str::before((string) ($job->exception ?? ''), "\n")), 300),
                ];
            }
        }

        return $rows;
    }

    /** Put one job back on its queue. False when it is gone or cannot be queued again. */
    public function retry(string $id): bool
    {
        try {
            if (! app('queue.failer')->find($id)) {
                return false;
            }

            return Artisan::call('queue:retry', ['id' => [$id]]) === 0;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    public function delete(string $id): bool
    {
        return (bool) app('queue.failer')->forget($id);
    }

    public function clear(): void
    {
        app('queue.failer')->flush();
    }

    private function time(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value)
            ? Carbon::createFromTimestamp((int) $value, (string) config('app.timezone'))
            : Carbon::parse($value);
    }
}
