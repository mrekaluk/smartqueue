<?php

namespace common\services\notify;

/**
 * ข้อความแจ้งเตือน 1 เรื่อง — มีแค่เลขคิว/ห้อง/จุด ไม่มีชื่อหรือข้อมูลการรักษา
 * keys[0] คือเรื่องหลัก ส่วนที่เหลือคือเรื่องที่ข้อความนี้ครอบคลุมไปด้วย (กันส่งซ้ำ เช่น "ย้ายจุด" ที่บอกจำนวนคิวแล้ว)
 */
final class Message
{
    /** @param string[] $keys */
    public function __construct(
        public readonly array $keys,
        public readonly string $title,
        public readonly string $body,
        public readonly string $url,
        public readonly string $tag,
    ) {
    }

    public function text(): string
    {
        return $this->title . "\n" . $this->body;
    }
}
