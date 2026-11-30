<?php

declare(strict_types=1);

namespace common\tests\Unit\Services;

use Codeception\Test\Unit;
use common\models\NotifyLog;
use common\models\NotifySubscription as Sub;
use common\models\QueueTicket as T;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use common\services\BoardService;
use common\services\notify\LineClient;
use common\services\notify\LineSender;
use common\services\notify\Message;
use common\services\notify\Notifier;
use common\services\notify\SenderInterface;
use common\services\notify\SendResult;
use common\services\notify\WebPushSender;
use common\services\QueueService;
use console\controllers\NotifyController;
use console\controllers\SeedController;
use frontend\controllers\LineController;
use Yii;

final class SpySender implements SenderInterface
{
    /** @var array<int,array{sub:int,keys:string[],title:string,body:string}> */
    public array $sent = [];
    public ?SendResult $next = null;

    public function send(Sub $sub, Message $m): SendResult
    {
        $this->sent[] = ['sub' => (int)$sub->id, 'keys' => $m->keys, 'title' => $m->title, 'body' => $m->body];
        return $this->next ?? new SendResult(true);
    }
}

final class FakeLineClient extends LineClient
{
    public array $calls = [];
    public array $response = [200, '{}'];

    protected function request(string $path, array $payload, ?string $retryKey = null): array
    {
        $this->calls[] = [$path, $payload, $retryKey];
        return $this->response;
    }
}

final class NotifierTest extends Unit
{
    private QueueService $q;
    private SpySender $spy;
    private Notifier $n;
    private string $vnPrefix;

    protected function _before(): void
    {
        Yii::$app->params = array_merge(Yii::$app->params, [
            'qrSecret' => 'unit-test-secret', 'publicBaseUrl' => 'http://test', 'hospitalName' => 'รพ.ทดสอบ',
            'queue.maxCalls' => 3, 'queue.notifyBefore' => 3,
        ]);
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        $seed->actionDemo(10);
        ob_end_clean();
        Sub::deleteAll();
        $this->q = Yii::$container->get(QueueService::class);
        $this->spy = new SpySender();
        $this->n = new Notifier(Yii::$container->get(BoardService::class), ['webpush' => $this->spy, 'line' => $this->spy]);
        $this->vnPrefix = sprintf('%02d', ((int)date('Y') + 543) % 100) . date('md');
    }

    private function vn(int $i): string
    {
        return $this->vnPrefix . sprintf('%06d', $i);
    }

    private function room(string $point, string $code): ServiceRoom
    {
        return ServiceRoom::findOne(['service_point_id' => ServicePoint::findOne(['code' => $point])->id, 'code' => $code]);
    }

    private function sub(string $vn, string $channel = 'webpush', array $extra = []): Sub
    {
        $s = new Sub(array_merge([
            'vn' => $vn, 'channel' => $channel, 'status' => Sub::ACTIVE, 'endpoint' => '{}',
            'endpoint_hash' => hash('sha256', $vn . $channel . microtime()), 'notify_before' => 3,
            'expires_at' => Sub::endOfToday(), 'created_at' => date('Y-m-d H:i:s'),
        ], $extra));
        $s->save(false);
        return $s;
    }

    private function checkinMany(int $n): void
    {
        $ped = ServicePoint::findOne(['code' => 'PED']);
        for ($i = 1; $i <= $n; $i++) {
            $this->q->checkin($this->vn($i), $ped);
        }
    }

    private function pointIds(string ...$codes): array
    {
        return array_map(fn($c) => (int)ServicePoint::findOne(['code' => $c])->id, $codes);
    }

    // ---------------------------------------------------------------- rules

    public function testFarFromTurnSendsNothingThenNearOnce(): void
    {
        $this->checkinMany(6);
        $this->sub($this->vn(6));
        verify($this->n->processPoints($this->pointIds('PED')))->equals(0);   // 5 คิวก่อนหน้า

        $scr = $this->room('PED', 'SCR');
        $this->q->callNext($scr);
        $this->q->finish(T::find()->where(['status' => T::CALLED])->one(), false);
        $this->q->callNext($scr);   // เหลือ 3 คิวก่อนหน้า → ยังไม่ถึงเกณฑ์ (< 3)
        verify($this->n->processPoints($this->pointIds('PED')))->equals(0);

        $this->q->finish(T::find()->where(['status' => T::CALLED])->one(), false);
        $this->q->callNext($scr);   // เหลือ 2
        verify($this->n->processPoints($this->pointIds('PED')))->equals(1);
        verify($this->spy->sent[0]['keys'])->equals(['near:' . T::findOne(['vn' => $this->vn(6)])->id]);
        verify($this->spy->sent[0]['title'])->stringContainsString('ใกล้ถึงคิว K006');

        verify($this->n->processPoints($this->pointIds('PED')))->equals(0);   // ไม่ส่งซ้ำ
    }

    public function testCalledAndEachRecallNotify(): void
    {
        $this->checkinMany(1);
        $sub = $this->sub($this->vn(1));
        $t = $this->q->callNext($this->room('PED', 'SCR'));
        $this->n->processPoints($this->pointIds('PED'));
        $t->refresh();
        $this->q->recall($t);
        $this->n->processPoints($this->pointIds('PED'));

        $keys = array_column($this->spy->sent, 'keys');
        verify($keys)->equals([["call:{$t->id}:1"], ["call:{$t->id}:2"]]);
        verify($this->spy->sent[0]['body'])->stringContainsString('คัดกรอง');
        verify((int)NotifyLog::find()->where(['subscription_id' => $sub->id, 'result' => 'sent'])->count())->equals(2);
    }

    public function testSkippedNotifies(): void
    {
        $this->checkinMany(1);
        $this->sub($this->vn(1));
        $t = $this->q->callNext($this->room('PED', 'SCR'));
        $this->n->processPoints($this->pointIds('PED'));
        $this->q->skip($t);
        $this->n->processPoints($this->pointIds('PED'));
        verify(end($this->spy->sent)['keys'])->equals(["skip:{$t->id}"]);
    }

    public function testMoveToCashierSendsOneCombinedMessage(): void
    {
        $this->checkinMany(1);
        $this->sub($this->vn(1));
        $t = $this->q->callNext($this->room('PED', 'SCR'));
        $t2 = $this->q->finish($t, false);
        $this->q->callTicket($t2, $this->room('PED', 'EX1'));
        $this->spy->sent = [];
        $t2->refresh();
        $f = $this->q->finish($t2, false);

        verify($this->n->processPoints($this->pointIds('PED', 'FIN')))->equals(1);
        verify($this->spy->sent[0]['keys'])->equals(["next:{$f->id}", "near:{$f->id}"]);
        verify($this->spy->sent[0]['title'])->stringContainsString('ห้องการเงิน');
        verify($this->spy->sent[0]['body'])->stringContainsString($f->queue_no);
        verify($this->n->processPoints($this->pointIds('FIN')))->equals(0);   // near ถูกนับรวมแล้ว
    }

    // ---------------------------------------------------------------- delivery

    public function testBothChannelsGetTheSameMessageAndInactiveSubsAreIgnored(): void
    {
        $this->checkinMany(1);
        $this->sub($this->vn(1), 'webpush');
        $this->sub($this->vn(1), 'line', ['endpoint' => 'Uabc']);
        $this->sub($this->vn(1), 'webpush', ['status' => Sub::REVOKED]);
        $this->sub($this->vn(1), 'line', ['status' => Sub::PENDING]);
        $this->sub($this->vn(1), 'webpush', ['expires_at' => date('Y-m-d H:i:s', time() - 60)]);
        $this->q->callNext($this->room('PED', 'SCR'));

        verify($this->n->processPoints($this->pointIds('PED')))->equals(2);
    }

    public function testGoneEndpointIsRevokedAndFailureIsNotRetried(): void
    {
        $this->checkinMany(1);
        $sub = $this->sub($this->vn(1));
        $this->spy->next = new SendResult(false, true, '410 Gone');
        $this->q->callNext($this->room('PED', 'SCR'));

        verify($this->n->processPoints($this->pointIds('PED')))->equals(0);
        $sub->refresh();
        verify($sub->status)->equals(Sub::REVOKED);
        verify(NotifyLog::findOne(['subscription_id' => $sub->id])->error)->equals('410 Gone');
    }

    public function testWorkerStartsAtCurrentEventsThenFollowsNewOnes(): void
    {
        $this->checkinMany(1);
        $this->sub($this->vn(1));
        Yii::$container->setSingleton(Notifier::class, $this->n);
        try {
            $c = new NotifyController('notify', Yii::$app);
            verify($c->runOnce())->equals(0);   // ครั้งแรกตั้ง cursor ไม่ย้อนส่ง
            $this->q->callNext($this->room('PED', 'SCR'));
            verify($c->runOnce())->equals(1);
            verify($c->runOnce())->equals(0);
        } finally {
            Yii::$container->clear(Notifier::class);
        }
    }

    // ---------------------------------------------------------------- web push / line

    public function testOnlyKnownPushServicesAreAccepted(): void
    {
        verify(WebPushSender::isAllowedEndpoint('https://fcm.googleapis.com/fcm/send/abc'))->true();
        verify(WebPushSender::isAllowedEndpoint('https://web.push.apple.com/QFx'))->true();
        verify(WebPushSender::isAllowedEndpoint('https://updates.push.services.mozilla.com/wpush/v2/x'))->true();
        verify(WebPushSender::isAllowedEndpoint('http://fcm.googleapis.com/x'))->false();
        verify(WebPushSender::isAllowedEndpoint('https://169.254.169.254/latest'))->false();
        verify(WebPushSender::isAllowedEndpoint('https://fcm.googleapis.com.evil.example/x'))->false();
        verify(WebPushSender::isAllowedEndpoint('https://user@fcm.googleapis.com/x'))->false();
        verify(WebPushSender::isAllowedEndpoint('https://fcm.googleapis.com:8443/x'))->false();
    }

    public function testLineSignatureVerification(): void
    {
        $line = new LineClient('token', 'channel-secret', '@sq');
        $body = '{"events":[]}';
        $sig = base64_encode(hash_hmac('sha256', $body, 'channel-secret', true));
        verify($line->verifySignature($body, $sig))->true();
        verify($line->verifySignature($body . ' ', $sig))->false();
        verify($line->verifySignature($body, ''))->false();
        verify($line->oaMessageUrl('รับแจ้งเตือนคิว SQ-ABC234'))->stringStartsWith('https://line.me/R/oaMessage/%40sq/?');
    }

    public function testLineLinkCodeBindsUserAndCancelStops(): void
    {
        $this->checkinMany(1);
        $pending = $this->sub($this->vn(1), 'line', ['status' => Sub::PENDING, 'endpoint' => '', 'endpoint_hash' => null, 'link_code' => 'SQ-ABC234']);
        $c = new LineController('line', Yii::$app);
        $ev = fn(string $text) => ['type' => 'message', 'source' => ['type' => 'user', 'userId' => 'U123'], 'message' => ['type' => 'text', 'text' => $text]];

        $reply = $c->handle($ev('รับแจ้งเตือนคิว sq-abc234'));
        verify($reply[0])->stringContainsString('เชื่อมต่อแล้ว');
        verify($reply[0])->stringContainsString('K001');
        $pending->refresh();
        verify([$pending->status, $pending->endpoint, $pending->link_code])->equals([Sub::ACTIVE, 'U123', null]);

        verify($c->handle($ev('SQ-ABC234'))[0])->stringContainsString('ใช้ไม่ได้');   // ใช้ซ้ำไม่ได้
        verify($c->handle($ev('ยกเลิก'))[0])->stringContainsString('หยุดแจ้งเตือน');
        $pending->refresh();
        verify($pending->status)->equals(Sub::REVOKED);
    }

    public function testLineSenderUsesStableRetryKeyAndDetectsBadUser(): void
    {
        $this->checkinMany(1);
        $sub = $this->sub($this->vn(1), 'line', ['endpoint' => 'U999']);
        $fake = new FakeLineClient('t', 's', '@sq');
        $sender = new LineSender($fake);
        $m = new Message(['call:1:1'], '🔔 ถึงคิว K001 แล้ว', 'เชิญที่ ห้องตรวจ 1', 'http://test/q', 'sq-1');

        verify($sender->send($sub, $m)->ok)->true();
        $sender->send($sub, $m);
        [$path, $payload, $key1] = $fake->calls[0];
        verify($path)->equals('/v2/bot/message/push');
        verify($payload['to'])->equals('U999');
        verify($payload['messages'][0]['text'])->stringContainsString('ถึงคิว K001');
        verify($fake->calls[1][2])->equals($key1);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-a[0-9a-f]{3}-[0-9a-f]{12}$/', $key1);

        $fake->response = [400, '{"message":"The property, \'to\', in the request body is invalid"}'];
        verify($sender->send($sub, $m)->gone)->true();
        $fake->response = [429, '{"message":"monthly limit"}'];
        $r = $sender->send($sub, $m);
        verify([$r->ok, $r->gone])->equals([false, false]);
    }
}
