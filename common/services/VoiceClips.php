<?php

namespace common\services;

use common\models\ServiceRoom;
use Yii;

/**
 * ไฟล์เสียงเรียกคิวภาษาไทยสำหรับจอทีวี (แทน Web Speech ที่ Android TV หลายรุ่นไม่มีเสียงไทย)
 *
 * ประโยคเรียก = "ขอเชิญหมายเลข" + ตัวอักษร + ตัวเลขทีละหลัก + "ที่" + ชื่อห้อง
 * แต่ละท่อนเป็นไฟล์สั้น ๆ ใน frontend/web/audio/th/ + manifest.json ที่จอโหลดไปต่อเสียงเอง
 *
 * แหล่งเสียง (เลือกอัตโนมัติตามลำดับ):
 *   1) ไฟล์ที่โรงพยาบาลอัดเอง: audio/th/custom/<key>.(m4a|mp3|wav|ogg) เช่น intro.m4a, digit-5.m4a, letter-K.m4a, room-PED-EX1.m4a
 *   2) TTS บนเซิร์ฟเวอร์ตาม params['tts.engine']: say (macOS, เสียง Kanya) | espeak (espeak-ng -v th) | none
 * ชื่อไฟล์มี hash ของข้อความ/เสียง → สร้างใหม่เฉพาะที่เปลี่ยน และจอไม่ติด cache เก่า
 */
class VoiceClips
{
    public const DIGITS = ['ศูนย์', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
    public const LETTERS = [
        'A' => 'เอ', 'B' => 'บี', 'C' => 'ซี', 'D' => 'ดี', 'E' => 'อี', 'F' => 'เอฟ', 'G' => 'จี', 'H' => 'เอช', 'I' => 'ไอ',
        'J' => 'เจ', 'K' => 'เค', 'L' => 'แอล', 'M' => 'เอ็ม', 'N' => 'เอ็น', 'O' => 'โอ', 'P' => 'พี', 'Q' => 'คิว', 'R' => 'อาร์',
        'S' => 'เอส', 'T' => 'ที', 'U' => 'ยู', 'V' => 'วี', 'W' => 'ดับเบิลยู', 'X' => 'เอ็กซ์', 'Y' => 'วาย', 'Z' => 'แซด',
    ];
    private const CUSTOM_EXT = ['m4a', 'mp3', 'wav', 'ogg'];

    public function __construct(
        public readonly string $dir,
        public readonly string $engine = 'none',
        private readonly string $voice = 'Kanya',
        private readonly int $rate = 165,
    ) {
    }

    public static function fromParams(array $p): self
    {
        return new self(
            (string)($p['tts.dir'] ?? Yii::getAlias('@frontend/web/audio/th')),
            (string)($p['tts.engine'] ?? 'none'),
            (string)($p['tts.voice'] ?? 'Kanya'),
            (int)($p['tts.rate'] ?? 165),
        );
    }

    /** key => ข้อความ ของทุกท่อนที่ต้องมี */
    public function phrases(): array
    {
        $out = ['intro' => 'ขอเชิญหมายเลข', 'at' => 'ที่', 'test' => 'ทดสอบเสียงเรียกคิว'];
        foreach (self::DIGITS as $d => $t) {
            $out["digit-{$d}"] = $t;
        }
        foreach (self::LETTERS as $l => $t) {
            $out["letter-{$l}"] = $t;
        }
        foreach (ServiceRoom::find()->with('servicePoint')->all() as $r) {
            $out['room-' . $r->servicePoint->code . '-' . $r->code] = $r->name;
        }
        return $out;
    }

    /**
     * สร้าง/อัปเดตไฟล์เสียงและ manifest
     * @return array{made:int,kept:int,custom:int,missing:string[]}
     */
    public function build(): array
    {
        @mkdir($this->dir . '/custom', 0775, true);
        $stats = ['made' => 0, 'kept' => 0, 'custom' => 0, 'missing' => []];
        $files = [];
        $rooms = [];
        foreach ($this->phrases() as $key => $text) {
            $file = $this->custom($key) ?? $this->synth($text, $stats);
            if ($file === null) {
                $stats['missing'][] = $key;
                continue;
            }
            if (str_starts_with($file, 'custom/')) {
                $stats['custom']++;
            }
            if (str_starts_with($key, 'room-')) {
                $rooms[$text] = $file;   // จอทีวีรู้ชื่อห้อง (จาก lastCall) จึง map ด้วยชื่อ
            } else {
                $files[$key] = $file;
            }
        }
        $manifest = [
            'version' => substr(md5(json_encode([$files, $rooms])), 0, 10),
            'engine' => $this->engine,
            'clips' => $files,
            'rooms' => $rooms,
            'built_at' => date('c'),
        ];
        file_put_contents($this->dir . '/manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        $this->prune(array_merge(array_values($files), array_values($rooms)));
        return $stats;
    }

    public function manifest(): ?array
    {
        $f = $this->dir . '/manifest.json';
        return is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    }

    /** ชื่อห้องที่ยังไม่มีไฟล์เสียง (เช่น เปลี่ยนชื่อห้องบนเซิร์ฟเวอร์ที่ไม่มี TTS) */
    public function missingRooms(): array
    {
        $have = $this->manifest()['rooms'] ?? [];
        return array_values(array_filter(ServiceRoom::find()->select('name')->distinct()->column(), fn($n) => !isset($have[$n])));
    }

    public function engineAvailable(): bool
    {
        return match ($this->engine) {
            'say' => PHP_OS_FAMILY === 'Darwin' && is_executable('/usr/bin/say') && is_executable('/usr/bin/afconvert'),
            'espeak' => (bool)self::which('espeak-ng'),
            default => false,
        };
    }

    private function custom(string $key): ?string
    {
        foreach (self::CUSTOM_EXT as $ext) {
            if (is_file("{$this->dir}/custom/{$key}.{$ext}")) {
                return "custom/{$key}.{$ext}?v=" . substr(md5_file("{$this->dir}/custom/{$key}.{$ext}"), 0, 8);
            }
        }
        return null;
    }

    private function synth(string $text, array &$stats): ?string
    {
        if (!$this->engineAvailable()) {
            return null;
        }
        $ext = $this->engine === 'say' ? 'm4a' : 'wav';
        $name = substr(md5($this->engine . '|' . $this->voice . '|' . $this->rate . '|' . $text), 0, 16) . '.' . $ext;
        $out = $this->dir . '/' . $name;
        if (is_file($out) && filesize($out) > 0) {
            $stats['kept']++;
            return $name;
        }
        $ok = match ($this->engine) {
            'say' => $this->run(['/usr/bin/say', '-v', $this->voice, '-r', (string)$this->rate, '-o', $out . '.aiff', '--', $text])
                && $this->run(['/usr/bin/afconvert', '-f', 'm4af', '-d', 'aac', '-b', '64000', $out . '.aiff', $out]),
            'espeak' => $this->run([self::which('espeak-ng'), '-v', 'th', '-s', (string)max(80, $this->rate - 10), '-w', $out, '--', $text]),
            default => false,
        };
        @unlink($out . '.aiff');
        if (!$ok || !is_file($out) || filesize($out) === 0) {
            @unlink($out);
            Yii::warning("TTS failed: {$text}", __METHOD__);
            return null;
        }
        $stats['made']++;
        return $name;
    }

    /** ลบไฟล์ที่สร้างไว้แต่ไม่ได้ใช้แล้ว (ไม่แตะโฟลเดอร์ custom) */
    private function prune(array $keep): void
    {
        $keep = array_flip(array_map(fn($f) => strtok($f, '?'), $keep));
        // ไม่ใช้ GLOB_BRACE: ไม่มีบน Alpine (musl)
        foreach (array_merge(glob($this->dir . '/*.m4a') ?: [], glob($this->dir . '/*.wav') ?: []) as $f) {
            if (!isset($keep[basename($f)])) {
                @unlink($f);
            }
        }
    }

    /** รันคำสั่งแบบไม่ผ่าน shell (ข้อความเป็น argument ตรง ๆ กันการฉีดคำสั่ง) */
    private function run(array $cmd): bool
    {
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) {
            return false;
        }
        stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($p);
        if ($code !== 0) {
            Yii::warning('TTS command failed: ' . $cmd[0] . ' ' . trim((string)$err), __METHOD__);
        }
        return $code === 0;
    }

    private static function which(string $bin): ?string
    {
        foreach (explode(PATH_SEPARATOR, (string)getenv('PATH') . PATH_SEPARATOR . '/usr/bin:/usr/local/bin:/opt/homebrew/bin') as $d) {
            if ($d !== '' && is_executable("{$d}/{$bin}")) {
                return "{$d}/{$bin}";
            }
        }
        return null;
    }
}
