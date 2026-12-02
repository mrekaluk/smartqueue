<?php

namespace common\services;

use common\models\DisplayDevice;
use common\models\HisSettings;
use common\models\NotifySubscription;
use common\models\ServicePoint;
use common\services\notify\LineClient;
use common\services\notify\Notifier;
use Yii;
use yii\db\Query;

/**
 * ทดสอบการเชื่อมต่อทุกส่วนของระบบ (หน้า "ตั้งค่า → ทดสอบการเชื่อมต่อ")
 * แต่ละ check คืน ['status' => ok|warn|fail|off, 'detail' => ข้อความ, 'items' => รายการย่อย (ถ้ามี)]
 */
class SystemCheck
{
    /** key => [ชื่อ, ไอคอน Font Awesome, คำอธิบาย] */
    public const CHECKS = [
        'db' => ['ฐานข้อมูล SmartQueue', 'database', 'MariaDB ของระบบคิว'],
        'his' => ['HOSxP', 'hospital', 'อ่าน Visit / ข้อมูลผู้ป่วย'],
        'realtime' => ['Realtime (Centrifugo)', 'tower-broadcast', 'ส่งสัญญาณเรียกคิวไปจอทีวี/มือถือทันที'],
        'displays' => ['จอทีวี', 'tv', 'สถานะออนไลน์และโหมดเสียงของแต่ละจอ'],
        'voice' => ['ไฟล์เสียงเรียกคิว', 'volume-high', 'เสียงภาษาไทยสำหรับจอทีวี'],
        'worker' => ['ตัวส่งแจ้งเตือน (notify worker)', 'gears', 'php yii notify/worker'],
        'line' => ['LINE OA', 'brands:line', 'Messaging API'],
        'webpush' => ['Web Push', 'bell', 'แจ้งเตือนบนเบราว์เซอร์มือถือ'],
        'public' => ['URL หน้าผู้ป่วย (QR)', 'qrcode', 'publicBaseUrl ที่ผู้ปกครองเปิดจาก QR'],
    ];

    public function run(string $key): array
    {
        if (!isset(self::CHECKS[$key])) {
            throw new \InvalidArgumentException("unknown check {$key}");
        }
        $t = microtime(true);
        try {
            $r = $this->{'check' . ucfirst($key)}();
        } catch (\Throwable $e) {
            Yii::warning("system check {$key}: " . $e->getMessage(), __METHOD__);
            $r = ['status' => 'fail', 'detail' => mb_substr($e->getMessage(), 0, 240)];
        }
        return $r + ['key' => $key, 'items' => [], 'ms' => (int)round((microtime(true) - $t) * 1000)];
    }

    protected function checkDb(): array
    {
        $db = Yii::$app->db;
        $ver = $db->createCommand('SELECT VERSION()')->queryScalar();
        $tickets = (int)(new Query())->from('{{%queue_ticket}}')->where(['queue_date' => date('Y-m-d')])->count('*', $db);
        return ['status' => 'ok', 'detail' => "{$ver} · คิววันนี้ {$tickets} คิว"];
    }

    protected function checkHis(): array
    {
        $s = HisSettings::current();
        if ($s->driver !== 'hosxp') {
            return ['status' => 'warn', 'detail' => 'ใช้ข้อมูลตัวอย่าง (ยังไม่ได้เชื่อม HOSxP) — ตั้งค่าได้ที่ "เชื่อมต่อ HOSxP"'];
        }
        $steps = $s->test();
        $worst = self::worst(array_column($steps, 'status'));
        $last = end($steps);
        return [
            'status' => $worst,
            'detail' => ($worst === 'fail' ? $last['step'] . ': ' : '') . $last['detail'],
            'items' => array_map(fn($x) => ['status' => $x['status'], 'label' => $x['step'], 'detail' => $x['detail']], $steps),
        ];
    }

    protected function checkRealtime(): array
    {
        $rt = Yii::$container->get(Realtime::class);
        if (!$rt->enabled) {
            return ['status' => 'off', 'detail' => 'ปิดอยู่ (centrifugo.enabled = false) — จอและมือถือใช้ polling ทุก ' . (int)Yii::$app->params['queue.pollSeconds'] . ' วินาทีแทน'];
        }
        $info = $rt->api('info');
        $nodes = $info['result']['nodes'] ?? [];
        $clients = array_sum(array_map(fn($n) => (int)($n['num_clients'] ?? 0), $nodes));
        $messages = [];
        foreach (ServicePoint::find()->select('code')->where(['is_active' => 1])->column() as $code) {
            $messages[Realtime::pointChannel($code)] = ['p' => $code, 'v' => 0, 'a' => 'ping'];
        }
        $sent = $messages === [] || $rt->publish($messages);
        return [
            'status' => $sent ? 'ok' : 'fail',
            'detail' => sprintf('Centrifugo %s · %d node · เชื่อมอยู่ %d เครื่อง · %s', $nodes[0]['version'] ?? '?', count($nodes), $clients,
                $sent ? 'ส่งสัญญาณทดสอบไป ' . count($messages) . ' จุดบริการแล้ว' : 'ส่งสัญญาณทดสอบไม่สำเร็จ (ดู log)'),
        ];
    }

    protected function checkDisplays(): array
    {
        $items = [];
        $states = [];
        foreach (DisplayDevice::find()->with('servicePoint')->orderBy(['service_point_id' => SORT_ASC, 'id' => SORT_ASC])->all() as $d) {
            $c = (array)$d->layout_config;
            $voice = $c['voice'] ?? null;
            $st = !$d->isOnline() ? 'fail' : (in_array($voice, ['clips', 'clips+speech'], true) ? 'ok' : 'warn');
            $states[] = $st;
            $items[] = [
                'status' => $st,
                'label' => $d->name . ' · ' . ($d->servicePoint->name ?? '-'),
                'detail' => ($d->isOnline() ? 'ออนไลน์' : ($d->last_seen_at ? 'ออฟไลน์ · เห็นล่าสุด ' . substr($d->last_seen_at, 5, 11) : 'ยังไม่เคยเชื่อมต่อ'))
                    . ' · เสียง: ' . ($voice ? (DisplayDevice::VOICE[$voice][1] ?? $voice) : 'ยังไม่รายงาน')
                    . (!empty($c['screen']) ? ' · จอ ' . $c['screen'] : ''),
            ];
        }
        if (!$items) {
            return ['status' => 'warn', 'detail' => 'ยังไม่ได้เพิ่มจอทีวี'];
        }
        $online = count(array_filter($states, fn($s) => $s !== 'fail'));
        return [
            'status' => $online === 0 ? 'fail' : self::worst($states),
            'detail' => "ออนไลน์ {$online}/" . count($items) . ' จอ (จอส่งสัญญาณทุก 1 นาที ถือว่าออฟไลน์เมื่อเงียบเกิน 2 นาที)',
            'items' => $items,
        ];
    }

    protected function checkVoice(): array
    {
        $v = Yii::$container->get(VoiceClips::class);
        if (!$v->manifest()) {
            return ['status' => 'warn', 'detail' => 'ยังไม่มีไฟล์เสียง — รัน php yii tts/build (engine: ' . $v->engine . ')'];
        }
        $miss = $v->missingRooms();
        return $miss
            ? ['status' => 'warn', 'detail' => 'ห้องที่ยังไม่มีไฟล์เสียง: ' . implode(', ', $miss)]
            : ['status' => 'ok', 'detail' => 'ไฟล์เสียงครบทุกห้อง · ' . count($v->manifest()['rooms'] ?? []) . ' ชื่อห้อง'];
    }

    protected function checkWorker(): array
    {
        $cursor = (new Query())->select('value')->from('{{%notify_state}}')->where(['name' => 'event_cursor'])->scalar();
        if ($cursor === false) {
            return ['status' => 'warn', 'detail' => 'ยังไม่เคยเริ่ม worker — รัน php yii notify/worker (หรือ service smartqueue-notify)'];
        }
        $after = (new Query())->from('{{%queue_event}}')->where(['>', 'id', (int)$cursor]);
        $pending = (int)(clone $after)->count();
        $first = $pending ? (clone $after)->min('created_at') : null;
        $sent = (new Query())->select(['result', 'n' => 'COUNT(*)'])->from('{{%notify_log}}')->where(['>=', 'sent_at', date('Y-m-d')])
            ->groupBy('result')->all();
        $summary = $sent ? ' · วันนี้ ' . implode(', ', array_map(fn($r) => "{$r['result']} {$r['n']}", $sent)) : '';
        if ($first && strtotime($first) < time() - 60) {
            return ['status' => 'fail', 'detail' => "worker ไม่ทำงาน/ค้าง — มี {$pending} เหตุการณ์ที่ยังไม่ประมวลผลตั้งแต่ " . substr($first, 11, 5) . $summary];
        }
        return ['status' => 'ok', 'detail' => ($pending ? "กำลังประมวลผล {$pending} เหตุการณ์" : 'ประมวลผลทันเหตุการณ์ล่าสุด') . $summary];
    }

    protected function checkLine(): array
    {
        $line = Yii::$container->get(LineClient::class);
        if (!$line) {
            return ['status' => 'off', 'detail' => 'ยังไม่ได้ตั้งค่า (line.channelSecret / line.channelAccessToken) — หน้าผู้ป่วยจะไม่แสดงปุ่ม LINE'];
        }
        [$code, $body] = $line->botInfo();
        if ($code === 200) {
            $j = json_decode($body, true) ?: [];
            $mismatch = $line->basicId !== '' && ($j['basicId'] ?? '') !== '' && $line->basicId !== $j['basicId'];
            return [
                'status' => $mismatch ? 'warn' : 'ok',
                'detail' => 'บัญชี ' . ($j['displayName'] ?? '?') . ' (' . ($j['basicId'] ?? '?') . ')'
                    . ($mismatch ? " — ไม่ตรงกับ line.basicId = {$line->basicId}" : ''),
            ];
        }
        return ['status' => 'fail', 'detail' => $code === 0
            ? 'เชื่อม api.line.me ไม่ได้: ' . $body . ' — ตรวจ proxy/firewall ขาออก'
            : "LINE ตอบ HTTP {$code}" . ($code === 401 ? ' — Channel access token ไม่ถูกต้องหรือหมดอายุ' : '')];
    }

    protected function checkWebpush(): array
    {
        $p = Yii::$app->params;
        $pub = (string)($p['push.vapidPublicKey'] ?? '');
        if ($pub === '' || ($p['push.vapidPrivateKey'] ?? '') === '') {
            return ['status' => 'off', 'detail' => 'ยังไม่ได้สร้างกุญแจ VAPID — รัน php yii notify/vapid'];
        }
        $raw = base64_decode(strtr($pub, '-_', '+/'), true);
        if ($raw === false || strlen($raw) !== 65 || $raw[0] !== "\x04") {
            return ['status' => 'fail', 'detail' => 'push.vapidPublicKey รูปแบบไม่ถูกต้อง (ต้องเป็น P-256 public key 65 ไบต์แบบ base64url)'];
        }
        $live = (int)NotifySubscription::findLive()->andWhere(['channel' => NotifySubscription::WEBPUSH])->count();
        $https = str_starts_with((string)$p['publicBaseUrl'], 'https://') || str_contains((string)$p['publicBaseUrl'], '//localhost');
        return [
            'status' => $https ? 'ok' : 'warn',
            'detail' => "กุญแจ VAPID ถูกต้อง · ผู้รับวันนี้ {$live} เครื่อง" . ($https ? '' : ' — publicBaseUrl ไม่ใช่ https มือถือจะสมัครรับแจ้งเตือนไม่ได้'),
        ];
    }

    protected function checkPublic(): array
    {
        $url = rtrim((string)Yii::$app->params['publicBaseUrl'], '/') . '/index.php?r=site/index';
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 3,
            CURLOPT_FOLLOWLOCATION => false]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        $host = (string)parse_url($url, PHP_URL_HOST);
        if ($code >= 200 && $code < 400) {
            return ['status' => in_array($host, ['localhost', '127.0.0.1'], true) ? 'warn' : 'ok',
                'detail' => "{$url} ตอบ HTTP {$code}" . (in_array($host, ['localhost', '127.0.0.1'], true) ? ' — แต่ localhost มือถือผู้ปกครองเปิดไม่ได้ ตั้ง publicBaseUrl เป็นโดเมนจริง' : '')];
        }
        return ['status' => 'warn', 'detail' => "เซิร์ฟเวอร์เปิด {$url} ไม่ได้ (" . ($err ?: "HTTP {$code}") . ') — ถ้า DNS ภายในไม่ชี้กลับมาที่เครื่องนี้อาจเป็นปกติ ให้ลองสแกน QR จากมือถือบน Guest Wi-Fi'];
    }

    /** @param string[] $statuses */
    public static function worst(array $statuses): string
    {
        foreach (['fail', 'warn', 'ok', 'off', 'info'] as $s) {
            if (in_array($s, $statuses, true)) {
                return $s === 'info' ? 'ok' : $s;
            }
        }
        return 'ok';
    }
}
