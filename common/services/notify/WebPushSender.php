<?php

namespace common\services\notify;

use common\models\NotifySubscription;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Web Push (VAPID) ไปยัง service worker ของมือถือ — ใช้ได้กับ Android Chrome และ iOS 16.4+ (เมื่อเพิ่มลงหน้าจอโฮม)
 */
class WebPushSender implements SenderInterface
{
    /** push service ที่ยอมส่งไป — กันไม่ให้ endpoint ที่ client ส่งมาพาเซิร์ฟเวอร์ไปยิง URL อื่น (SSRF) */
    public const ALLOWED_HOSTS = [
        '/^fcm\.googleapis\.com$/',
        '/^android\.googleapis\.com$/',
        '/^updates\.push\.services\.mozilla\.com$/',
        '/^web\.push\.apple\.com$/',
        '/^[a-z0-9.-]+\.push\.apple\.com$/',
        '/^[a-z0-9.-]+\.notify\.windows\.com$/',
    ];

    private ?WebPush $client = null;

    public function __construct(
        private readonly string $publicKey,
        private readonly string $privateKey,
        private readonly string $subject,
    ) {
    }

    public static function isAllowedEndpoint(string $endpoint): bool
    {
        $u = parse_url($endpoint);
        if (($u['scheme'] ?? '') !== 'https' || empty($u['host']) || isset($u['user']) || isset($u['port'])) {
            return false;
        }
        foreach (self::ALLOWED_HOSTS as $re) {
            if (preg_match($re, strtolower($u['host']))) {
                return true;
            }
        }
        return false;
    }

    public function send(NotifySubscription $sub, Message $m): SendResult
    {
        $json = json_decode($sub->endpoint, true);
        if (!is_array($json) || !self::isAllowedEndpoint((string)($json['endpoint'] ?? ''))) {
            return new SendResult(false, true, 'invalid subscription');
        }
        $payload = json_encode(['title' => $m->title, 'body' => $m->body, 'url' => $m->url, 'tag' => $m->tag], JSON_UNESCAPED_UNICODE);
        try {
            $report = $this->client()->sendOneNotification(Subscription::create($json), $payload, ['TTL' => 900, 'urgency' => 'high', 'topic' => substr(preg_replace('/[^A-Za-z0-9_-]/', '', $m->tag), 0, 32)]);
        } catch (\Throwable $e) {
            return new SendResult(false, false, substr($e->getMessage(), 0, 250));
        }
        if ($report->isSuccess()) {
            return new SendResult(true);
        }
        return new SendResult(false, $report->isSubscriptionExpired(), substr((string)$report->getReason(), 0, 250));
    }

    private function client(): WebPush
    {
        return $this->client ??= new WebPush(
            ['VAPID' => ['subject' => $this->subject, 'publicKey' => $this->publicKey, 'privateKey' => $this->privateKey]],
            [],
            new \GuzzleHttp\Client(['timeout' => 5, 'connect_timeout' => 3]),
        );
    }
}
