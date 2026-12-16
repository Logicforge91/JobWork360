<?php

namespace App\Modules\Tenancy\Domain;

/** RFC 4226/6238 SHA-1 interoperability; 30-second steps, six digits. */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function encode(string $bytes): string
    {
        $out = '';
        $buffer = 0;
        $bits = 0;
        foreach (str_split($bytes) as $b) {
            $buffer = ($buffer << 8) | ord($b);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $out .= self::ALPHABET[($buffer >> $bits) & 31];
            }
            $buffer &= (1 << $bits) - 1;
        }
        if ($bits) {
            $out .= self::ALPHABET[($buffer << (5 - $bits)) & 31];
        }

        return $out;
    }

    private static function decode(string $secret): string
    {
        if (! preg_match('/^[A-Z2-7]+$/D', $secret)) {
            throw new \InvalidArgumentException('Invalid TOTP key');
        }
        $out = '';
        $buffer = 0;
        $bits = 0;
        foreach (str_split($secret) as $c) {
            $buffer = ($buffer << 5) | strpos(self::ALPHABET, $c);
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $out .= chr(($buffer >> $bits) & 255);
            }
            $buffer &= (1 << $bits) - 1;
        }

        return $out;
    }

    public static function generateSecret(): string
    {
        return self::encode(random_bytes(20));
    }

    public static function code(string $secret, int $step, int $digits = 6): string
    {
        $hash = hash_hmac('sha1', pack('N2', intdiv($step, 4294967296), $step % 4294967296), self::decode($secret), true);
        $offset = ord($hash[19]) & 15;
        $n = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($n % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function match(string $secret, string $code, ?int $lastStep = null, ?int $now = null): ?int
    {
        if (! preg_match('/^[0-9]{6}$/D', $code)) {
            return null;
        }
        $step = intdiv($now ?? time(), 30);
        foreach ([$step, $step - 1, $step + 1] as $candidate) {
            if ($candidate >= 0 && ($lastStep === null || $candidate > $lastStep) && hash_equals(self::code($secret, $candidate), $code)) {
                return $candidate;
            }
        }

        return null;
    }
}
