<?php

namespace common\services\his;

use common\services\QueueException;
use Yii;
use yii\db\Connection;

/**
 * อ่าน Visit จาก HOSxP (MySQL/MariaDB) แบบ read-only — ใช้แค่ตาราง ovst และ patient
 *
 * - VN ของ HOSxP เป็นตัวเลข 12 หลัก (ปี พ.ศ. yymmdd + hhmmss) และ HN มักเติม 0 ด้านหน้าให้ครบ 9 หลัก
 * - ถ้าเชื่อม HOSxP ไม่ได้ จะใช้ข้อมูลที่เคย sync มาเก็บใน SmartQueue (คนที่เข้าคิวไปแล้ววันนี้ยังทำงานต่อได้)
 *   ส่วนคนใหม่จะได้ข้อความแจ้งให้เจ้าหน้าที่ทราบ
 */
class HosxpAdapter implements HisAdapterInterface
{
    private const SELECT = 'SELECT o.vn, o.hn, o.vstdate, p.pname, p.fname, p.lname, p.birthday
        FROM ovst o LEFT JOIN patient p ON p.hn = o.hn';

    public function __construct(
        private readonly Connection $db,
        private readonly HisAdapterInterface $fallback,
        private readonly int $hnLength = 9,
    ) {
    }

    public function findVisit(string $vn): ?array
    {
        $vn = trim($vn);
        if (!preg_match('/^\d{6,13}$/', $vn)) {
            return null;
        }
        return $this->query(
            self::SELECT . ' WHERE o.vn = :vn LIMIT 1',
            [':vn' => $vn],
            fn() => $this->fallback->findVisit($vn),
        );
    }

    public function findTodayVisitByHn(string $hn): ?array
    {
        $hn = trim($hn);
        if (!preg_match('/^\d{1,13}$/', $hn) || strlen($hn) > $this->hnLength) {
            return null;
        }
        $hn = str_pad($hn, $this->hnLength, '0', STR_PAD_LEFT);
        return $this->query(
            self::SELECT . ' WHERE o.hn = :hn AND o.vstdate = :d ORDER BY o.vsttime DESC, o.vn DESC LIMIT 1',
            [':hn' => $hn, ':d' => date('Y-m-d')],
            fn() => $this->fallback->findTodayVisitByHn($hn),
        );
    }

    /** ตรวจการเชื่อมต่อสำหรับ `php yii his/check` */
    public function ping(): array
    {
        return [
            'server' => $this->db->createCommand('SELECT VERSION()')->queryScalar(),
            'today' => (int)$this->db->createCommand('SELECT COUNT(*) FROM ovst WHERE vstdate = :d', [':d' => date('Y-m-d')])->queryScalar(),
        ];
    }

    private function query(string $sql, array $params, callable $fallback): ?array
    {
        try {
            $row = $this->db->createCommand($sql, $params)->queryOne();
        } catch (\yii\db\Exception | \PDOException $e) {
            Yii::error('HOSxP unavailable: ' . $e->getMessage(), __METHOD__);
            $this->db->close();
            $cached = $fallback();
            if ($cached === null) {
                throw new QueueException('เชื่อมต่อ HOSxP ไม่ได้ในขณะนี้ กรุณาลองใหม่ หรือแจ้งศูนย์คอมพิวเตอร์');
            }
            return $cached;
        }
        return $row ? self::map($row) : null;
    }

    private static function map(array $r): array
    {
        $s = static fn($v) => $v === null || trim((string)$v) === '' ? null : trim((string)$v);
        $birth = $s($r['birthday']);
        return [
            'vn' => trim((string)$r['vn']),
            'hn' => trim((string)$r['hn']),
            'visit_date' => (string)$r['vstdate'],
            'pname' => $s($r['pname']),
            'fname' => $s($r['fname']) ?? '-',
            'lname' => $s($r['lname']),
            'birthdate' => $birth && $birth !== '0000-00-00' ? $birth : null,
        ];
    }
}
