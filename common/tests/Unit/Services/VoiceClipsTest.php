<?php

declare(strict_types=1);

namespace common\tests\Unit\Services;

use Codeception\Test\Unit;
use common\models\ServiceRoom;
use common\services\VoiceClips;
use console\controllers\SeedController;
use Yii;
use yii\helpers\FileHelper;

final class VoiceClipsTest extends Unit
{
    private string $dir;

    protected function _before(): void
    {
        Yii::$app->params['qrSecret'] = 'unit-test-secret';
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        ob_end_clean();
        $this->dir = sys_get_temp_dir() . '/sq-voice-' . uniqid();
        mkdir($this->dir . '/custom', 0775, true);
    }

    protected function _after(): void
    {
        FileHelper::removeDirectory($this->dir);
    }

    public function testPhrasesCoverEveryLetterDigitAndRoom(): void
    {
        $p = (new VoiceClips($this->dir))->phrases();
        verify($p['intro'])->equals('ขอเชิญหมายเลข');
        verify($p['at'])->equals('ที่');
        foreach (range(0, 9) as $d) {
            verify($p)->arrayHasKey("digit-{$d}");
        }
        foreach (range('A', 'Z') as $l) {
            verify($p)->arrayHasKey("letter-{$l}");
        }
        verify($p['letter-K'])->equals('เค');
        verify($p['letter-W'])->equals('ดับเบิลยู');
        verify($p['room-PED-EX2'])->equals('ห้องตรวจ 2');
        verify(count(array_filter(array_keys($p), fn($k) => str_starts_with($k, 'room-'))))->equals((int)ServiceRoom::find()->count());
    }

    public function testCustomRecordingsBuildManifestWithoutEngine(): void
    {
        file_put_contents("{$this->dir}/custom/intro.m4a", 'fake-audio-1');
        file_put_contents("{$this->dir}/custom/room-PED-EX1.mp3", 'fake-audio-2');
        file_put_contents("{$this->dir}/stale.m4a", 'old');   // ไฟล์ที่ไม่ได้ใช้แล้วต้องถูกลบ

        $v = new VoiceClips($this->dir, 'none');
        $s = $v->build();
        verify($s['custom'])->equals(2);
        verify($s['made'])->equals(0);
        $this->assertContains('digit-0', $s['missing']);

        $m = $v->manifest();
        verify($m['clips']['intro'])->stringStartsWith('custom/intro.m4a?v=');
        verify($m['rooms']['ห้องตรวจ 1'])->stringStartsWith('custom/room-PED-EX1.mp3?v=');
        verify(file_exists("{$this->dir}/stale.m4a"))->false();
        verify(file_exists("{$this->dir}/custom/intro.m4a"))->true();
        $this->assertNotContains('ห้องตรวจ 1', $v->missingRooms());
        $this->assertContains('ห้องตรวจ 2', $v->missingRooms());
    }

    public function testManifestVersionChangesWhenARecordingChanges(): void
    {
        file_put_contents("{$this->dir}/custom/intro.m4a", 'take-1');
        $v = new VoiceClips($this->dir, 'none');
        $v->build();
        $a = $v->manifest()['version'];
        file_put_contents("{$this->dir}/custom/intro.m4a", 'take-2');
        $v->build();
        verify($v->manifest()['version'])->notEquals($a);
    }

    public function testUnavailableEngineIsReportedNotFatal(): void
    {
        $v = new VoiceClips($this->dir, 'espeak-does-not-exist');
        verify($v->engineAvailable())->false();
        verify($v->build()['missing'])->notEmpty();
        verify($v->manifest())->notNull();
    }

    public function testSayEngineBuildsRealClipsAndIsSafeWithOddText(): void
    {
        $v = new VoiceClips($this->dir, 'say');
        if (!$v->engineAvailable()) {
            $this->markTestSkipped('macOS say ไม่มีในเครื่องนี้');
        }
        // ชื่อห้องที่มีอักขระพิเศษต้องไม่ถูกตีความเป็นคำสั่ง shell
        $room = ServiceRoom::findOne(['code' => 'EX3']);
        $room->updateAttributes(['name' => 'ห้อง 3 "$(touch sq-pwned)" `touch sq-pwned`; x']);
        $s = $v->build();
        verify($s['missing'])->equals([]);
        verify(file_exists(getcwd() . '/sq-pwned') || file_exists($this->dir . '/sq-pwned'))->false();
        $m = $v->manifest();
        verify(filesize($this->dir . '/' . $m['clips']['digit-5']))->greaterThan(1000);
        verify($v->build()['made'])->equals(0);   // รอบสองใช้ไฟล์เดิม
    }
}
