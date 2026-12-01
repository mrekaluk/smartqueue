<?php

use yii\db\Migration;

/**
 * รหัสจอ TV-<จุด> จาก seed เดิมเดาได้ → ใครก็ส่งสถานะปลอมแทนจอได้ เปลี่ยนเป็นค่าสุ่ม
 * (URL บนทีวีที่ตั้งไว้แล้วต้องคัดลอกใหม่จากหน้า "ตั้งค่า → จอทีวี")
 */
class m261202_000004_random_display_keys extends Migration
{
    public function safeUp()
    {
        $rows = (new \yii\db\Query())->select(['id', 'device_key'])->from('{{%display_device}}')->all($this->db);
        foreach ($rows as $r) {
            if (preg_match('/^TV-[A-Z0-9_]+$/', $r['device_key'])) {
                $this->update('{{%display_device}}', ['device_key' => 'tv-' . bin2hex(random_bytes(6))], ['id' => $r['id']]);
            }
        }
    }

    public function safeDown()
    {
        return true;   // ไม่ย้อนกลับไปใช้รหัสที่เดาได้
    }
}
