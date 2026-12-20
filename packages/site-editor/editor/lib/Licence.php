<?php
/**
 * Licence keys: each customer website gets a key signed by Effiqx for its domain(s).
 * Without a valid key the editor still opens, but saving is turned off. The live website
 * itself is never affected.
 *
 * Key format: base64url(JSON payload) "." base64url(Ed25519 signature of the payload).
 * Payload: {"v":1,"id":"...","customer":"...","domains":["example.com"],"plan":"standard",
 *           "issued":"2026-12-20","expires":"2027-12-20" or null}
 *
 * Keys are made with tools/make_licence.php and the private signing key, which Effiqx keeps
 * and which is never part of this package.
 */
final class Licence
{
    const PUBLIC_KEY = '1gx3Lg2d8YVi9hsaH5dCy3+lHaJSyFOwab3jc3QpcQM=';
    const GRACE_DAYS = 14;

    /** The key in use: editor/licence.key (shipped with an install), else the one saved in Settings. */
    public static function key(): string
    {
        $f = App::$editorDir . '/licence.key';
        if (is_file($f)) return trim((string)file_get_contents($f));
        return trim((string)(App::$settings['licence_key'] ?? ''));
    }

    public static function fromFile(): bool { return is_file(App::$editorDir . '/licence.key'); }

    /** Decode and check a key's signature. Returns the payload or null. */
    public static function decode(string $key): ?array
    {
        $key = preg_replace('/\s+/', '', $key);
        if (!preg_match('/^([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)$/', $key, $m)) return null;
        $payload = self::b64($m[1]);
        $sig = self::b64($m[2]);
        if ($payload === null || $sig === null || strlen($sig) !== 64) return null;
        if (!self::verify($sig, $payload)) return null;
        $data = json_decode($payload, true);
        return is_array($data) && ($data['v'] ?? 0) === 1 ? $data : null;
    }

    private static $checked = [];

    /** Signature check: uses PHP's sodium extension when the host has it, else the built-in checker. */
    private static function verify(string $sig, string $payload): bool
    {
        $id = sha1($sig . $payload);
        if (isset(self::$checked[$id])) return self::$checked[$id];
        $pk = base64_decode(self::PUBLIC_KEY);
        if (function_exists('sodium_crypto_sign_verify_detached')) {
            $ok = sodium_crypto_sign_verify_detached($sig, $payload, $pk);
        } else {
            require_once __DIR__ . '/Ed25519.php';
            $ok = Ed25519::verify($sig, $payload, $pk);
        }
        return self::$checked[$id] = $ok;
    }

    private static function b64(string $s): ?string
    {
        $d = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        return $d === false ? null : $d;
    }

    public static function host(): string
    {
        $h = strtolower((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
        return preg_replace('/:\d+$/', '', $h);
    }

    public static function domainMatches(string $host, array $domains): bool
    {
        $bare = preg_replace('/^www\./', '', $host);
        foreach ($domains as $d) {
            $d = strtolower(trim($d));
            if ($d === $host || $d === $bare || 'www.' . $d === $host) return true;
            if (strpos($d, '*.') === 0 && substr($host, -strlen($d) + 1) === substr($d, 1)) return true;
        }
        return false;
    }

    /**
     * Status for this website:
     * ['state' => 'valid'|'grace'|'expired'|'missing'|'invalid'|'wrong-domain'|'unavailable', 'canSave' => bool, 'message' => ..., 'licence' => payload|null]
     */
    public static function status(): array
    {
        $host = self::host();
        // Working on a copy on your own computer is always allowed.
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true) || substr($host, -6) === '.local' || substr($host, -5) === '.test') {
            return ['state' => 'valid', 'canSave' => true, 'message' => 'Test copy on this computer: no licence needed.', 'licence' => null];
        }
        $key = self::key();
        if ($key === '') return ['state' => 'missing', 'canSave' => false, 'licence' => null,
            'message' => 'This editor has no licence key yet, so saving is turned off. An admin can add the key in Settings.'];
        if (!function_exists('sodium_crypto_sign_verify_detached') && PHP_INT_SIZE < 8) {
            return ['state' => 'unavailable', 'canSave' => true, 'licence' => null,
                    'message' => 'This server cannot check licence keys (32-bit PHP without the sodium extension). Saving is allowed. In cPanel, open Select PHP Version, then Extensions, and tick sodium.'];
        }
        $lic = self::decode($key);
        if (!$lic) return ['state' => 'invalid', 'canSave' => false, 'licence' => null,
            'message' => 'The licence key is not valid, so saving is turned off. Check it was copied in full, or contact Effiqx.'];
        if (!self::domainMatches($host, (array)($lic['domains'] ?? []))) {
            return ['state' => 'wrong-domain', 'canSave' => false, 'licence' => $lic,
                    'message' => 'The licence key is for ' . implode(', ', (array)$lic['domains']) . ', not ' . $host . ', so saving is turned off. Contact Effiqx to move the licence.'];
        }
        $exp = $lic['expires'] ?? null;
        if ($exp) {
            $end = strtotime($exp . ' 23:59:59');
            $days = (int)floor(($end - time()) / 86400);
            if ($days < -self::GRACE_DAYS) return ['state' => 'expired', 'canSave' => false, 'licence' => $lic,
                'message' => 'The editor licence ended on ' . date('j M Y', $end) . ', so saving is turned off. Contact Effiqx to renew.'];
            if ($days < 0) return ['state' => 'grace', 'canSave' => true, 'licence' => $lic,
                'message' => 'The editor licence ended on ' . date('j M Y', $end) . '. Saving stops in ' . ($days + self::GRACE_DAYS + 1) . ' days unless it is renewed. Contact Effiqx.'];
            if ($days <= 30) return ['state' => 'valid', 'canSave' => true, 'licence' => $lic,
                'message' => 'The editor licence renews on ' . date('j M Y', $end) . ' (' . $days . ' days). Contact Effiqx to renew.', 'soon' => true];
        }
        return ['state' => 'valid', 'canSave' => true, 'licence' => $lic,
                'message' => 'Licensed to ' . ($lic['customer'] ?? '') . ($exp ? ' until ' . date('j M Y', strtotime($exp)) : '') . '.'];
    }

    public static function requireSave(): void
    {
        $s = self::status();
        if (!$s['canSave']) { http_response_code(402); throw new RuntimeException($s['message']); }
    }
}
