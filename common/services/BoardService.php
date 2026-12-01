<?php

namespace common\services;

use common\helpers\NameMasker;
use common\models\Announcement;
use common\models\QueueEvent;
use common\models\QueueTicket as T;
use common\models\RouteStep;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use common\models\Visit;
use Yii;
use yii\db\Expression;

/**
 * Read side: ข้อมูลสำหรับจอทีวี, หน้าจอเจ้าหน้าที่ และหน้าผู้ปกครอง
 * `version` = id ล่าสุดของ queue_event ของจุด — client ใช้ตรวจว่ามีอะไรเปลี่ยน
 */
class BoardService
{
    private const DEFAULT_SERVICE_SECONDS = 480;

    public function version(int $pointId): int
    {
        return (int)QueueEvent::find()->where(['service_point_id' => $pointId])->max('id');
    }

    /** จอแสดงคิว Android TV (ชื่อปิดบัง) */
    public function display(ServicePoint $point): array
    {
        $today = date('Y-m-d');
        $rooms = $point->rooms;

        $current = T::find()->with(['visit.patient'])
            ->where(['service_point_id' => $point->id, 'queue_date' => $today, 'status' => [T::CALLED, T::SERVING]])
            ->orderBy(['called_at' => SORT_DESC])->all();
        $byRoom = [];
        foreach ($current as $t) {
            $byRoom[$t->service_room_id] ??= $t;
        }

        $roomRows = [];
        foreach ($rooms as $r) {
            $t = $byRoom[$r->id] ?? null;
            $roomRows[] = [
                'id' => $r->id,
                'name' => $r->name,
                'color' => $r->color ?: $point->color,
                'is_open' => (bool)$r->is_open,
                'queue_no' => $t?->queue_no,
                'name_masked' => $t ? self::masked($t) : null,
                'status' => $t?->status,
                'called_at' => $t?->called_at,
            ];
        }

        $lastCall = QueueEvent::find()->with('ticket.room')
            ->where(['service_point_id' => $point->id, 'action' => ['call', 'recall']])
            ->andWhere(['>=', 'created_at', $today])
            ->orderBy(['id' => SORT_DESC])->one();

        return [
            'version' => $this->version($point->id),
            'point' => ['code' => $point->code, 'name' => $point->name, 'name_en' => $point->name_en, 'color' => $point->color],
            'rooms' => $roomRows,
            'waiting' => array_map(fn(T $t) => ['queue_no' => $t->queue_no, 'priority' => (int)$t->priority],
                $this->waitingQuery($point->id)->limit(12)->all()),
            'waitingCount' => (int)$this->waitingQuery($point->id)->count(),
            'skipped' => T::find()->select('queue_no')->where(['service_point_id' => $point->id, 'queue_date' => $today, 'status' => T::SKIPPED])
                ->orderBy(['id' => SORT_ASC])->limit(8)->column(),
            'lastCall' => $lastCall && $lastCall->ticket ? [
                'id' => (int)$lastCall->id,
                'queue_no' => $lastCall->ticket->queue_no,
                'room' => $lastCall->payload['room'] ?? $lastCall->ticket->room?->name,
                'name_masked' => self::masked($lastCall->ticket),
            ] : null,
            'avgWaitMinutes' => $this->avgWaitMinutes($point->id),
            'announcements' => Announcement::find()->select('message')
                ->where(['is_active' => 1])->andWhere(['or', ['service_point_id' => null], ['service_point_id' => $point->id]])
                ->orderBy(['sort_order' => SORT_ASC])->column(),
            'serverTime' => date('c'),
        ];
    }

    /** หน้าจอเจ้าหน้าที่ประจำห้อง (ชื่อเต็ม) */
    public function room(ServiceRoom $room): array
    {
        $today = date('Y-m-d');
        $current = T::find()->with(['visit.patient'])
            ->where(['service_room_id' => $room->id, 'queue_date' => $today, 'status' => [T::CALLED, T::SERVING]])
            ->orderBy(['called_at' => SORT_DESC])->one();

        $waiting = $this->waitingQuery($room->service_point_id, $room->room_type)
            ->andWhere(['or', ['service_room_id' => null], ['service_room_id' => $room->id]])
            ->with('visit.patient')->limit(50)->all();
        $parked = T::find()->with(['visit.patient', 'room'])
            ->where(['service_point_id' => $room->service_point_id, 'queue_date' => $today, 'status' => [T::SKIPPED, T::HOLD]])
            ->orderBy(['id' => SORT_ASC])->all();

        $done = (int)T::find()->where(['service_room_id' => $room->id, 'queue_date' => $today, 'status' => T::COMPLETED])->count();

        return [
            'version' => $this->version($room->service_point_id),
            'room' => ['id' => $room->id, 'name' => $room->name, 'type' => $room->room_type, 'is_open' => (bool)$room->is_open],
            'current' => $current ? self::staffRow($current) + [
                'call_count' => (int)$current->call_count,
                'called_at' => $current->called_at,
                'age' => $current->visit?->patient?->getAgeText(),
            ] : null,
            'waiting' => array_map([self::class, 'staffRow'], $waiting),
            'parked' => array_map(fn(T $t) => self::staffRow($t) + ['status' => $t->status, 'status_label' => $t->getStatusLabel(), 'note' => $t->note], $parked),
            'stats' => [
                'done' => $done,
                'avgServiceMinutes' => round($this->avgServiceSeconds($room->service_point_id, $room->room_type) / 60, 1),
            ],
            'maxCalls' => (int)(Yii::$app->params['queue.maxCalls'] ?? 3),
        ];
    }

    /** หน้าผู้ปกครอง (PWA) — ไม่แสดงข้อมูลทางการแพทย์ */
    public function patient(string $vn): ?array
    {
        return $this->patientState($vn)['data'] ?? null;
    }

    /**
     * สถานะผู้ป่วย + ticket ภายใน (ใช้ทั้งหน้าผู้ปกครองและตัวส่งแจ้งเตือน)
     * @return array{data:array,active:?T,previous:?T}|null
     */
    public function patientState(string $vn): ?array
    {
        $visit = Visit::find()->with(['patient', 'route.steps.servicePoint'])->where(['vn' => $vn])->one();
        if (!$visit) {
            return null;
        }
        $tickets = T::find()->with(['servicePoint', 'room'])->where(['vn' => $vn, 'queue_date' => date('Y-m-d')])->orderBy(['id' => SORT_ASC])->all();
        $active = null;
        foreach (array_reverse($tickets) as $t) {
            if ($t->isActive()) {
                $active = $t;
                break;
            }
        }

        $ahead = null;
        $eta = null;
        $nowCalling = null;
        if ($active) {
            if ($active->status === T::WAITING) {
                $ahead = (int)$this->waitingQuery($active->service_point_id, $active->room_type)
                    ->andWhere(['or',
                        ['>', 'priority', $active->priority],
                        ['and', ['priority' => $active->priority], ['<', 'checkin_at', $active->checkin_at]],
                        ['and', ['priority' => $active->priority], ['checkin_at' => $active->checkin_at], ['<', 'id', $active->id]],
                    ])->count();
                $open = max(1, (int)ServiceRoom::find()->where(['service_point_id' => $active->service_point_id, 'room_type' => $active->room_type, 'is_open' => 1])->count());
                $eta = (int)ceil(($ahead + 1) * $this->avgServiceSeconds($active->service_point_id, $active->room_type) / $open / 60);
            }
            $nowCalling = T::find()->select('queue_no')
                ->where(['service_point_id' => $active->service_point_id, 'queue_date' => date('Y-m-d'), 'status' => [T::CALLED, T::SERVING], 'room_type' => $active->room_type])
                ->orderBy(['called_at' => SORT_DESC])->scalar() ?: null;
        }

        $previous = null;
        if ($active) {
            foreach ($tickets as $t) {
                if ($t->id < $active->id) {
                    $previous = $t;
                }
            }
        }

        $data = [
            'version' => $active ? $this->version($active->service_point_id) : 0,
            'vn_masked' => substr($vn, 0, -2) . '**',
            'name_masked' => $visit->patient ? $visit->patient->getDisplayName() : '',
            'ticket' => $active ? [
                'queue_no' => $active->queue_no,
                'point' => $active->servicePoint->name,
                'step_label' => $this->stepLabel($visit, $active),
                'status' => $active->status,
                'status_label' => $active->getStatusLabel(),
                'room' => $active->room?->name,
                'call_count' => (int)$active->call_count,
                'ahead' => $ahead,
                'eta_minutes' => $eta,
                'now_calling' => $nowCalling,
            ] : null,
            'finished' => !$active && $tickets !== [],
            'journey' => $this->journey($visit, $tickets),
            'notifyBefore' => (int)(Yii::$app->params['queue.notifyBefore'] ?? 3),
        ];
        return ['data' => $data, 'active' => $active, 'previous' => $previous];
    }

    // ------------------------------------------------------------------ helpers

    public function waitingQuery(int $pointId, ?string $roomType = null)
    {
        return T::find()
            ->where(['service_point_id' => $pointId, 'queue_date' => date('Y-m-d'), 'status' => T::WAITING])
            ->andFilterWhere(['room_type' => $roomType])
            ->orderBy(QueueService::ORDER);
    }

    /** เวลาบริการโดยทั่วไปของ 10 คิวล่าสุด (มัธยฐาน เรียก → เสร็จ) — คิวที่ค้างนานผิดปกติไม่ทำให้ ETA เพี้ยน */
    public function avgServiceSeconds(int $pointId, ?string $roomType = null): int
    {
        $rows = T::find()
            ->select(new Expression('TIMESTAMPDIFF(SECOND, called_at, finished_at)'))
            ->where(['service_point_id' => $pointId, 'queue_date' => date('Y-m-d'), 'status' => T::COMPLETED])
            ->andWhere(['not', ['called_at' => null]])
            ->andFilterWhere(['room_type' => $roomType])
            ->orderBy(['finished_at' => SORT_DESC])->limit(10)->column();
        $rows = array_filter(array_map('intval', $rows), fn($s) => $s > 0);
        if (!$rows) {
            return self::DEFAULT_SERVICE_SECONDS;
        }
        sort($rows);
        $n = count($rows);
        return (int)($n % 2 ? $rows[intdiv($n, 2)] : ($rows[$n / 2 - 1] + $rows[$n / 2]) / 2);
    }

    /** เวลารอเฉลี่ยวันนี้ (เข้าคิว → ถูกเรียก) */
    public function avgWaitMinutes(int $pointId): ?int
    {
        $avg = T::find()->select(new Expression('AVG(TIMESTAMPDIFF(SECOND, checkin_at, called_at))'))
            ->where(['service_point_id' => $pointId, 'queue_date' => date('Y-m-d')])
            ->andWhere(['not', ['called_at' => null]])->scalar();
        return $avg === null ? null : (int)round($avg / 60);
    }

    private function journey(Visit $visit, array $tickets): array
    {
        $steps = [['label' => 'เวชระเบียน (ออก VN)', 'state' => 'done', 'time' => null]];
        $byStep = [];
        foreach ($tickets as $t) {
            $byStep[$t->step_no] = $t;
        }
        if ($visit->route) {
            foreach ($visit->route->steps as $s) {
                $t = $byStep[$s->step_no] ?? null;
                $state = !$t ? 'pending' : ($t->status === T::COMPLETED ? 'done' : ($t->status === T::CANCELLED ? 'skipped' : 'current'));
                $steps[] = [
                    'label' => $s->label,
                    'state' => $state,
                    'time' => $t && $t->finished_at ? substr($t->finished_at, 11, 5) : null,
                    'optional' => (bool)$s->is_optional,
                ];
            }
        } else {
            foreach ($tickets as $t) {
                $steps[] = ['label' => $t->servicePoint->name, 'state' => $t->isActive() ? 'current' : 'done', 'time' => $t->finished_at ? substr($t->finished_at, 11, 5) : null];
            }
        }
        return $steps;
    }

    private function stepLabel(Visit $visit, T $t): string
    {
        if ($visit->route_id) {
            $label = RouteStep::find()->select('label')->where(['route_id' => $visit->route_id, 'step_no' => $t->step_no])->scalar();
            if ($label) {
                return $label;
            }
        }
        return ServiceRoom::TYPES[$t->room_type] ?? $t->room_type;
    }

    private static function masked(T $t): string
    {
        $p = $t->visit?->patient;
        return $p ? NameMasker::mask($p->pname, $p->fname, $p->lname) : '';
    }

    private static function staffRow(T $t): array
    {
        $p = $t->visit?->patient;
        return [
            'id' => (int)$t->id,
            'queue_no' => $t->queue_no,
            'vn' => $t->vn,
            'hn' => $p?->hn,
            'name' => $p?->getFullname(),
            'priority' => (int)$t->priority,
            'room_id' => $t->service_room_id ? (int)$t->service_room_id : null,
            'room' => $t->room?->name,
            'wait_minutes' => (int)floor((time() - strtotime($t->checkin_at)) / 60),
            'checkin_at' => substr($t->checkin_at, 11, 5),
        ];
    }
}
