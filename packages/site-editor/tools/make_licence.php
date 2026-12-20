<?php
/**
 * Makes an Effiqx Site Editor licence key for one customer website. For Effiqx use only.
 *
 *   php make_licence.php --key-file /path/effiqx-licence-private-key.txt \
 *       --customer "Smith Plumbing" --domain smithplumbing.com.au [--domain other.com] \
 *       [--expires 2027-12-31] [--plan standard]
 *
 * --expires defaults to one year from today. Use --expires never for a key with no end date.
 * Each key is also added to licence-register.csv next to the private key file.
 * The private key must never be put on a website, in a repository or in an email.
 */
if (PHP_SAPI !== 'cli') exit("Run this from a command line.\n");
if (!function_exists('sodium_crypto_sign_detached')) exit("This PHP has no sodium extension.\n");

$opts = getopt('', ['key-file:', 'customer:', 'domain:', 'expires:', 'plan:']);
if (empty($opts['key-file']) || empty($opts['customer']) || empty($opts['domain'])) {
    exit("Usage: php make_licence.php --key-file FILE --customer NAME --domain DOMAIN [--domain DOMAIN] [--expires YYYY-MM-DD|never] [--plan NAME]\n");
}
$lines = file($opts['key-file'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$secret = base64_decode(trim(end($lines)), true);
if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) exit("That is not a valid private key file.\n");

$domains = array_values(array_unique(array_map(function ($d) {
    $d = strtolower(trim($d));
    $d = preg_replace('#^https?://#', '', $d);
    return rtrim(preg_replace('#/.*$#', '', $d), '.');
}, (array)$opts['domain'])));
foreach ($domains as $d) {
    if (!preg_match('/^(\*\.)?[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d)) exit("Not a domain: $d\n");
}
$expires = $opts['expires'] ?? date('Y-m-d', strtotime('+1 year'));
if ($expires === 'never') $expires = null;
elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires)) exit("--expires must look like 2027-12-31, or be never\n");

$payload = json_encode([
    'v' => 1,
    'id' => 'EIX-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3))),
    'customer' => trim($opts['customer']),
    'domains' => $domains,
    'plan' => $opts['plan'] ?? 'standard',
    'issued' => date('Y-m-d'),
    'expires' => $expires,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$b64 = function ($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); };
$key = $b64($payload) . '.' . $b64(sodium_crypto_sign_detached($payload, $secret));

$data = json_decode($payload, true);
$reg = dirname(realpath($opts['key-file'])) . '/licence-register.csv';
$new = !is_file($reg);
$fh = fopen($reg, 'a');
if ($new) fputcsv($fh, ['Licence number', 'Customer', 'Websites', 'Plan', 'Issued', 'Ends', 'Key']);
fputcsv($fh, [$data['id'], $data['customer'], implode(' ', $domains), $data['plan'], $data['issued'], $expires ?? 'never', $key]);
fclose($fh);

echo "Licence {$data['id']} for {$data['customer']} (" . implode(', ', $domains) . "), ends " . ($expires ?? 'never') . ":\n\n$key\n\nAdded to $reg\n";
