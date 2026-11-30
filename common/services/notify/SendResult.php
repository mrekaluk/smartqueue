<?php

namespace common\services\notify;

final class SendResult
{
    /** @param bool $gone ปลายทางใช้ไม่ได้แล้ว (เช่น ยกเลิกการแจ้งเตือน) → เลิกส่งให้ subscription นี้ */
    public function __construct(public readonly bool $ok, public readonly bool $gone = false, public readonly ?string $error = null)
    {
    }
}
