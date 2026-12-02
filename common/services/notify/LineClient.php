<?php

namespace common\services\notify;

/**
 * LINE Messaging API (LINE OA) — ใช้แทน LINE Notify ที่ปิดบริการแล้ว
 * - reply: ตอบข้อความใน webhook (ไม่นับโควตา)
 * - push: ส่งแจ้งเตือนคิว (นับโควตาข้อความต่อเดือนของแพ็กเกจ OA)
 */
class LineClient
{
    public function __construct(
        private readonly string $accessToken,
        private readonly string $channelSecret,
        public readonly string $basicId,
        private readonly float $timeout = 5.0,
    ) {
    }

    /** X-Line-Signature = base64(HMAC-SHA256(raw body, channel secret)) */
    public function verifySignature(string $body, string $signature): bool
    {
        if ($this->channelSecret === '' || $signature === '') {
            return false;
        }
        return hash_equals(base64_encode(hash_hmac('sha256', $body, $this->channelSecret, true)), $signature);
    }

    /** ลิงก์เปิดแชท OA พร้อมข้อความที่พิมพ์ไว้ให้ */
    public function oaMessageUrl(string $text): string
    {
        return 'https://line.me/R/oaMessage/' . rawurlencode($this->basicId) . '/?' . rawurlencode($text);
    }

    /** @param string[] $texts */
    public function reply(string $replyToken, array $texts): array
    {
        return $this->request('/v2/bot/message/reply', ['replyToken' => $replyToken, 'messages' => self::textMessages($texts)]);
    }

    /** @param string[] $texts */
    public function push(string $to, array $texts, ?string $retryKey = null): array
    {
        return $this->request('/v2/bot/message/push', ['to' => $to, 'messages' => self::textMessages($texts)], $retryKey);
    }

    /** ข้อมูลบัญชี OA (ใช้ทดสอบ token) — @return array{0:int,1:string} */
    public function botInfo(): array
    {
        $ch = curl_init('https://api.line.me/v2/bot/info');
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->accessToken],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT_MS => (int)($this->timeout * 1000),
        ]);
        $body = curl_exec($ch);
        return [(int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $body === false ? curl_error($ch) : (string)$body];
    }

    /** @return array{0:int,1:string} [HTTP status, body] — status 0 = เชื่อมต่อไม่ได้ */
    protected function request(string $path, array $payload, ?string $retryKey = null): array
    {
        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $this->accessToken];
        if ($retryKey) {
            $headers[] = 'X-Line-Retry-Key: ' . $retryKey;
        }
        $ch = curl_init('https://api.line.me' . $path);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT_MS => (int)($this->timeout * 1000),
        ]);
        $body = curl_exec($ch);
        return [(int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $body === false ? curl_error($ch) : (string)$body];
    }

    private static function textMessages(array $texts): array
    {
        return array_map(fn($t) => ['type' => 'text', 'text' => mb_substr($t, 0, 5000)], array_slice($texts, 0, 5));
    }
}
