<?php
/**
 * Ed25519 signature check in plain PHP, for servers without the sodium extension.
 * A port of the verify half of TweetNaCl (public domain, https://tweetnacl.cr.yp.to).
 * Needs 64-bit PHP. Slow-ish (a fraction of a second), so callers should cache the result.
 */
final class Ed25519
{
    private static function gf(array $init = []): array
    {
        $r = array_fill(0, 16, 0);
        foreach ($init as $i => $v) $r[$i] = $v;
        return $r;
    }

    private static function c(): array
    {
        static $c = null;
        if ($c === null) {
            $c = [
                'gf0' => self::gf(), 'gf1' => self::gf([1]),
                'D' => self::gf([0x78a3, 0x1359, 0x4dca, 0x75eb, 0xd8ab, 0x4141, 0x0a4d, 0x0070, 0xe898, 0x7779, 0x4079, 0x8cc7, 0xfe73, 0x2b6f, 0x6cee, 0x5203]),
                'D2' => self::gf([0xf159, 0x26b2, 0x9b94, 0xebd6, 0xb156, 0x8283, 0x149a, 0x00e0, 0xd130, 0xeef3, 0x80f2, 0x198e, 0xfce7, 0x56df, 0xd9dc, 0x2406]),
                'X' => self::gf([0xd51a, 0x8f25, 0x2d60, 0xc956, 0xa7b2, 0x9525, 0xc760, 0x692c, 0xdc5c, 0xfdd6, 0xe231, 0xc0a4, 0x53fe, 0xcd6e, 0x36d3, 0x2169]),
                'Y' => self::gf([0x6658, 0x6666, 0x6666, 0x6666, 0x6666, 0x6666, 0x6666, 0x6666, 0x6666, 0x6666, 0x6666, 0x6666, 0x6666, 0x6666, 0x6666, 0x6666]),
                'I' => self::gf([0xa0b0, 0x4a0e, 0x1b27, 0xc4ee, 0xe478, 0xad2f, 0x1806, 0x2f43, 0xd7a7, 0x3dfb, 0x0099, 0x2b4d, 0xdf0b, 0x4fc1, 0x2480, 0x2b83]),
                'L' => [0xed, 0xd3, 0xf5, 0x5c, 0x1a, 0x63, 0x12, 0x58, 0xd6, 0x9c, 0xf7, 0xa2, 0xde, 0xf9, 0xde, 0x14, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0x10],
            ];
        }
        return $c;
    }

    private static function car(array $o): array
    {
        $c = 1;
        for ($i = 0; $i < 16; $i++) {
            $v = $o[$i] + $c + 65535;
            $c = $v >> 16;
            $o[$i] = $v - ($c << 16);
        }
        $o[0] += $c - 1 + 37 * ($c - 1);
        return $o;
    }

    private static function sel(array &$p, array &$q, int $b): void
    {
        $c = ~($b - 1);
        for ($i = 0; $i < 16; $i++) {
            $t = $c & ($p[$i] ^ $q[$i]);
            $p[$i] ^= $t;
            $q[$i] ^= $t;
        }
    }

    private static function pack25519(array $n): array
    {
        $t = self::car(self::car(self::car($n)));
        $m = array_fill(0, 16, 0);
        for ($j = 0; $j < 2; $j++) {
            $m[0] = $t[0] - 0xffed;
            for ($i = 1; $i < 15; $i++) {
                $m[$i] = $t[$i] - 0xffff - (($m[$i - 1] >> 16) & 1);
                $m[$i - 1] &= 0xffff;
            }
            $m[15] = $t[15] - 0x7fff - (($m[14] >> 16) & 1);
            $b = ($m[15] >> 16) & 1;
            $m[14] &= 0xffff;
            self::sel($t, $m, 1 - $b);
        }
        $o = [];
        for ($i = 0; $i < 16; $i++) { $o[2 * $i] = $t[$i] & 0xff; $o[2 * $i + 1] = ($t[$i] >> 8) & 0xff; }
        return $o;
    }

    private static function neq(array $a, array $b): bool { return self::pack25519($a) !== self::pack25519($b); }
    private static function par(array $a): int { return self::pack25519($a)[0] & 1; }

    private static function unpack25519(array $n): array
    {
        $o = [];
        for ($i = 0; $i < 16; $i++) $o[$i] = $n[2 * $i] + ($n[2 * $i + 1] << 8);
        $o[15] &= 0x7fff;
        return $o;
    }

    private static function A(array $a, array $b): array { $o = []; for ($i = 0; $i < 16; $i++) $o[$i] = $a[$i] + $b[$i]; return $o; }
    private static function Z(array $a, array $b): array { $o = []; for ($i = 0; $i < 16; $i++) $o[$i] = $a[$i] - $b[$i]; return $o; }

    private static function M(array $a, array $b): array
    {
        $t = array_fill(0, 31, 0);
        for ($i = 0; $i < 16; $i++) {
            $ai = $a[$i];
            for ($j = 0; $j < 16; $j++) $t[$i + $j] += $ai * $b[$j];
        }
        for ($i = 0; $i < 15; $i++) $t[$i] += 38 * $t[$i + 16];
        return self::car(self::car(array_slice($t, 0, 16)));
    }

    private static function S(array $a): array { return self::M($a, $a); }

    private static function inv(array $i): array
    {
        $c = $i;
        for ($a = 253; $a >= 0; $a--) { $c = self::S($c); if ($a !== 2 && $a !== 4) $c = self::M($c, $i); }
        return $c;
    }

    private static function pow2523(array $i): array
    {
        $c = $i;
        for ($a = 250; $a >= 0; $a--) { $c = self::S($c); if ($a !== 1) $c = self::M($c, $i); }
        return $c;
    }

    private static function add(array $p, array $q): array
    {
        $k = self::c();
        $a = self::M(self::Z($p[1], $p[0]), self::Z($q[1], $q[0]));
        $b = self::M(self::A($p[0], $p[1]), self::A($q[0], $q[1]));
        $c = self::M(self::M($p[3], $q[3]), $k['D2']);
        $d = self::M($p[2], $q[2]);
        $d = self::A($d, $d);
        $e = self::Z($b, $a); $f = self::Z($d, $c); $g = self::A($d, $c); $h = self::A($b, $a);
        return [self::M($e, $f), self::M($h, $g), self::M($g, $f), self::M($e, $h)];
    }

    private static function cswap(array &$p, array &$q, int $b): void
    {
        for ($i = 0; $i < 4; $i++) self::sel($p[$i], $q[$i], $b);
    }

    private static function pack(array $p): array
    {
        $zi = self::inv($p[2]);
        $tx = self::M($p[0], $zi);
        $ty = self::M($p[1], $zi);
        $r = self::pack25519($ty);
        $r[31] ^= self::par($tx) << 7;
        return $r;
    }

    private static function scalarmult(array $q, array $s): array
    {
        $k = self::c();
        $p = [$k['gf0'], $k['gf1'], $k['gf1'], $k['gf0']];
        for ($i = 255; $i >= 0; $i--) {
            $b = ($s[$i >> 3] >> ($i & 7)) & 1;
            self::cswap($p, $q, $b);
            $q = self::add($q, $p);
            $p = self::add($p, $p);
            self::cswap($p, $q, $b);
        }
        return $p;
    }

    private static function scalarbase(array $s): array
    {
        $k = self::c();
        return self::scalarmult([$k['X'], $k['Y'], $k['gf1'], self::M($k['X'], $k['Y'])], $s);
    }

    private static function modL(array $x): array
    {
        $L = self::c()['L'];
        for ($i = 63; $i >= 32; --$i) {
            $carry = 0;
            for ($j = $i - 32, $k = $i - 12; $j < $k; ++$j) {
                $x[$j] += $carry - 16 * $x[$i] * $L[$j - ($i - 32)];
                $carry = ($x[$j] + 128) >> 8;
                $x[$j] -= $carry << 8;
            }
            $x[$j] += $carry;
            $x[$i] = 0;
        }
        $carry = 0;
        for ($j = 0; $j < 32; $j++) {
            $x[$j] += $carry - ($x[31] >> 4) * $L[$j];
            $carry = $x[$j] >> 8;
            $x[$j] &= 255;
        }
        for ($j = 0; $j < 32; $j++) $x[$j] -= $carry * $L[$j];
        $r = [];
        for ($i = 0; $i < 32; $i++) {
            $x[$i + 1] += $x[$i] >> 8;
            $r[$i] = $x[$i] & 255;
        }
        return $r;
    }

    private static function unpackneg(array $p): ?array
    {
        $k = self::c();
        $r2 = $k['gf1'];
        $r1 = self::unpack25519($p);
        $num = self::S($r1);
        $den = self::M($num, $k['D']);
        $num = self::Z($num, $r2);
        $den = self::A($r2, $den);
        $den2 = self::S($den);
        $den4 = self::S($den2);
        $den6 = self::M($den4, $den2);
        $t = self::M(self::M($den6, $num), $den);
        $t = self::pow2523($t);
        $t = self::M(self::M(self::M($t, $num), $den), $den);
        $r0 = self::M($t, $den);
        $chk = self::M(self::S($r0), $den);
        if (self::neq($chk, $num)) $r0 = self::M($r0, $k['I']);
        $chk = self::M(self::S($r0), $den);
        if (self::neq($chk, $num)) return null;
        if (self::par($r0) === ($p[31] >> 7)) $r0 = self::Z($k['gf0'], $r0);
        return [$r0, $r1, $r2, self::M($r0, $r1)];
    }

    /** True if $sig (64 bytes) is a valid signature of $msg by $pk (32 bytes). */
    public static function verify(string $sig, string $msg, string $pk): bool
    {
        if (PHP_INT_SIZE < 8 || strlen($sig) !== 64 || strlen($pk) !== 32) return false;
        if ((ord($sig[63]) & 224) !== 0) return false;
        $pkb = array_values(unpack('C*', $pk));
        $q = self::unpackneg($pkb);
        if ($q === null) return false;
        $h = array_values(unpack('C*', hash('sha512', substr($sig, 0, 32) . $pk . $msg, true)));
        $h = self::modL($h);
        $p = self::scalarmult($q, $h);
        $q2 = self::scalarbase(array_values(unpack('C*', substr($sig, 32))));
        $t = self::pack(self::add($p, $q2));
        return $t === array_values(unpack('C*', substr($sig, 0, 32)));
    }
}
