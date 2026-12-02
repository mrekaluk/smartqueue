<?php

namespace common\models;

use common\helpers\NameMasker;
use common\services\his\HisAdapterInterface;
use common\services\his\HosxpAdapter;
use common\services\QueueException;
use Yii;
use yii\base\Model;
use yii\db\Connection;
use yii\db\Query;

/**
 * การเชื่อมต่อ HOSxP ที่แก้ได้จากหน้า "ตั้งค่า → เชื่อมต่อ HOSxP"
 *
 * เก็บใน app_setting (name = 'his') เป็น JSON รหัสผ่านเข้ารหัสด้วย params['settings.secretKey'] (หรือ qrSecret)
 * ถ้ายังไม่เคยบันทึก ใช้ params['his.driver'] / ['his.hnLength'] และ component `hosxp` ใน main-local.php เหมือนเดิม
 */
class HisSettings extends Model
{
    public const NAME = 'his';
    public const DRIVERS = ['local' => 'ข้อมูลตัวอย่างในฐาน SmartQueue (ทดสอบ/สาธิต)', 'hosxp' => 'HOSxP (อ่านอย่างเดียว)'];
    public const CHARSETS = ['utf8mb4' => 'utf8mb4', 'utf8' => 'utf8 (HOSxP ส่วนใหญ่)', 'tis620' => 'tis620 (ฐานรุ่นเก่า)'];
    public const TIMEOUTS = [2 => '2 วินาที', 3 => '3 วินาที (แนะนำ)', 5 => '5 วินาที', 10 => '10 วินาที'];
    public const HN_LENGTHS = [0 => 'ไม่เติม 0', 6 => '6 หลัก', 7 => '7 หลัก', 8 => '8 หลัก', 9 => '9 หลัก', 10 => '10 หลัก'];

    public string $driver = 'local';
    public string $host = '';
    public int|string $port = 3306;
    public string $socket = '';
    /** tcp = IP/พอร์ต, socket = Unix socket (ฐานอยู่เครื่องเดียวกัน) */
    public string $mode = 'tcp';
    public string $dbname = 'hos';
    public string $username = '';
    /** รับจากฟอร์มเท่านั้น — ว่าง = ใช้รหัสผ่านเดิม */
    public string $password = '';
    public string $charset = 'utf8';
    public int|string $timeout = 3;
    public int|string $hnLength = 9;

    private ?string $storedPassword = null;   // ถอดรหัสแล้ว (ไม่ส่งออกไปหน้าเว็บ)
    private bool $stored = false;
    private bool $passwordBroken = false;
    private ?string $updatedAt = null;
    private ?int $updatedBy = null;

    public function rules(): array
    {
        return [
            [['driver', 'host', 'socket', 'dbname', 'username', 'password', 'charset'], 'trim'],
            ['mode', 'in', 'range' => ['tcp', 'socket']],
            ['socket', 'filter', 'filter' => fn($v) => $this->mode === 'socket' ? $v : ''],
            ['socket', 'required', 'when' => fn() => $this->driver === 'hosxp' && $this->mode === 'socket'],
            ['driver', 'in', 'range' => array_keys(self::DRIVERS)],
            ['charset', 'in', 'range' => array_keys(self::CHARSETS)],
            ['timeout', 'in', 'range' => array_keys(self::TIMEOUTS)],
            ['hnLength', 'in', 'range' => array_keys(self::HN_LENGTHS)],
            [['dbname', 'username'], 'required', 'when' => fn() => $this->driver === 'hosxp'],
            ['host', 'required', 'when' => fn() => $this->driver === 'hosxp' && $this->socket === '',
                'message' => 'กรอกเซิร์ฟเวอร์ (หรือ Unix socket)'],
            ['host', 'match', 'pattern' => '/^[A-Za-z0-9.\-:\[\]]+$/', 'message' => 'ใส่ชื่อเครื่องหรือ IP เท่านั้น เช่น 192.168.1.10'],
            ['port', 'integer', 'min' => 1, 'max' => 65535],
            ['socket', 'match', 'pattern' => '#^/[\w./\-]+$#', 'message' => 'ใส่ path เต็ม เช่น /tmp/mysql.sock'],
            ['dbname', 'match', 'pattern' => '/^\w{1,64}$/', 'message' => 'ชื่อฐานข้อมูลใช้ได้เฉพาะ a-z 0-9 _'],
            [['username'], 'string', 'max' => 80],
            [['password'], 'string', 'max' => 200],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'driver' => 'แหล่งข้อมูลผู้ป่วย',
            'host' => 'เซิร์ฟเวอร์ฐานข้อมูล HOSxP (IP / ชื่อเครื่อง)',
            'port' => 'พอร์ต',
            'socket' => 'Unix socket',
            'mode' => 'วิธีเชื่อมต่อ',
            'dbname' => 'ชื่อฐานข้อมูล',
            'username' => 'ชื่อผู้ใช้ (สิทธิ์ SELECT อย่างเดียว)',
            'password' => 'รหัสผ่าน',
            'charset' => 'ชุดอักขระ',
            'timeout' => 'รอเชื่อมต่อนานสุด',
            'hnLength' => 'ความยาว HN (เติม 0 ด้านหน้า)',
        ];
    }

    /** ค่าที่ระบบใช้อยู่ตอนนี้ (ฐานข้อมูลก่อน แล้วจึงไฟล์ config) */
    public static function current(): self
    {
        $m = new self();
        $p = Yii::$app->params;
        $m->driver = ($p['his.driver'] ?? 'local') === 'hosxp' ? 'hosxp' : 'local';
        $m->hnLength = (int)($p['his.hnLength'] ?? 9);
        if (Yii::$app->has('hosxp')) {
            $c = Yii::$app->get('hosxp');   // ยังไม่เปิดการเชื่อมต่อจนกว่าจะ query
            $dsn = self::parseDsn((string)$c->dsn);
            $m->host = $dsn['host'] ?? '';
            $m->port = (int)($dsn['port'] ?? 3306);
            $m->socket = $dsn['unix_socket'] ?? '';
            $m->dbname = $dsn['dbname'] ?? 'hos';
            $m->username = (string)$c->username;
            $m->storedPassword = (string)$c->password;
            $m->charset = isset(self::CHARSETS[$c->charset]) ? $c->charset : 'utf8';
            $m->timeout = (int)($c->attributes[\PDO::ATTR_TIMEOUT] ?? 3);
        }
        $row = self::row();
        if ($row !== null) {
            $v = (array)$row['value'];
            foreach (['driver', 'host', 'socket', 'dbname', 'username', 'charset'] as $k) {
                $m->$k = (string)($v[$k] ?? $m->$k);
            }
            foreach (['port', 'timeout', 'hnLength'] as $k) {
                $m->$k = (int)($v[$k] ?? $m->$k);
            }
            $m->storedPassword = self::decrypt((string)($v['password'] ?? ''));
            $m->passwordBroken = ($v['password'] ?? '') !== '' && $m->storedPassword === null;
            $m->stored = true;
            $m->updatedAt = $row['updated_at'];
            $m->updatedBy = $row['updated_by'] === null ? null : (int)$row['updated_by'];
        }
        $m->mode = $m->socket !== '' ? 'socket' : 'tcp';
        if (!isset(self::TIMEOUTS[(int)$m->timeout])) {
            $m->timeout = 3;
        }
        if (!isset(self::HN_LENGTHS[(int)$m->hnLength])) {
            $m->hnLength = 9;
        }
        return $m;
    }

    /** adapter ที่ระบบใช้ (เรียกจาก DI container) */
    public static function adapter(): HisAdapterInterface
    {
        $local = new \common\services\his\LocalHisAdapter();
        $s = self::current();
        if ($s->driver !== 'hosxp') {
            return $local;
        }
        // ยังไม่เคยบันทึกจากหน้าเว็บ → ใช้ component เดิมตรง ๆ (คงพฤติกรรมเดิมของ main-local.php)
        $db = $s->stored ? $s->connection() : Yii::$app->get('hosxp');
        return new HosxpAdapter($db, $local, (int)$s->hnLength);
    }

    public function isStored(): bool
    {
        return $this->stored;
    }

    public function hasPassword(): bool
    {
        return ($this->storedPassword ?? '') !== '';
    }

    public function isPasswordBroken(): bool
    {
        return $this->passwordBroken;
    }

    public function updatedInfo(): ?string
    {
        if (!$this->stored) {
            return null;
        }
        $who = $this->updatedBy ? User::findOne($this->updatedBy)?->username : null;
        return $this->updatedAt . ($who ? ' โดย ' . $who : '');
    }

    public function dsn(): string
    {
        return $this->socket !== ''
            ? "mysql:unix_socket={$this->socket};dbname={$this->dbname}"
            : 'mysql:host=' . $this->host . ';port=' . (int)$this->port . ";dbname={$this->dbname}";
    }

    /** Connection อ่านอย่างเดียว จากค่าในฟอร์ม (รหัสผ่านว่าง = ใช้รหัสเดิม) */
    public function connection(): Connection
    {
        // PDO::ATTR_TIMEOUT คุมแค่ตอนต่อ — ถ้า HOSxP ค้างกลาง query ค่าเริ่มต้นของ mysqlnd จะรอ 1 วัน
        ini_set('mysqlnd.net_read_timeout', (string)max(5, (int)$this->timeout * 3));
        return new Connection([
            'dsn' => $this->dsn(),
            'username' => $this->username,
            'password' => $this->password !== '' ? $this->password : (string)$this->storedPassword,
            'charset' => $this->charset,
            'attributes' => [\PDO::ATTR_TIMEOUT => (int)$this->timeout],
            'on afterOpen' => static fn($e) => $e->sender->createCommand('SET SESSION TRANSACTION READ ONLY')->execute(),
        ]);
    }

    public function save(): bool
    {
        if (!$this->validate()) {
            return false;
        }
        $old = self::current();
        $value = $this->getAttributes(['driver', 'host', 'port', 'socket', 'dbname', 'username', 'charset', 'timeout', 'hnLength']);
        $value['port'] = (int)$value['port'];
        $value['timeout'] = (int)$value['timeout'];
        $value['hnLength'] = (int)$value['hnLength'];
        $plain = $this->password !== '' ? $this->password : (string)$this->storedPassword;
        $value['password'] = $plain === '' ? '' : self::encrypt($plain);

        $changes = [];
        foreach ($value as $k => $v) {
            if ($k !== 'password' && (string)$old->$k !== (string)$v) {
                $changes[$k] = [$old->$k, $v];
            }
        }
        if ($this->password !== '') {
            $changes['password'] = ['***', '***'];
        }
        $uid = Yii::$app->has('user') && !Yii::$app->user->isGuest ? (int)Yii::$app->user->id : null;
        Yii::$app->db->createCommand()->upsert('{{%app_setting}}',
            ['name' => self::NAME, 'value' => $value, 'updated_at' => date('Y-m-d H:i:s'), 'updated_by' => $uid],
            ['value' => $value, 'updated_at' => date('Y-m-d H:i:s'), 'updated_by' => $uid])->execute();
        AdminAudit::record($old->stored ? 'update' : 'create', 'setting', self::NAME,
            'การเชื่อมต่อ HIS: ' . self::DRIVERS[$this->driver], $changes);
        $this->stored = true;
        $this->storedPassword = $plain;
        $this->password = '';
        return true;
    }

    /** ลบค่าที่บันทึกจากหน้าเว็บ → กลับไปใช้ไฟล์ config */
    public static function reset(): void
    {
        if (Yii::$app->db->createCommand()->delete('{{%app_setting}}', ['name' => self::NAME])->execute()) {
            AdminAudit::record('delete', 'setting', self::NAME, 'การเชื่อมต่อ HIS: กลับไปใช้ค่าจากไฟล์ config');
        }
    }

    /**
     * ทดสอบการเชื่อมต่อด้วยค่าในฟอร์ม (ยังไม่บันทึก) ทีละขั้น — หยุดเมื่อขั้นสำคัญล้มเหลว
     * @return list<array{step:string,status:string,detail:string,ms:int}> status = ok|warn|fail|info
     */
    public function test(string $lookup = ''): array
    {
        $out = [];
        $add = function (string $step, string $status, string $detail, float $t0) use (&$out) {
            $out[] = ['step' => $step, 'status' => $status, 'detail' => $detail, 'ms' => (int)round((microtime(true) - $t0) * 1000)];
        };
        if ($this->driver !== 'hosxp') {
            $add('แหล่งข้อมูล', 'info', 'ใช้ข้อมูลตัวอย่างในฐาน SmartQueue — ไม่ได้เชื่อม HOSxP', microtime(true));
            return $out;
        }

        // 1) เครือข่าย: แยกปัญหา firewall/IP ผิด ออกจากรหัสผ่านผิด
        $t = microtime(true);
        if ($this->socket !== '') {
            file_exists($this->socket)
                ? $add('เข้าถึงเซิร์ฟเวอร์', 'ok', "พบ socket {$this->socket}", $t)
                : $add('เข้าถึงเซิร์ฟเวอร์', 'fail', "ไม่พบไฟล์ socket {$this->socket}", $t);
        } else {
            $fp = @fsockopen($this->host, (int)$this->port, $errno, $errstr, (float)$this->timeout);
            if (!$fp) {
                $add('เข้าถึงเซิร์ฟเวอร์', 'fail', "ต่อ {$this->host}:{$this->port} ไม่ได้ ({$errstr}) — ตรวจ IP, พอร์ต และ firewall ระหว่าง VLAN", $t);
                return $out;
            }
            // MySQL/MariaDB ส่ง handshake ทันทีหลังต่อ TCP — ถ้าเงียบคือพอร์ตเปิดแต่ไม่ใช่ฐานข้อมูล (หรือ proxy/firewall กลืน)
            stream_set_timeout($fp, (int)$this->timeout);
            $hello = (string)fread($fp, 64);
            fclose($fp);
            if (strlen($hello) < 6) {
                $add('เข้าถึงเซิร์ฟเวอร์', 'fail', "ต่อ {$this->host}:{$this->port} ได้ แต่ไม่มีการตอบกลับแบบ MySQL ภายใน {$this->timeout} วินาที — ตรวจ IP/พอร์ต", $t);
                return $out;
            }
            $add('เข้าถึงเซิร์ฟเวอร์', 'ok', "เปิดพอร์ต {$this->host}:{$this->port} ได้", $t);
        }

        // 2) เข้าสู่ระบบฐานข้อมูล
        $t = microtime(true);
        $db = $this->connection();
        try {
            $db->open();
            $ver = (string)$db->createCommand('SELECT VERSION()')->queryScalar();
            $add('เข้าสู่ระบบฐานข้อมูล', 'ok', "{$this->username}@{$this->dbname} · เซิร์ฟเวอร์ {$ver}", $t);
        } catch (\Throwable $e) {
            $add('เข้าสู่ระบบฐานข้อมูล', 'fail', self::explain($e), $t);
            return $out;
        }

        // 3) สิทธิ์ผู้ใช้: ควรเป็น SELECT อย่างเดียว
        $t = microtime(true);
        try {
            $grants = implode("\n", $db->createCommand('SHOW GRANTS')->queryColumn());
            preg_match('/\b(ALL PRIVILEGES|INSERT|UPDATE|DELETE|DROP|ALTER|CREATE)\b/i', $grants, $mm)
                ? $add('สิทธิ์ผู้ใช้', 'warn', "ผู้ใช้นี้มีสิทธิ์ {$mm[1]} — แนะนำให้ใช้บัญชีที่มีแค่ SELECT (ระบบตั้ง READ ONLY ให้ทุกครั้งอยู่แล้ว)", $t)
                : $add('สิทธิ์ผู้ใช้', 'ok', 'สิทธิ์อ่านอย่างเดียว', $t);
        } catch (\Throwable $e) {
            $add('สิทธิ์ผู้ใช้', 'info', 'อ่านสิทธิ์ไม่ได้: ' . self::explain($e), $t);
        }

        // 4) ตารางที่ใช้ + Visit วันนี้
        $t = microtime(true);
        try {
            $today = (int)$db->createCommand('SELECT COUNT(*) FROM ovst WHERE vstdate = :d', [':d' => date('Y-m-d')])->queryScalar();
            $db->createCommand('SELECT hn, pname, fname, lname, birthday FROM patient LIMIT 1')->queryOne();
            $add('ตาราง ovst / patient', $today > 0 ? 'ok' : 'warn',
                $today > 0 ? "Visit วันนี้ {$today} รายการ" : 'อ่านได้ แต่ยังไม่มี Visit วันนี้ (ถ้าเป็นเวลาทำการ ตรวจว่าเป็นฐานจริง)', $t);
        } catch (\Throwable $e) {
            $add('ตาราง ovst / patient', 'fail', self::explain($e) . ' — ตรวจชื่อฐานข้อมูลและสิทธิ์ SELECT', $t);
            return $out;
        }

        // 5) ลองค้น VN/HN (ชื่อปิดบังตาม PDPA)
        $lookup = trim($lookup);
        if ($lookup !== '') {
            $t = microtime(true);
            $his = new HosxpAdapter($db, new class implements HisAdapterInterface {
                public function findVisit(string $vn): ?array { return null; }
                public function findTodayVisitByHn(string $hn): ?array { return null; }
            }, (int)$this->hnLength);
            try {
                $row = $his->findVisit($lookup) ?? $his->findTodayVisitByHn($lookup);
                $row
                    ? $add("ค้น {$lookup}", 'ok', sprintf('VN %s · HN %s · %s · %s', $row['vn'], $row['hn'], $row['visit_date'],
                        NameMasker::mask($row['pname'], $row['fname'], $row['lname'])), $t)
                    : $add("ค้น {$lookup}", 'warn', 'ไม่พบ Visit (VN ใดก็ได้ หรือ HN ที่มา Visit วันนี้)', $t);
            } catch (QueueException $e) {
                $add("ค้น {$lookup}", 'fail', $e->getMessage(), $t);
            }
        }
        $db->close();
        return $out;
    }

    private static function explain(\Throwable $e): string
    {
        $msg = $e instanceof \yii\db\Exception && is_array($e->errorInfo) && isset($e->errorInfo[2]) ? $e->errorInfo[2] : $e->getMessage();
        $msg = preg_replace('/\s+/', ' ', (string)$msg);
        $hint = match (true) {
            str_contains($msg, 'Access denied') => ' — ชื่อผู้ใช้/รหัสผ่านผิด หรือไม่อนุญาตให้เข้าจาก IP เครื่องนี้',
            str_contains($msg, 'Unknown database') => ' — ไม่มีฐานข้อมูลชื่อนี้',
            (bool)preg_match('/timed out|Connection refused|No route|getaddrinfo|Name or service/i', $msg) => ' — ตรวจ IP/พอร์ต/firewall',
            default => '',
        };
        return mb_substr($msg, 0, 220) . $hint;
    }

    private static function row(): ?array
    {
        try {
            $r = (new Query())->from('{{%app_setting}}')->where(['name' => self::NAME])->one(Yii::$app->db);
        } catch (\yii\db\Exception) {
            return null;   // ยังไม่ได้รัน migration
        }
        if (!$r) {
            return null;
        }
        $r['value'] = is_string($r['value']) ? json_decode($r['value'], true) : $r['value'];
        return $r;
    }

    /** @return array<string,string> */
    private static function parseDsn(string $dsn): array
    {
        $out = [];
        foreach (explode(';', (string)preg_replace('/^\w+:/', '', $dsn)) as $part) {
            if (str_contains($part, '=')) {
                [$k, $v] = explode('=', $part, 2);
                $out[trim($k)] = trim($v);
            }
        }
        return $out;
    }

    private static function key(): string
    {
        $p = Yii::$app->params;
        return (string)($p['settings.secretKey'] ?? '') !== '' ? (string)$p['settings.secretKey'] : (string)($p['qrSecret'] ?? '');
    }

    private static function encrypt(string $plain): string
    {
        return base64_encode(Yii::$app->security->encryptByKey($plain, self::key()));
    }

    private static function decrypt(string $enc): ?string
    {
        if ($enc === '') {
            return '';
        }
        $raw = base64_decode($enc, true);
        $plain = $raw === false ? false : Yii::$app->security->decryptByKey($raw, self::key());
        return $plain === false ? null : $plain;
    }
}
