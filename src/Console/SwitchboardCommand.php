<?php

namespace Sunlit\Foundation\Console;

use Illuminate\Console\Command;
use Sunlit\Foundation\Sms\SwitchboardSetup;

class SwitchboardCommand extends Command
{
    protected $signature = 'foundation:switchboard {--sync : Send this app\'s name, purpose, site, terms and privacy pages to Switchboard} {--reconcile : Catch up on YES and STOP replies whose webhook was lost}';

    protected $description = 'Check the connection to Switchboard, and tell it how this app is presented to the people it texts';

    private function reconcile(): int
    {
        $result = SwitchboardSetup::reconcile();

        $this->line(sprintf('Checked %d: %d confirmed, %d opted out here.', $result['checked'], $result['confirmed'], $result['opted_out']));

        if ($result['attention'] !== []) {
            $this->warn('Confirmed here but not agreed in Switchboard (left alone): '.implode(', ', $result['attention']));
        }

        if ($result['unreachable'] > 0) {
            $this->error($result['unreachable'].' could not be checked: Switchboard did not answer.');
        }

        return $result['unreachable'] > 0 && $result['checked'] === 0 ? self::FAILURE : self::SUCCESS;
    }

    public function handle(): int
    {
        if (! SwitchboardSetup::enabled()) {
            $this->warn('SMS_DRIVER is not "switchboard", so texts do not go through Switchboard.');

            return self::FAILURE;
        }

        if ($this->option('reconcile')) {
            return $this->reconcile();
        }

        $result = SwitchboardSetup::doctor();
        $this->line('  '.strtoupper($result->status).'  '.$result->message);

        if ($result->status === 'fail') {
            return self::FAILURE;
        }

        $this->newLine();
        $this->line('  In Switchboard (Apps), set this app\'s callback URL to:');
        $this->line('    '.SwitchboardSetup::callbackUrl());
        $this->line('  and its callback secret to the value of SWITCHBOARD_CALLBACK_SECRET here.');

        $branding = array_filter(SwitchboardSetup::branding(), fn ($value) => $value !== null);

        if (! $this->option('sync')) {
            $this->newLine();
            $this->line('  People are told this about the app (run with --sync to send it):');
            foreach ($branding as $key => $value) {
                $this->line(sprintf('    %-13s %s', $key, $value));
            }

            return self::SUCCESS;
        }

        $profile = SwitchboardSetup::client()->updateProfile($branding);
        if ($profile === null) {
            $this->error('Switchboard refused the update.');

            return self::FAILURE;
        }

        $this->info('Sent: '.implode(', ', array_keys($branding)));

        // Switchboard silently drops fields it does not know yet; its answer shows what it kept.
        $ignored = array_values(array_filter(array_keys($branding), fn ($key) => ! array_key_exists($key, $profile)));
        if ($ignored !== []) {
            $this->warn('This Switchboard did not keep: '.implode(', ', $ignored).'. It needs updating before people can see those pages.');
        }

        return self::SUCCESS;
    }
}
