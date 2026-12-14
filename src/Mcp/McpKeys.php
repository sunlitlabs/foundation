<?php

namespace Sunlit\Foundation\Mcp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Laravel\Passport\Passport;
use Sunlit\Foundation\Settings\SettingsStore;
use Throwable;

/**
 * The OAuth signing keys. Keys from the environment or storage/oauth-*.key are used as before.
 * An install with neither gets a pair made on first use and kept, encrypted, in the settings
 * table, so turning sign-in on needs no command and survives hosts with a throwaway disk.
 *
 * @internal
 */
final class McpKeys
{
    private const SETTING = 'foundation.mcp.keys';

    public static function ensure(): void
    {
        if (self::provided()) {
            return;
        }

        $keys = self::stored();

        if ($keys === null) {
            $keys = Cache::lock(self::SETTING, 30)->block(20, fn () => self::stored() ?? self::generate());
        }

        config(['passport.private_key' => $keys['private'], 'passport.public_key' => $keys['public']]);
    }

    /** Are there keys already, from config (the environment) or files in storage? */
    public static function provided(): bool
    {
        return (filled(config('passport.private_key')) || file_exists(Passport::keyPath('oauth-private.key')))
            && (filled(config('passport.public_key')) || file_exists(Passport::keyPath('oauth-public.key')));
    }

    /** @return array{private: string, public: string}|null */
    private static function stored(): ?array
    {
        $settings = app(SettingsStore::class);
        $settings->flush();
        $value = $settings->get(self::SETTING);

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return json_decode(Crypt::decryptString($value), true, 4, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            report($e); // APP_KEY changed: make new keys, which signs connected apps out

            return null;
        }
    }

    /** @return array{private: string, public: string} */
    private static function generate(): array
    {
        // phpseclib comes with Passport, and works where openssl has no config file (Windows).
        $rsa = class_exists(\phpseclib4\Crypt\RSA::class) ? \phpseclib4\Crypt\RSA::class : \phpseclib3\Crypt\RSA::class;
        $key = $rsa::createKey(4096);
        $keys = ['private' => (string) $key, 'public' => (string) $key->getPublicKey()];

        app(SettingsStore::class)->set(self::SETTING, Crypt::encryptString(json_encode($keys)));

        return $keys;
    }
}
