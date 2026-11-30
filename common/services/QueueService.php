<?php

namespace common\services;

use common\helpers\QrToken;
use common\models\Patient;
use common\models\QueueEvent;
use common\models\QueueTicket as T;
use common\models\Route;
use common\models\RouteStep;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use common\models\Visit;
use common\services\his\HisAdapterInterface;
use Yii;
use yii\db\Connection;
use yii\db\Expression;

/**
 * กฎการทำงานของคิวทั้งหมด (write side). ทุกเมธอดทำงานใน transaction และบันทึก queue_event
 *
 * State machine (สไลด์ 11):
 *   WAITING → CALLED → (CALLED เรียกซ้ำ) → SERVING → COMPLETED → คิวขั้นถัดไปตาม route_step
 *   CALLED → SKIPPED → WAITING (แทรกเป็นลำดับถัดไป)
 *   CALLED/SERVING → HOLD → WAITING
 *   WAITING/SKIPPED/HOLD → CANCELLED
 */
class QueueService
{
    private const TRANSITIONS = [
        'call' => [T::WAITING],
        'recall' => [T::CALLED],
        'serve' => [T::CALLED],
        'skip' => [T::CALLED],
        'requeue' => [T::SKIPPED, T::HOLD],
        'hold' => [T::CALLED, T::SERVING],
        'finish' => [T::CALLED, T::SERVING],
        'transfer' => [T::WAITING, T::CALLED, T::SERVING, T::SKIPPED, T::HOLD],
        'cancel' => [T::WAITING, T::SKIPPED, T::HOLD],
    ];

    /** @var array<int,array{v:int,a:string}> จุดที่มีการเปลี่ยนแปลงใน transaction นี้ → ส่ง realtime หลัง commit */
    private array $touched = [];
    private ?\Closure $onOuterCommit = null;
    private ?\Closure $onOuterRollback = null;

    public function __construct(
        private readonly HisAdapterInterface $his,
        private ?Connection $db = null,
        private readonly ?Realtime $realtime = null,
    ) {
        $this->db ??= Yii::$app->db;
    }

    // ------------------------------------------------------------------ check-in

    /**
     * เข้าคิวด้วยการสแกน Barcode (VN) / QR (URL มี token) / พิมพ์ VN หรือ HN — FR-02, FR-03
     * สแกน VN เดิมที่จุดเดิมซ้ำ → คืนคิวเดิม ไม่ออกเลขใหม่
     *
     * @return array{ticket:T,existing:bool}
     */
    public function checkin(string $input, ServicePoint $point, ?int $userId = null): array
    {
        $vn = $this->resolveVn($input);

        return $this->tx(function () use ($vn, $point, $userId) {
            $visit = $this->syncVisit($vn);

            $existing = T::find()->where([
                'vn' => $vn,
                'service_point_id' => $point->id,
                'queue_date' => date('Y-m-d'),
                'status' => T::ACTIVE,
            ])->orderBy(['id' => SORT_DESC])->one();
            if ($existing) {
                return ['ticket' => $existing, 'existing' => true];
            }

            [$stepNo, $roomType] = $this->entryStep($visit, $point);
            $ageMonths = $visit->patient?->getAgeMonths();
            $priority = ($ageMonths !== null && $ageMonths < 12) ? T::PRIORITY_URGENT : T::PRIORITY_NORMAL;

            // ถ้าวันนี้ VN นี้เคยมีเลขที่จุดนี้แล้ว (เช่น กลับมาจากจุดอื่น) ใช้เลขเดิม
            $queueNo = $this->existingNumber($vn, $point) ?? $this->issueNumber($point);
            $ticket = $this->createTicket($visit->vn, $point, $roomType, $stepNo, $queueNo, $priority);
            $this->log($ticket, 'checkin', $userId, ['priority' => $priority]);
            return ['ticket' => $ticket, 'existing' => false];
        });
    }

    // ------------------------------------------------------------------ calling

    /** เรียกคิวถัดไปเข้าห้อง (คิวกลาง: ห้องใดว่างก็กดได้) — FR-04 */
    public function callNext(ServiceRoom $room, ?int $userId = null): ?T
    {
        return $this->tx(function () use ($room, $userId) {
            if (!$room->is_open) {
                throw new QueueException('ห้องนี้ปิดให้บริการอยู่');
            }
            $busy = T::find()->where([
                'service_room_id' => $room->id,
                'queue_date' => date('Y-m-d'),
                'status' => [T::CALLED, T::SERVING],
            ])->one();
            if ($busy) {
                throw new QueueException("ห้องนี้ยังมีคิว {$busy->queue_no} อยู่ กรุณากดเสร็จสิ้น ข้าม หรือพักก่อน");
            }

            $sql = T::find()
                ->where([
                    'service_point_id' => $room->service_point_id,
                    'queue_date' => date('Y-m-d'),
                    'room_type' => $room->room_type,
                    'status' => T::WAITING,
                ])
                ->andWhere(['or', ['service_room_id' => null], ['service_room_id' => $room->id]])
                ->orderBy(self::ORDER)
                ->limit(1)
                ->createCommand($this->db)->getRawSql() . ' FOR UPDATE';
            $ticket = T::findBySql($sql)->one();
            if (!$ticket) {
                return null;
            }
            $this->apply($ticket, 'call', [
                'status' => T::CALLED,
                'service_room_id' => $room->id,
                'call_count' => 1,
                'called_at' => self::now(),
            ], $userId, ['room' => $room->name]);
            return $ticket;
        });
    }

    /** เรียกคิวที่ระบุ (เช่น คิวนัดแพทย์) เข้าห้อง */
    public function callTicket(T $ticket, ServiceRoom $room, ?int $userId = null): T
    {
        if ((int)$ticket->service_point_id !== (int)$room->service_point_id) {
            throw new QueueException('คิวนี้อยู่คนละจุดบริการ');
        }
        return $this->tx(function () use ($ticket, $room, $userId) {
            $this->apply($ticket, 'call', [
                'status' => T::CALLED,
                'service_room_id' => $room->id,
                'room_type' => $room->room_type,
                'call_count' => 1,
                'called_at' => self::now(),
            ], $userId, ['room' => $room->name]);
            return $ticket;
        });
    }

    public function recall(T $ticket, ?int $userId = null): T
    {
        $max = (int)(Yii::$app->params['queue.maxCalls'] ?? 3);
        if ($ticket->call_count >= $max) {
            throw new QueueException("เรียกครบ {$max} ครั้งแล้ว กรุณากด \"ข้าม\"");
        }
        return $this->tx(function () use ($ticket, $userId) {
            $this->apply($ticket, 'recall', [
                'call_count' => $ticket->call_count + 1,
                'called_at' => self::now(),
            ], $userId, ['room' => $ticket->room?->name]);
            return $ticket;
        });
    }

    public function serve(T $ticket, ?int $userId = null): T
    {
        return $this->tx(fn() => $this->apply($ticket, 'serve', ['status' => T::SERVING, 'served_at' => self::now()], $userId));
    }

    /** ไม่มาตามเรียก */
    public function skip(T $ticket, ?int $userId = null): T
    {
        return $this->tx(fn() => $this->apply($ticket, 'skip', ['status' => T::SKIPPED, 'service_room_id' => null], $userId));
    }

    /** กลับมาจากข้าม/พัก → แทรกเป็นลำดับถัดไป */
    public function requeue(T $ticket, ?int $userId = null): T
    {
        return $this->tx(fn() => $this->apply($ticket, 'requeue', [
            'status' => T::WAITING,
            'priority' => max((int)$ticket->priority, T::PRIORITY_URGENT),
            'call_count' => 0,
        ], $userId));
    }

    /** พัก เช่น ส่ง Lab / X-ray — ผลกลับแล้วกลับเข้าห้องเดิม */
    public function hold(T $ticket, ?string $note = null, ?int $userId = null): T
    {
        return $this->tx(fn() => $this->apply($ticket, 'hold', ['status' => T::HOLD, 'note' => $note], $userId, ['note' => $note]));
    }

    public function cancel(T $ticket, ?int $userId = null): T
    {
        return $this->tx(fn() => $this->apply($ticket, 'cancel', ['status' => T::CANCELLED, 'finished_at' => self::now()], $userId));
    }

    // ------------------------------------------------------------------ finish / transfer

    /**
     * ปิดคิว แล้วสร้างคิวขั้นถัดไปตาม route_step อัตโนมัติ — FR-05
     *
     * @param bool $skipOptional ข้ามขั้นที่ is_optional (เช่น ไม่มีค่าใช้จ่าย → ไม่ต้องไปการเงิน)
     * @return T|null คิวขั้นถัดไป หรือ null ถ้าจบ Visit
     */
    public function finish(T $ticket, bool $skipOptional = false, ?int $userId = null): ?T
    {
        return $this->tx(function () use ($ticket, $skipOptional, $userId) {
            $now = self::now();
            $this->apply($ticket, 'finish', [
                'status' => T::COMPLETED,
                'served_at' => $ticket->served_at ?? $now,
                'finished_at' => $now,
            ], $userId);

            $next = $this->nextStep($ticket, $skipOptional);
            if (!$next) {
                return null;
            }
            $point = $next->servicePoint;
            $queueNo = ((int)$point->id === (int)$ticket->service_point_id)
                ? $ticket->queue_no
                : ($this->existingNumber($ticket->vn, $point) ?? $this->issueNumber($point));
            $new = $this->createTicket($ticket->vn, $point, $next->room_type, $next->step_no, $queueNo, (int)$ticket->priority);
            $this->log($new, 'checkin', $userId, ['from' => $ticket->queue_no, 'auto' => true]);
            return $new;
        });
    }

    /** ส่งต่อไปห้อง/จุดที่ระบุ (นอกเส้นทาง) */
    public function transfer(T $ticket, ServiceRoom $to, ?int $userId = null): T
    {
        return $this->tx(function () use ($ticket, $to, $userId) {
            $this->assertCan($ticket, 'transfer');
            if ((int)$to->service_point_id === (int)$ticket->service_point_id) {
                return $this->apply($ticket, 'transfer', [
                    'status' => T::WAITING,
                    'service_room_id' => $to->id,
                    'room_type' => $to->room_type,
                    'call_count' => 0,
                ], $userId, ['to' => $to->name]);
            }
            $this->apply($ticket, 'transfer', ['status' => T::COMPLETED, 'finished_at' => self::now()], $userId, ['to' => $to->name]);
            $point = $to->servicePoint;
            $queueNo = $this->existingNumber($ticket->vn, $point) ?? $this->issueNumber($point);
            $new = $this->createTicket($ticket->vn, $point, $to->room_type, (int)$ticket->step_no, $queueNo, (int)$ticket->priority, $to->id);
            $this->log($new, 'checkin', $userId, ['from' => $ticket->queue_no]);
            return $new;
        });
    }

    // ------------------------------------------------------------------ internals

    /** ลำดับคิว: priority → เวลาเข้าคิว */
    public const ORDER = ['priority' => SORT_DESC, 'checkin_at' => SORT_ASC, 'id' => SORT_ASC];

    /**
     * ออกเลขคิวแบบ atomic: upsert + LAST_INSERT_ID(expr) บน queue_counter
     * ไม่ซ้ำแม้หลายเครื่องกดพร้อมกัน และรีเซ็ตเองทุกวันเพราะ key รวม queue_date
     */
    public function issueNumber(ServicePoint $point, ?string $date = null): string
    {
        $date ??= date('Y-m-d');
        $this->db->createCommand(
            'INSERT INTO {{%queue_counter}} (service_point_id, queue_date, last_no) VALUES (:p, :d, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)',
            [':p' => $point->id, ':d' => $date]
        )->execute();
        $no = (int)$this->db->createCommand('SELECT LAST_INSERT_ID()')->queryScalar();
        return $point->prefix . str_pad((string)$no, 3, '0', STR_PAD_LEFT);
    }

    public function resolveVn(string $input): string
    {
        $input = trim($input);
        if ($input === '') {
            throw new QueueException('กรุณาสแกนหรือพิมพ์ VN / HN');
        }
        // QR บนใบนำทางเป็น URL ที่มี t=<token>
        if (preg_match('/[?&]t=([A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+)/', $input, $m) || preg_match('/^([A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]{16,})$/', $input, $m)) {
            $vn = QrToken::verify($m[1]);
            if ($vn === null) {
                throw new QueueException('QR ไม่ถูกต้องหรือหมดอายุ');
            }
            return $vn;
        }
        if ($this->his->findVisit($input)) {
            return $input;
        }
        $byHn = $this->his->findTodayVisitByHn($input);
        if ($byHn) {
            return $byHn['vn'];
        }
        throw new QueueException("ไม่พบ Visit วันนี้ของ \"{$input}\" ในระบบ HIS");
    }

    /** คัดลอก Visit/Patient ล่าสุดจาก HIS มาเก็บ (read-only sync) — ใช้ตอนเปิดแจ้งเตือนก่อนเข้าคิวด้วย */
    public function syncVisit(string $vn): Visit
    {
        $row = $this->his->findVisit($vn);
        if (!$row) {
            throw new QueueException("ไม่พบ VN {$vn} ในระบบ HIS");
        }
        if ($row['visit_date'] !== date('Y-m-d')) {
            throw new QueueException("VN {$vn} ไม่ใช่ Visit ของวันนี้");
        }
        $p = Patient::findOne($row['hn']) ?? new Patient(['hn' => $row['hn']]);
        $p->setAttributes(['pname' => $row['pname'], 'fname' => $row['fname'], 'lname' => $row['lname'], 'birthdate' => $row['birthdate']], false);
        $p->save(false);

        $v = Visit::findOne($vn) ?? new Visit(['vn' => $vn]);
        $v->hn = $row['hn'];
        $v->visit_date = $row['visit_date'];
        $v->synced_at = self::now();
        $v->save(false);
        $v->populateRelation('patient', $p);
        return $v;
    }

    /** หา step ที่ผู้ป่วยเข้ามาที่จุดนี้ และผูก route ให้ Visit ถ้ายังไม่มี */
    private function entryStep(Visit $visit, ServicePoint $point): array
    {
        if ($visit->route_id) {
            $done = (int)T::find()->where(['vn' => $visit->vn, 'status' => T::COMPLETED])->max('step_no');
            $step = RouteStep::find()->where(['route_id' => $visit->route_id, 'service_point_id' => $point->id])
                ->andWhere(['>', 'step_no', $done])->orderBy(['step_no' => SORT_ASC])->one();
            if ($step) {
                return [(int)$step->step_no, $step->room_type];
            }
        } else {
            $route = Route::find()->alias('r')
                ->innerJoin(RouteStep::tableName() . ' s', 's.route_id = r.id AND s.step_no = (SELECT MIN(step_no) FROM ' . RouteStep::tableName() . ' WHERE route_id = r.id)')
                ->where(['r.is_active' => 1, 's.service_point_id' => $point->id])
                ->orderBy(['r.id' => SORT_ASC])->one();
            if ($route) {
                $visit->route_id = $route->id;
                $visit->save(false);
                $first = $route->getSteps()->one();
                return [(int)$first->step_no, $first->room_type];
            }
        }
        // ไม่อยู่ในเส้นทาง: เข้าห้องประเภทแรกของจุดนี้
        $room = ServiceRoom::find()->where(['service_point_id' => $point->id])->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC])->one();
        if (!$room) {
            throw new QueueException("จุดบริการ {$point->name} ยังไม่ได้ตั้งค่าห้อง");
        }
        return [0, $room->room_type];
    }

    private function nextStep(T $ticket, bool $skipOptional): ?RouteStep
    {
        $routeId = Visit::find()->select('route_id')->where(['vn' => $ticket->vn])->scalar();
        if (!$routeId || (int)$ticket->step_no === 0) {
            return null;
        }
        $q = RouteStep::find()->with('servicePoint')->where(['route_id' => $routeId])
            ->andWhere(['>', 'step_no', $ticket->step_no])->orderBy(['step_no' => SORT_ASC]);
        if ($skipOptional) {
            $q->andWhere(['is_optional' => 0]);
        }
        return $q->one();
    }

    private function existingNumber(string $vn, ServicePoint $point): ?string
    {
        $no = T::find()->select('queue_no')
            ->where(['vn' => $vn, 'service_point_id' => $point->id, 'queue_date' => date('Y-m-d')])
            ->orderBy(['id' => SORT_DESC])->scalar();
        return $no ?: null;
    }

    private function createTicket(string $vn, ServicePoint $point, string $roomType, int $stepNo, string $queueNo, int $priority, ?int $roomId = null): T
    {
        $t = new T([
            'vn' => $vn,
            'queue_date' => date('Y-m-d'),
            'service_point_id' => $point->id,
            'service_room_id' => $roomId,
            'room_type' => $roomType,
            'queue_no' => $queueNo,
            'step_no' => $stepNo,
            'priority' => $priority,
            'status' => T::WAITING,
            'call_count' => 0,
            'checkin_at' => self::now(),
        ]);
        $t->save(false);
        return $t;
    }

    private function apply(T $ticket, string $action, array $attrs, ?int $userId, array $payload = []): T
    {
        $this->assertCan($ticket, $action);
        $ticket->setAttributes($attrs, false);
        $ticket->save(false);
        $this->log($ticket, $action, $userId, $payload + ['status' => $ticket->status, 'call_count' => (int)$ticket->call_count]);
        return $ticket;
    }

    private function assertCan(T $ticket, string $action): void
    {
        $ticket->refresh();
        if (!in_array($ticket->status, self::TRANSITIONS[$action], true)) {
            throw new QueueException("คิว {$ticket->queue_no} อยู่ในสถานะ \"{$ticket->getStatusLabel()}\" ทำรายการนี้ไม่ได้");
        }
    }

    private function log(T $ticket, string $action, ?int $userId, array $payload = []): void
    {
        $e = new QueueEvent([
            'queue_ticket_id' => $ticket->id,
            'service_point_id' => $ticket->service_point_id,
            'user_id' => $userId,
            'action' => $action,
            'payload' => $payload ?: null,
            'created_at' => self::now(),
        ]);
        $e->save(false);
        $this->touched[(int)$ticket->service_point_id] = ['v' => (int)$e->id, 'a' => $action];
    }

    /** @template R @param callable():R $fn @return R */
    private function tx(callable $fn)
    {
        $own = $this->db->getTransaction() === null;
        $tx = $own ? $this->db->beginTransaction() : null;
        try {
            $result = $fn();
            if ($own) {
                $tx->commit();
                $this->flushRealtime();
            } else {
                $this->deferUntilOuterCommit();
            }
            return $result;
        } catch (\Throwable $e) {
            if ($own) {
                $tx->rollBack();
                $this->touched = [];
            }
            throw $e;
        }
    }

    /** ถูกเรียกภายใน transaction ของคนอื่น: ส่ง realtime เมื่อ transaction นอกสุด commit เท่านั้น */
    private function deferUntilOuterCommit(): void
    {
        if ($this->onOuterCommit) {
            return;
        }
        $detach = function () {
            $this->db->off(Connection::EVENT_COMMIT_TRANSACTION, $this->onOuterCommit);
            $this->db->off(Connection::EVENT_ROLLBACK_TRANSACTION, $this->onOuterRollback);
            $this->onOuterCommit = $this->onOuterRollback = null;
        };
        $this->onOuterCommit = function () use ($detach) {
            $detach();
            $this->flushRealtime();
        };
        $this->onOuterRollback = function () use ($detach) {
            $detach();
            $this->touched = [];
        };
        $this->db->on(Connection::EVENT_COMMIT_TRANSACTION, $this->onOuterCommit);
        $this->db->on(Connection::EVENT_ROLLBACK_TRANSACTION, $this->onOuterRollback);
    }

    private function flushRealtime(): void
    {
        $touched = $this->touched;
        $this->touched = [];
        if (!$touched || !$this->realtime?->enabled) {
            return;
        }
        $codes = ServicePoint::find()->select('code')->where(['id' => array_keys($touched)])->indexBy('id')->column($this->db);
        $messages = [];
        foreach ($touched as $pointId => $t) {
            if (isset($codes[$pointId])) {
                $messages[Realtime::pointChannel($codes[$pointId])] = ['p' => $codes[$pointId], 'v' => $t['v'], 'a' => $t['a']];
            }
        }
        $this->realtime->publish($messages);
    }

    private static function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
