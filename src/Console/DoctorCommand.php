<?php

namespace Sunlit\Foundation\Console;

use Illuminate\Console\Command;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Doctor\Result;

class DoctorCommand extends Command
{
    protected $signature = 'foundation:doctor {--json : Print the results as JSON}';

    protected $description = 'Check that this install is healthy (key, database, migrations, storage, queue, setup)';

    public function handle(Doctor $doctor): int
    {
        $results = $doctor->run();

        if ($this->option('json')) {
            $this->line(json_encode(array_map(fn (Result $r) => ['status' => $r->status, 'message' => $r->message], $results), JSON_PRETTY_PRINT));
        } else {
            foreach ($results as $name => $result) {
                $mark = match ($result->status) {
                    Result::OK => '<fg=green>ok  </>',
                    Result::WARN => '<fg=yellow>warn</>',
                    default => '<fg=red>FAIL</>',
                };
                $this->line(sprintf('  %s  %-26s %s', $mark, $name, $result->message));
            }
        }

        return collect($results)->contains(fn (Result $r) => $r->status === Result::FAIL) ? self::FAILURE : self::SUCCESS;
    }
}
