<?php

namespace Sunlit\Foundation\Sms;

use Illuminate\Support\Manager;
use Sunlit\Foundation\Sms\Contracts\SmsProvider;
use Sunlit\Foundation\Sms\Providers\GatewayProvider;
use Sunlit\Foundation\Sms\Providers\LogProvider;
use Sunlit\Foundation\Sms\Providers\SwitchboardProvider;
use Sunlit\Foundation\Sms\Providers\TwilioProvider;

/**
 * Builds the configured SMS provider. Add another service without touching the package:
 * app(SmsManager::class)->extend('vonage', fn ($app) => new VonageProvider(...)).
 *
 * @method SmsProvider driver(?string $driver = null)
 */
class SmsManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return (string) $this->config->get('foundation.sms.driver', 'log');
    }

    public function provider(?string $driver = null): SmsProvider
    {
        return $this->driver($driver);
    }

    protected function createLogDriver(): SmsProvider
    {
        return new LogProvider((array) $this->config->get('foundation.sms.log', []));
    }

    protected function createTwilioDriver(): SmsProvider
    {
        return new TwilioProvider((array) $this->config->get('foundation.sms.twilio', []));
    }

    protected function createSwitchboardDriver(): SmsProvider
    {
        $config = (array) $this->config->get('foundation.sms.switchboard', []);

        return new SwitchboardProvider(new SwitchboardClient($config), $config);
    }

    protected function createGatewayDriver(): SmsProvider
    {
        return new GatewayProvider;
    }
}
