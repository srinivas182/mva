<?php

namespace App\Services\Ops;

use RuntimeException;

/**
 * Sprint 26D: encrypts backups with their own key (BACKUP_KEY, kept apart from APP_KEY and off the
 * server's disk image), using libsodium's secretstream (XChaCha20-Poly1305). Every 1 MB chunk is
 * authenticated, and the last chunk carries a "final" tag, so a cut-short or altered file fails to open.
 * Format: "MVAB1" + 24-byte header + chunks of [4-byte length][ciphertext].
 */
class BackupCrypto
{
    private const MAGIC = 'MVAB1';

    private const CHUNK = 1048576;

    public static function key(): ?string
    {
        $raw = (string) config('filesystems.backup_key');
        if ($raw === '') {
            return null;
        }
        $key = base64_decode(str_starts_with($raw, 'base64:') ? substr($raw, 7) : $raw, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('BACKUP_KEY must be 32 random bytes in base64 (php artisan mva:backup-key).');
        }

        return $key;
    }

    public static function newKey(): string
    {
        return 'base64:'.base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen());
    }

    public static function encryptFile(string $in, string $out, string $key): void
    {
        $src = fopen($in, 'rb');
        $dst = fopen($out, 'wb');
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        fwrite($dst, self::MAGIC.$header);
        $size = filesize($in);
        $done = 0;
        do {
            $chunk = (string) fread($src, self::CHUNK);
            $done += strlen($chunk);
            $tag = $done >= $size ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            $c = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag);
            fwrite($dst, pack('N', strlen($c)).$c);
        } while ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
        fclose($src);
        fclose($dst);
    }

    public static function decryptFile(string $in, string $out, string $key): void
    {
        $src = fopen($in, 'rb');
        $dst = fopen($out, 'wb');
        try {
            if (fread($src, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('Not an MVA encrypted backup.');
            }
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) fread($src, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $key);
            $final = false;
            while (! $final) {
                $len = unpack('N', (string) fread($src, 4))[1] ?? 0;
                $c = $len > 0 ? (string) fread($src, $len) : '';
                $r = $len > 0 ? sodium_crypto_secretstream_xchacha20poly1305_pull($state, $c) : false;
                if ($r === false) {
                    throw new RuntimeException('The backup could not be decrypted: wrong key, or the file is damaged or cut short.');
                }
                [$plain, $tag] = $r;
                fwrite($dst, $plain);
                $final = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            }
        } finally {
            fclose($src);
            fclose($dst);
        }
    }
}
