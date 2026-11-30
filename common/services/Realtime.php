<?php

namespace common\services;

use Yii;

/**
 * Realtime ผ่าน Centrifugo (engine = Redis)
 *
 * - เซิร์ฟเวอร์ส่ง "สัญญาณ" สั้น ๆ เข้า channel `point:<CODE>` หลังทุก transaction ของคิว: {"p":"PED","v":<event id>,"a":"call"}
 *   ไม่มีชื่อหรือ VN ในข้อความ — client ได้สัญญาณแล้วดึงข้อมูลจาก JSON endpoint เดิม (กฎ PDPA อยู่ที่เดียว)
 * - client เชื่อมด้วย connection JWT (HS256) ที่ระบุ channel ไว้ใน claim `channels` (server-side subscription)
 *   จึง subscribe channel อื่นเองไม่ได้
 * - Centrifugo ล่มไม่กระทบการทำงาน: publish ล้มเหลวแค่บันทึก warning และ client กลับไป polling ทุก 3 วินาที
 */
class Realtime
{
    public function __construct(
        public readonly bool $enabled = false,
        private readonly string $apiUrl = '',
        private readonly string $apiKey = '',
        private readonly string $hmacSecret = '',
        public readonly string $wsUrl = '',
        private readonly float $timeout = 1.0,
    ) {
    }

    public static function fromParams(array $p): self
    {
        return new self(
            (bool)($p['centrifugo.enabled'] ?? false),
            rtrim((string)($p['centrifugo.apiUrl'] ?? ''), '/'),
            (string)($p['centrifugo.apiKey'] ?? ''),
            (string)($p['centrifugo.hmacSecret'] ?? ''),
            (string)($p['centrifugo.wsUrl'] ?? ''),
            (float)($p['centrifugo.timeout'] ?? 1.0),
        );
    }

    public static function pointChannel(string $code): string
    {
        return 'point:' . $code;
    }

    /**
     * ส่งหลาย channel ในคำขอเดียว (Centrifugo /api/batch)
     * @param array<string,array> $messages channel => data
     */
    public function publish(array $messages): bool
    {
        if (!$this->enabled || $messages === []) {
            return false;
        }
        $commands = [];
        foreach ($messages as $channel => $data) {
            $commands[] = ['publish' => ['channel' => $channel, 'data' => $data]];
        }
        try {
            $res = $this->api('batch', ['commands' => $commands, 'parallel' => true]);
        } catch (\RuntimeException $e) {
            Yii::warning('Centrifugo publish failed: ' . $e->getMessage(), __METHOD__);
            return false;
        }
        foreach ($res['replies'] ?? [] as $r) {
            if (isset($r['error'])) {
                Yii::warning('Centrifugo publish error: ' . json_encode($r['error'], JSON_UNESCAPED_UNICODE), __METHOD__);
                return false;
            }
        }
        return true;
    }

    /** เรียก Centrifugo HTTP API — โยน RuntimeException เมื่อเชื่อมไม่ได้หรือตอบผิดพลาด */
    public function api(string $method, array $params = []): array
    {
        $ch = curl_init($this->apiUrl . '/api/' . $method);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($params ?: new \stdClass(), JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-API-Key: ' . $this->apiKey],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => (int)($this->timeout * 500),
            CURLOPT_TIMEOUT_MS => (int)($this->timeout * 1000),
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        if ($body === false || $code !== 200) {
            throw new \RuntimeException($err ?: "HTTP {$code} " . substr((string)$body, 0, 200));
        }
        $json = json_decode((string)$body, true);
        if (!is_array($json) || isset($json['error'])) {
            throw new \RuntimeException('Centrifugo error: ' . substr((string)$body, 0, 200));
        }
        return $json;
    }

    /** Connection JWT แบบ anonymous ที่ subscribe ได้เฉพาะ $channels */
    public function token(array $channels, int $ttl = 43200): string
    {
        $b64 = static fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $head = $b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $b64(json_encode(['sub' => '', 'exp' => time() + $ttl, 'channels' => array_values($channels)]));
        return "{$head}.{$body}." . $b64(hash_hmac('sha256', "{$head}.{$body}", $this->hmacSecret, true));
    }

    /** ค่าที่ส่งให้ SQ.poll ฝั่ง browser (null = ไม่มี realtime ใช้ polling อย่างเดียว) */
    public function clientConfig(array $channels, string $tokenUrl, int $ttl = 43200, int $jitterMs = 0): ?array
    {
        if (!$this->enabled) {
            return null;
        }
        return [
            'url' => $this->wsUrl,
            'token' => $this->token($channels, $ttl),
            'tokenUrl' => $tokenUrl,
            'jitter' => $jitterMs,
        ];
    }
}
