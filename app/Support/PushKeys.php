<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Clés VAPID des notifications push. Priorité au .env (VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY) ;
 * sinon elles sont créées une fois et gardées dans les paramètres : rien à configurer par instance.
 * Ne jamais les régénérer : tous les abonnements existants deviendraient invalides.
 */
final class PushKeys
{
    /** @return array{publicKey: string, privateKey: string}|null */
    public static function get(): ?array
    {
        $public = config('vapid.public_key') ?: Setting::get('vapid_public_key');
        $private = config('vapid.private_key') ?: Setting::get('vapid_private_key');

        if ($public && $private) {
            return ['publicKey' => $public, 'privateKey' => $private];
        }

        $keys = self::create();
        if (! $keys) {
            return null;
        }

        Setting::set('vapid_public_key', $keys['publicKey']);
        Setting::set('vapid_private_key', $keys['privateKey']);
        Setting::clearCache();

        return $keys;
    }

    /**
     * Paire P-256 au format VAPID (base64url) : clé publique = point non compressé (65 octets),
     * clé privée = scalaire d (32 octets).
     */
    private static function create(): ?array
    {
        $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
        // Windows (poste de dev) : OpenSSL ne trouve pas sa configuration tout seul
        $conf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (PHP_OS_FAMILY === 'Windows' && is_file($conf)) {
            $options['config'] = $conf;
        }

        $key = openssl_pkey_new($options);
        $ec = $key ? (openssl_pkey_get_details($key)['ec'] ?? null) : null;
        if (! $ec) {
            report(new \RuntimeException('Clés VAPID : génération OpenSSL impossible ('.openssl_error_string().')'));

            return null;
        }

        $pad = fn (string $bin) => str_pad($bin, 32, "\0", STR_PAD_LEFT);
        $b64 = fn (string $bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

        return [
            'publicKey' => $b64("\x04".$pad($ec['x']).$pad($ec['y'])),
            'privateKey' => $b64($pad($ec['d'])),
        ];
    }

    public static function publicKey(): ?string
    {
        return self::get()['publicKey'] ?? null;
    }
}
