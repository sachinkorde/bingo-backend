<?php

namespace App\Support;

use RuntimeException;

/**
 * Writes a referral code into a signed APK without re-signing it.
 *
 * Android's v2/v3 signature covers the whole file except the APK Signing Block,
 * and ignores IDs in that block it does not know. We add one entry there; the
 * app reads it back from its own installed APK.
 *
 * Layout of the block: u64 size | (u64 length, u32 id, value)* | u64 size | magic.
 */
class ApkReferralStamp
{
    public const ID = 0x52464C31; // "RFL1"

    private const PADDING_ID = 0x42726577; // apksigner's 4096-byte alignment filler
    private const MAGIC = 'APK Sig Block 42';

    /**
     * Plan the stamped file as: the original up to `prefix`, then `middle`,
     * then the original from `resume` to the end with `tail` replacing its end.
     *
     * @return array{prefix: int, middle: string, resume: int, tailAt: int, tail: string, size: int}
     */
    public static function plan(string $path, string $code): array
    {
        $size = filesize($path);
        $file = fopen($path, 'rb');

        try {
            // End Of Central Directory: the last record, before an optional comment.
            $tailLength = min($size, 22 + 65535);
            fseek($file, $size - $tailLength);
            $tail = fread($file, $tailLength);
            $at = strrpos($tail, "PK\x05\x06");
            if ($at === false) {
                throw new RuntimeException('Not a ZIP file.');
            }
            $tail = substr($tail, $at);
            $eocdAt = $size - strlen($tail);
            $directoryAt = unpack('V', $tail, 16)[1];

            if ($directoryAt < 32 || $directoryAt > $eocdAt) {
                throw new RuntimeException('Invalid APK.');
            }
            fseek($file, $directoryAt - 24);
            $footer = fread($file, 24);
            if (substr($footer, 8) !== self::MAGIC) {
                throw new RuntimeException('APK has no v2/v3 signature.');
            }
            $blockSize = unpack('P', $footer)[1];
            $blockAt = $directoryAt - $blockSize - 8;
            fseek($file, $blockAt + 8);
            $pairs = fread($file, $blockSize - 24);
        } finally {
            fclose($file);
        }

        $kept = '';
        $padded = false;
        for ($offset = 0; $offset < strlen($pairs); $offset += 8 + $length) {
            $length = unpack('P', $pairs, $offset)[1];
            $id = unpack('V', $pairs, $offset + 8)[1];
            if ($id === self::PADDING_ID) {
                $padded = true;
            } elseif ($id !== self::ID) {
                $kept .= substr($pairs, $offset, 8 + $length);
            }
        }
        $kept .= self::pair(self::ID, $code);

        if ($padded) {
            // Whole block = 8 + pairs + 24. A padding pair needs at least 12 bytes.
            $gap = 4096 - (strlen($kept) + 32) % 4096;
            if ($gap < 4096) {
                $gap += $gap < 12 ? 4096 : 0;
                $kept .= self::pair(self::PADDING_ID, str_repeat("\0", $gap - 12));
            }
        }

        $newSize = pack('P', strlen($kept) + 24);
        $block = $newSize . $kept . $newSize . self::MAGIC;
        $shift = strlen($block) - ($blockSize + 8);

        return [
            'prefix' => $blockAt,
            'middle' => $block,
            'resume' => $directoryAt,
            'tailAt' => $eocdAt,
            'tail' => substr_replace($tail, pack('V', $directoryAt + $shift), 16, 4),
            'size' => $size + $shift,
        ];
    }

    /** Send the stamped APK to the output buffer without loading it into memory. */
    public static function stream(string $path, array $plan): void
    {
        $file = fopen($path, 'rb');
        $copy = function (int $from, int $to) use ($file) {
            fseek($file, $from);
            for ($left = $to - $from; $left > 0; $left -= strlen($chunk)) {
                $chunk = fread($file, min($left, 1 << 20));
                echo $chunk;
                flush();
            }
        };

        $copy(0, $plan['prefix']);
        echo $plan['middle'];
        $copy($plan['resume'], $plan['tailAt']);
        echo $plan['tail'];
        fclose($file);
    }

    private static function pair(int $id, string $value): string
    {
        return pack('PV', strlen($value) + 4, $id) . $value;
    }
}
