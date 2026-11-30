<?php

namespace common\helpers;

use Yii;

/**
 * Token บน QR ใบนำทาง: base64url(vn|yyyymmdd) . "." . HMAC-SHA256 (ตัด 16 ไบต์)
 * - เดา VN ของคนอื่นไม่ได้ (ต้องรู้ secret)
 * - หมดอายุสิ้นวันที่ออก
 */
class QrToken
{
    public static function make(string $vn, ?string $date = null): string
    {
        $date = $date ?? date('Ymd');
        $body = self::b64($vn . '|' . $date);
        return $body . '.' . self::b64(substr(hash_hmac('sha256', $body, self::secret(), true), 0, 16));
    }

    /** @return string|null VN ถ้า token ถูกต้องและยังไม่หมดอายุ */
    public static function verify(string $token, ?string $today = null): ?string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        [$body, $sig] = $parts;
        $expected = self::b64(substr(hash_hmac('sha256', $body, self::secret(), true), 0, 16));
        if (!hash_equals($expected, $sig)) {
            return null;
        }
        $raw = base64_decode(strtr($body, '-_', '+/'), true);
        if ($raw === false || !str_contains($raw, '|')) {
            return null;
        }
        [$vn, $date] = explode('|', $raw, 2);
        if ($date !== ($today ?? date('Ymd'))) {
            return null;
        }
        return $vn;
    }

    public static function url(string $vn): string
    {
        return rtrim(Yii::$app->params['publicBaseUrl'], '/') . '/index.php?r=q/view&t=' . self::make($vn);
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private static function secret(): string
    {
        $s = Yii::$app->params['qrSecret'] ?? '';
        if ($s === '' || $s === 'change-me') {
            throw new \RuntimeException('Set params[qrSecret] in common/config/params-local.php');
        }
        return $s;
    }
}
