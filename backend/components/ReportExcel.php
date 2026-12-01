<?php

namespace backend\components;

use common\models\QueueTicket;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use common\services\ReportService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Yii;

/**
 * ไฟล์ Excel ของรายงาน: สรุป · รายวัน · รายชั่วโมง · รายห้อง · รายการคิว (ไม่มีชื่อ/VN/HN)
 */
class ReportExcel
{
    public function __construct(private readonly ReportService $report)
    {
    }

    /** @return string path ไฟล์ชั่วคราว (ผู้เรียกลบหลังส่ง) */
    public function build(string $from, string $to, ?int $pointId): string
    {
        $rows = $this->report->rows($from, $to, $pointId);
        $workdays = max(1, count(array_unique(array_column($rows, 'queue_date'))));
        $summary = $this->report->summary($from, $to, $pointId);
        $points = ServicePoint::find()->indexBy('id')->all();
        $rooms = ServiceRoom::find()->indexBy('id')->all();

        $book = new Spreadsheet();
        $book->getProperties()->setCreator('SmartQueue')->setTitle("รายงานคิว {$from} ถึง {$to}");

        // 1) สรุป
        $s = $book->getActiveSheet()->setTitle('สรุป');
        $s->fromArray([
            ['รายงานระบบเรียกคิว SmartQueue · ' . Yii::$app->params['hospitalName']],
            ["ช่วงวันที่ {$from} ถึง {$to}" . ($pointId ? ' · ' . $points[$pointId]->name : ' · ทุกจุดบริการ')],
            ['สร้างเมื่อ ' . date('Y-m-d H:i') . ' โดย ' . (Yii::$app->user->identity->username ?? '-')],
            [],
        ]);
        $head = ['จุดบริการ', 'ผู้ป่วย (ราย)', 'คิวทั้งหมด', 'คิวเสร็จ', 'ไม่มาตามเรียก', 'ยกเลิก', 'คิวด่วน',
            'รอ มัธยฐาน (นาที)', 'รอ P90', 'รอ เฉลี่ย', 'รอนานสุด', 'บริการ มัธยฐาน (นาที)', 'บริการ P90', 'บริการ เฉลี่ย'];
        $line = fn(string $name, array $x) => [$name, $x['visits'], $x['tickets'], $x['completed'], $x['noshow'], $x['cancelled'], $x['priority'],
            $x['wait']['median'], $x['wait']['p90'], $x['wait']['mean'], $x['wait']['max'], $x['service']['median'], $x['service']['p90'], $x['service']['mean']];
        $data = [$head];
        foreach ($summary['points'] as $p) {
            $data[] = $line($p['point']->name, $p);
        }
        $data[] = $line('รวม', $summary['all']);
        $s->fromArray($data, null, 'A5', true);
        $this->styleHeader($s, 'A5:N5');
        $s->getStyle('A' . (5 + count($data) - 1) . ':N' . (5 + count($data) - 1))->getFont()->setBold(true);
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $r = 5 + count($data) + 1;
        foreach ([
            'นิยาม',
            'เวลารอ = ถูกเรียกครั้งแรก − เข้าคิว (นาที)',
            'เวลาบริการ = เสร็จสิ้น − ถูกเรียก (เฉพาะคิวที่เสร็จสิ้น)',
            'P90 = 90% ของคิวมีค่าไม่เกินนี้ · ไม่มาตามเรียก = คิวที่จบวันในสถานะข้าม',
            'ผู้ป่วย 1 รายอาจมีหลายคิว (เช่น คัดกรอง → ห้องตรวจ → การเงิน)',
        ] as $i => $t) {
            $s->setCellValue('A' . ($r + $i), $t);
        }
        $s->getStyle("A{$r}")->getFont()->setBold(true);

        // 2) รายวัน
        $s = $book->createSheet()->setTitle('รายวัน');
        $data = [['วันที่', 'ผู้ป่วย', 'คิวทั้งหมด', 'คิวเสร็จ', 'ไม่มาตามเรียก', 'รอ มัธยฐาน', 'รอ P90', 'รอนานสุด', 'บริการ มัธยฐาน', 'บริการ P90']];
        foreach ($this->report->daily($from, $to, $pointId, $rows) as $d) {
            $data[] = [$d['date'], $d['visits'], $d['tickets'], $d['completed'], $d['noshow'],
                $d['wait']['median'], $d['wait']['p90'], $d['wait']['max'], $d['service']['median'], $d['service']['p90']];
        }
        $s->fromArray($data, null, 'A1', true);
        $this->styleHeader($s, 'A1:J1');

        // 3) รายชั่วโมง
        $s = $book->createSheet()->setTitle('รายชั่วโมง');
        $data = [['ช่วงเวลา', 'เข้าคิวรวม', 'เฉลี่ยต่อวันทำการ', 'รอ มัธยฐาน (นาที)']];
        foreach ($this->report->hourly($rows, $workdays) as $h) {
            $data[] = [sprintf('%02d:00-%02d:00', $h['hour'], $h['hour'] + 1), $h['arrivals'], $h['perDay'], $h['wait']];
        }
        $s->fromArray($data, null, 'A1', true);
        $this->styleHeader($s, 'A1:D1');

        // 4) รายห้อง
        $s = $book->createSheet()->setTitle('รายห้อง');
        $data = [['จุดบริการ', 'ห้อง', 'ประเภท', 'ให้บริการเสร็จ', 'เฉลี่ยต่อวันทำการ', 'บริการ มัธยฐาน (นาที)', 'บริการ P90', 'บริการ เฉลี่ย']];
        foreach ($this->report->byRoom($rows, $pointId) as $x) {
            $data[] = [$x['room']->servicePoint->name, $x['room']->name, ServiceRoom::TYPES[$x['room']->room_type], $x['completed'],
                round($x['completed'] / $workdays, 1), $x['service']['median'], $x['service']['p90'], $x['service']['mean']];
        }
        $s->fromArray($data, null, 'A1', true);
        $this->styleHeader($s, 'A1:H1');

        // 5) รายการคิว (ไม่มีข้อมูลระบุตัวผู้ป่วย)
        $s = $book->createSheet()->setTitle('รายการคิว');
        $data = [['วันที่', 'จุดบริการ', 'เลขคิว', 'ขั้น', 'ห้อง', 'สถานะ', 'คิวด่วน', 'เข้าคิว', 'เรียกครั้งแรก', 'เสร็จสิ้น', 'รอ (นาที)', 'บริการ (นาที)']];
        foreach ($rows as $x) {
            $data[] = [$x['queue_date'], $points[$x['service_point_id']]->name ?? '', $x['queue_no'], ServiceRoom::TYPES[$x['room_type']] ?? $x['room_type'],
                $x['service_room_id'] !== null ? ($rooms[$x['service_room_id']]->name ?? '') : '', QueueTicket::STATUS_LABELS[$x['status']] ?? $x['status'], (int)$x['priority'] > 0 ? 'ใช่' : '',
                substr($x['checkin_at'], 11, 5), $x['first_call'] ? substr($x['first_call'], 11, 5) : '', $x['finished_at'] ? substr($x['finished_at'], 11, 5) : '',
                $x['wait'] === null ? null : round($x['wait'] / 60, 1), $x['service'] === null ? null : round($x['service'] / 60, 1)];
        }
        $s->fromArray($data, null, 'A1', true);
        $this->styleHeader($s, 'A1:L1');
        $s->setAutoFilter('A1:L' . count($data));

        foreach ($book->getAllSheets() as $sheet) {
            foreach (range('A', $sheet->getHighestColumn()) as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
        }
        $book->setActiveSheetIndex(0);
        $tmp = tempnam(sys_get_temp_dir(), 'sqr');
        $file = $tmp . '.xlsx';
        @unlink($tmp);
        (new Xlsx($book))->save($file);
        return $file;
    }

    private function styleHeader(Worksheet $s, string $range): void
    {
        $st = $s->getStyle($range);
        $st->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $st->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0E8F8A');
        $s->freezePane('A' . ((int)preg_replace('/\D/', '', explode(':', $range)[0]) + 1));
    }
}
