<?php

namespace App\Services\Security;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;

/**
 * Time-based one-time codes (RFC 6238: SHA-1, 6 digits, 30 seconds), as used
 * by Google Authenticator, Microsoft Authenticator, Authy and the rest.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function newSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($chunk) => self::ALPHABET[bindec($chunk)], str_split($bits, 5)));
    }

    public function code(string $secret, ?int $timestamp = null): string
    {
        return $this->at($secret, intdiv($timestamp ?? time(), 30));
    }

    /**
     * Check a code, allowing one step of clock drift either way. A code that
     * worked once is refused afterwards, so a watched code cannot be replayed.
     */
    public function verify(string $secret, string $code, string $replayKey): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return false;
        }
        $now = intdiv(time(), 30);
        $last = (int) Cache::get('totp-step:'.$replayKey, 0);
        foreach ([0, -1, 1] as $drift) {
            $step = $now + $drift;
            if ($step > $last && hash_equals($this->at($secret, $step), $code)) {
                Cache::put('totp-step:'.$replayKey, $step, 120);

                return true;
            }
        }

        return false;
    }

    public function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?'.http_build_query(['secret' => $secret, 'issuer' => $issuer, 'digits' => 6, 'period' => 30]);
    }

    public function qrSvg(string $uri): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($uri);

        return trim(substr($svg, strpos($svg, "\n") + 1)); // drop the XML declaration
    }

    private function at(string $secret, int $step): string
    {
        $key = $this->decode($secret);
        $hash = hash_hmac('sha1', pack('N2', 0, $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = (unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF) % 1_000_000;

        return str_pad((string) $value, 6, '0', STR_PAD_LEFT);
    }

    private function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($secret, '='))) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($byte) => chr(bindec($byte)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
    }
}
