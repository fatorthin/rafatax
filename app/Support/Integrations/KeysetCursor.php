<?php

namespace App\Support\Integrations;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use RuntimeException;

class KeysetCursor
{
    public static function encode(string $resource, CarbonInterface $updatedAt, int $id): string
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $normalized = CarbonImmutable::instance($updatedAt)->setTimezone($timezone);

        $payload = json_encode([
            'r' => $resource,
            'u' => $normalized->toIso8601String(),
            'i' => $id,
        ], JSON_THROW_ON_ERROR);

        $payloadEncoded = self::base64UrlEncode($payload);
        $signature = self::sign($payloadEncoded);

        return $payloadEncoded . '.' . $signature;
    }

    /**
     * @return array{updated_at: CarbonImmutable, id: int}|null
     */
    public static function decode(string $cursor, string $expectedResource): ?array
    {
        $parts = explode('.', $cursor);
        if (count($parts) !== 2) {
            return null;
        }

        [$payloadEncoded, $providedSignature] = $parts;
        if ($payloadEncoded === '' || $providedSignature === '') {
            return null;
        }

        $expectedSignature = self::sign($payloadEncoded);
        if (! hash_equals($expectedSignature, $providedSignature)) {
            return null;
        }

        $rawPayload = self::base64UrlDecode($payloadEncoded);
        if ($rawPayload === null) {
            return null;
        }

        $data = json_decode($rawPayload, true);
        if (! is_array($data)) {
            return null;
        }

        if (($data['r'] ?? null) !== $expectedResource) {
            return null;
        }

        $id = $data['i'] ?? null;
        $updatedAtRaw = $data['u'] ?? null;

        if (! is_int($id) || $id < 1 || ! is_string($updatedAtRaw) || $updatedAtRaw === '') {
            return null;
        }

        try {
            $timezone = (string) config('app.timezone', 'Asia/Jakarta');
            $updatedAt = CarbonImmutable::parse($updatedAtRaw)->setTimezone($timezone);
        } catch (\Throwable) {
            return null;
        }

        return [
            'updated_at' => $updatedAt,
            'id' => $id,
        ];
    }

    private static function sign(string $payloadEncoded): string
    {
        $key = (string) config('app.key', '');
        if ($key === '') {
            throw new RuntimeException('Application key is required to sign integration cursors.');
        }

        return self::base64UrlEncode(hash_hmac('sha256', $payloadEncoded, $key, true));
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): ?string
    {
        if (! preg_match('/^[A-Za-z0-9\-_]+$/', $value)) {
            return null;
        }

        $remainder = strlen($value) % 4;
        if ($remainder > 0) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
