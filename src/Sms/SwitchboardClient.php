<?php

namespace Sunlit\Foundation\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The client API of a Switchboard install (the homelab's shared messaging service), seen from one
 * app. The app authenticates with its own token; people only ever see the app's name and pages.
 * Failures are logged and reported as false or null, never thrown, like every SMS provider.
 */
final class SwitchboardClient
{
    /** @param array<string, mixed> $config */
    public function __construct(private array $config) {}

    public function configured(): bool
    {
        return filled($this->config['url'] ?? null) && filled($this->config['token'] ?? null);
    }

    /** This app's registration: its slug and how it is presented in texts. Null when it cannot be reached. */
    public function profile(): ?array
    {
        $response = $this->call('get', 'client');

        return $response?->successful() ? (array) $response->json() : null;
    }

    /**
     * Set how this app is presented to the people it texts.
     *
     * @param  array<string, string|null>  $fields  program_name, purpose, site_url, terms_url, privacy_url
     * @return array<string, mixed>|null the profile as Switchboard now holds it
     */
    public function updateProfile(array $fields): ?array
    {
        $response = $this->call('patch', 'client', $fields);

        return $response?->successful() ? (array) $response->json() : null;
    }

    /**
     * A text to a number that has agreed. Switchboard refuses anyone else.
     *
     * @param  array<string, mixed>  $extra  reference, listen, channel_options
     */
    public function sendMessage(string $phone, string $body, array $extra = []): bool
    {
        $response = $this->call('post', 'messages', ['to' => $this->address($phone), 'body' => $body] + array_filter($extra, fn ($value) => $value !== null));

        return $this->accepted($response, 'message', $phone);
    }

    /**
     * Ask a number to agree, with the app's own words (which carry its confirmation link) and the
     * evidence of how the person signed up (the box they ticked, terms and privacy pages, IP).
     * Returns Switchboard's answer (requested, agreed or opted_out), or null when it refused.
     *
     * @param  array<string, mixed>  $evidence
     */
    public function requestConsent(string $phone, string $body, array $evidence): ?string
    {
        $response = $this->call('post', 'consent', ['to' => $this->address($phone), 'body' => $body, 'evidence' => $evidence]);

        return $this->accepted($response, 'consent request', $phone) ? (string) ($response->json('status') ?: 'requested') : null;
    }

    /**
     * Where Switchboard says this app's consent for a number stands: status (agreed, pending, opted_out
     * or none), since, via and asked_by_you. Null when it cannot be asked.
     *
     * @return array<string, mixed>|null
     */
    public function consentStatus(string $phone): ?array
    {
        $response = $this->call('get', 'consent', ['to' => $this->address($phone)]);

        return $response?->successful() ? (array) $response->json() : null;
    }

    /**
     * Tell Switchboard the person agreed on the app's own page.
     *
     * @param  array<string, mixed>  $evidence
     */
    public function confirmConsent(string $phone, string $via, array $evidence = []): bool
    {
        $response = $this->call('post', 'consent/confirm', ['to' => $this->address($phone), 'via' => $via, 'evidence' => $evidence]);

        return $this->accepted($response, 'consent confirmation', $phone);
    }

    /**
     * Tell Switchboard whose number this is (one way: it never sends contacts back).
     *
     * @param  array<string, string>  $contact  name, and email when the app shares it
     */
    public function syncContact(string $phone, array $contact): bool
    {
        $response = $this->call('put', 'contacts', ['address' => $this->address($phone)] + $contact);

        return $this->accepted($response, 'contact', $phone);
    }

    /** Stop listening for replies (a one-off listener that has done its job). Failing is harmless: it expires anyway. */
    public function endListener(int $id): bool
    {
        return (bool) $this->call('delete', 'listeners/'.$id)?->successful();
    }

    /** Remove what this app told Switchboard about the number (its consent history stays). */
    public function forgetContact(string $phone): bool
    {
        $response = $this->call('delete', 'contacts', ['address' => $this->address($phone)]);

        return $this->accepted($response, 'contact removal', $phone);
    }

    /**
     * Forget this app's agreement for a number the person turned texts off for in the app. Only this
     * app's: STOP stays Switchboard's, per number. An older Switchboard that has no such call
     * answers 404 or 405, which is fine: the app's own record already refuses texts.
     */
    public function revokeConsent(string $phone): bool
    {
        $response = $this->call('delete', 'consent', ['to' => $this->address($phone)]);

        if (in_array($response?->status(), [404, 405], true)) {
            return false;
        }

        return $this->accepted($response, 'consent withdrawal', $phone);
    }

    public function address(string $phone): string
    {
        return 'sms:'.$phone;
    }

    /** The number inside a Switchboard address ("sms:+15555550100"), or null for another channel. */
    public static function phoneFrom(?string $address): ?string
    {
        $address = (string) $address;

        if (str_contains($address, ':')) {
            [$channel, $address] = explode(':', $address, 2);
            if ($channel !== 'sms') {
                return null;
            }
        }

        return PhoneNumber::normalize($address);
    }

    private function accepted(?Response $response, string $what, string $phone): bool
    {
        if ($response?->successful()) {
            return true;
        }

        Log::warning("Switchboard refused a {$what}.", [
            'to' => PhoneNumber::mask($phone),
            'status' => $response?->status(),
            'reason' => $response?->json('message'),
        ]);

        return false;
    }

    /** @param  array<string, mixed>  $data */
    private function call(string $method, string $path, array $data = []): ?Response
    {
        if (! $this->configured()) {
            Log::warning('Switchboard is not set up: SWITCHBOARD_URL and SWITCHBOARD_TOKEN are needed.');

            return null;
        }

        try {
            return $this->request()->{$method}($path, $data);
        } catch (ConnectionException $exception) {
            Log::warning('Switchboard could not be reached.', ['error' => $exception->getMessage()]);

            return null;
        }
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->config['url'], '/').'/api/v1/')
            ->withToken((string) $this->config['token'])
            ->acceptJson()
            ->asJson()
            ->timeout((int) ($this->config['timeout'] ?? 10));
    }
}
