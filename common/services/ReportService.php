<?php

namespace common\services;

use common\models\QueueTicket as T;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use yii\db\Query;

/**
 * ตัวชี้วัดสำหรับ Dashboard / รายงาน (FR-12)
 *
 * นิยาม (ใช้เหมือนกันทุกหน้าและในไฟล์ Excel):
 * - เวลารอ   = เรียกครั้งแรก − เข้าคิว (คิวที่ถูกข้ามแล้วกลับมา ไม่นับเวลาหลังถูกข้ามเป็นเวลารอ)
 * - เวลาบริการ = เสร็จสิ้น − ถูกเรียก (เฉพาะคิวที่เสร็จสิ้น)
 * - ไม่มาตามเรียก = คิวที่จบวันในสถานะ "ข้าม"
 * ใช้ค่ามัธยฐาน (median) เป็นค่าหลัก เพราะคิวที่ค้างนานผิดปกติไม่ดึงค่าให้เพี้ยน และแสดง P90 คู่กัน
 * ไม่มีชื่อ/VN/HN ในผลลัพธ์ใด ๆ
 */
class ReportService
{
    public const MAX_DAYS = 93;
    public const HOURS = [7, 8, 9, 10, 11, 12, 13, 14, 15, 16];

    /** แถวคิวในช่วงวันที่ (ไม่มีข้อมูลผู้ป่วย) */
    public function rows(string $from, string $to, ?int $pointId = null): array
    {
        $firstCall = (new Query())->select('MIN(e.created_at)')->from('{{%queue_event}} e')
            ->where('e.queue_ticket_id = t.id')->andWhere(['e.action' => 'call']);
        $rows = (new Query())
            ->select(['t.id', 't.vn', 't.queue_date', 't.service_point_id', 't.service_room_id', 't.room_type', 't.queue_no',
                't.status', 't.priority', 't.checkin_at', 't.called_at', 't.finished_at', 'first_call' => $firstCall])
            ->from(['t' => T::tableName()])
            ->where(['between', 't.queue_date', $from, $to])
            ->andFilterWhere(['t.service_point_id' => $pointId])
            ->orderBy(['t.id' => SORT_ASC])->all();
        foreach ($rows as &$r) {
            $r['wait'] = $r['first_call'] ? max(0, strtotime($r['first_call']) - strtotime($r['checkin_at'])) : null;
            $r['service'] = $r['status'] === T::COMPLETED && $r['called_at'] && $r['finished_at']
                ? max(0, strtotime($r['finished_at']) - strtotime($r['called_at'])) : null;
            $r['hour'] = (int)substr($r['checkin_at'], 11, 2);
        }
        return $rows;
    }

    /** count/mean/median/p90/max (นาที, ทศนิยม 1) ของรายการวินาที */
    public static function stats(array $seconds): array
    {
        $v = array_values(array_filter($seconds, fn($s) => $s !== null));
        sort($v);
        $n = count($v);
        if (!$n) {
            return ['n' => 0, 'mean' => null, 'median' => null, 'p90' => null, 'max' => null];
        }
        $q = function (float $p) use ($v, $n) {   // nearest-rank แบบ interpolation
            $i = ($n - 1) * $p;
            $lo = (int)floor($i);
            $hi = (int)ceil($i);
            return $v[$lo] + ($v[$hi] - $v[$lo]) * ($i - $lo);
        };
        $m = fn($s) => round($s / 60, 1);
        return ['n' => $n, 'mean' => $m(array_sum($v) / $n), 'median' => $m($q(.5)), 'p90' => $m($q(.9)), 'max' => $m($v[$n - 1])];
    }

    private static function summarize(array $rows): array
    {
        $wait = self::stats(array_column($rows, 'wait'));
        $service = self::stats(array_column($rows, 'service'));
        $by = fn(string $s) => count(array_filter($rows, fn($r) => $r['status'] === $s));
        return [
            'visits' => count(array_unique(array_column($rows, 'vn'))),
            'tickets' => count($rows),
            'completed' => $by(T::COMPLETED),
            'noshow' => $by(T::SKIPPED),
            'cancelled' => $by(T::CANCELLED),
            'priority' => count(array_filter($rows, fn($r) => (int)$r['priority'] > 0)),
            'wait' => $wait,
            'service' => $service,
        ];
    }

    /** สรุปทั้งช่วง ต่อจุดบริการ + รวม */
    public function summary(string $from, string $to, ?int $pointId = null): array
    {
        $rows = $this->rows($from, $to, $pointId);
        $out = ['all' => self::summarize($rows), 'points' => []];
        foreach ($this->points($pointId) as $p) {
            $out['points'][] = ['point' => $p] + self::summarize(array_filter($rows, fn($r) => (int)$r['service_point_id'] === (int)$p->id));
        }
        return $out;
    }

    /** รายวัน (เรียงวันที่) — วันที่ไม่มีคิวแสดงเป็น 0 */
    public function daily(string $from, string $to, ?int $pointId = null, ?array $rows = null): array
    {
        $rows ??= $this->rows($from, $to, $pointId);
        $byDate = [];
        foreach ($rows as $r) {
            $byDate[$r['queue_date']][] = $r;
        }
        $out = [];
        for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
            $date = date('Y-m-d', $d);
            $out[] = ['date' => $date] + self::summarize($byDate[$date] ?? []);
        }
        return $out;
    }

    /** รายชั่วโมงตามเวลาเข้าคิว: จำนวนเข้าคิวเฉลี่ยต่อวัน + มัธยฐานเวลารอ */
    public function hourly(array $rows, int $days): array
    {
        $out = [];
        foreach (self::HOURS as $h) {
            $in = array_filter($rows, fn($r) => $r['hour'] === $h);
            $out[] = ['hour' => $h, 'arrivals' => count($in), 'perDay' => round(count($in) / max(1, $days), 1),
                'wait' => self::stats(array_column($in, 'wait'))['median']];
        }
        return $out;
    }

    /** ตาราง วันในสัปดาห์ × ชั่วโมง: จำนวนเข้าคิวเฉลี่ยต่อวัน (ใช้วางกำลังคน) */
    public function heatmap(array $rows, string $from, string $to): array
    {
        $daysOfWeek = array_fill(1, 7, 0);
        for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
            $daysOfWeek[(int)date('N', $d)]++;
        }
        $grid = [];
        foreach ($rows as $r) {
            $dow = (int)date('N', strtotime($r['queue_date']));
            $grid[$dow][$r['hour']] = ($grid[$dow][$r['hour']] ?? 0) + 1;
        }
        $out = [];
        foreach (range(1, 7) as $dow) {
            foreach (self::HOURS as $h) {
                $out[$dow][$h] = $daysOfWeek[$dow] ? round(($grid[$dow][$h] ?? 0) / $daysOfWeek[$dow], 1) : null;
            }
        }
        return $out;
    }

    /** รายห้อง: จำนวนที่ให้บริการเสร็จ + เวลาบริการ */
    public function byRoom(array $rows, ?int $pointId = null): array
    {
        $rooms = ServiceRoom::find()->with('servicePoint')->andFilterWhere(['service_point_id' => $pointId])
            ->orderBy(['service_point_id' => SORT_ASC, 'sort_order' => SORT_ASC])->all();
        $out = [];
        foreach ($rooms as $room) {
            $in = array_filter($rows, fn($r) => (int)$r['service_room_id'] === (int)$room->id && $r['status'] === T::COMPLETED);
            $out[] = ['room' => $room, 'completed' => count($in), 'service' => self::stats(array_column($in, 'service'))];
        }
        return $out;
    }

    /** Dashboard วันนี้ (ต่อจุด) */
    public function today(): array
    {
        $today = date('Y-m-d');
        $rows = $this->rows($today, $today);
        $now = time();
        $points = [];
        foreach ($this->points() as $p) {
            $in = array_values(array_filter($rows, fn($r) => (int)$r['service_point_id'] === (int)$p->id));
            $waiting = array_filter($in, fn($r) => $r['status'] === T::WAITING);
            $longest = $waiting ? max(array_map(fn($r) => $now - strtotime($r['checkin_at']), $waiting)) : null;
            $rooms = ServiceRoom::find()->where(['service_point_id' => $p->id]);
            $points[] = ['point' => ['id' => (int)$p->id, 'code' => $p->code, 'name' => $p->name, 'color' => $p->color]] + self::summarize($in) + [
                'waiting' => count($waiting),
                'inService' => count(array_filter($in, fn($r) => in_array($r['status'], [T::CALLED, T::SERVING], true))),
                'longestWaitMin' => $longest === null ? null : (int)floor($longest / 60),
                'roomsOpen' => (int)(clone $rooms)->andWhere(['is_open' => 1])->count(),
                'roomsTotal' => (int)$rooms->count(),
            ];
        }
        return [
            'date' => $today,
            'updatedAt' => date('H:i:s'),
            'all' => self::summarize($rows) + ['waiting' => array_sum(array_column($points, 'waiting'))],
            'points' => $points,
            'hourly' => $this->hourly($rows, 1),
        ];
    }

    /** @return ServicePoint[] */
    private function points(?int $pointId = null): array
    {
        return ServicePoint::find()->where(['is_active' => 1])->andFilterWhere(['id' => $pointId])->orderBy('sort_order')->all();
    }
}
