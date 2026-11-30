<?php

namespace common\services\notify;

use common\models\NotifySubscription;

class LineSender implements SenderInterface
{
    public function __construct(private readonly LineClient $line)
    {
    }

    public function send(NotifySubscription $sub, Message $m): SendResult
    {
        // retry key (UUID) ผูกกับ subscription + เรื่อง: ถ้าส่งซ้ำ LINE จะไม่ส่งข้อความซ้ำให้ผู้ใช้
        $h = md5($sub->id . '|' . $m->keys[0]);
        $retryKey = sprintf('%s-%s-4%s-a%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 13, 3), substr($h, 17, 3), substr($h, 20, 12));
        [$code, $body] = $this->line->push($sub->endpoint, [$m->text() . "\n" . $m->url], $retryKey);
        if ($code === 200 || $code === 409) {   // 409 = ส่งด้วย retry key นี้ไปแล้ว
            return new SendResult(true);
        }
        // 400 ที่ระบุว่า 'to' ไม่ถูกต้อง = userId ใช้ไม่ได้แล้ว → เลิกส่ง; อย่างอื่น (เครือข่าย/โควตาเต็ม) บันทึกเป็น failed
        $gone = $code === 400 && str_contains($body, "'to'");
        return new SendResult(false, $gone, "HTTP {$code} " . substr($body, 0, 200));
    }
}
