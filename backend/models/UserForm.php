<?php

namespace backend\models;

use common\models\AdminAudit;
use common\models\User;
use common\rbac\Rbac;
use Yii;
use yii\base\Model;

/**
 * เพิ่ม/แก้ไขผู้ใช้ + กำหนดบทบาท (RBAC)
 * กันล็อกตัวเองออก: ห้ามปิด/ลดสิทธิ์บัญชีตัวเอง และห้ามทำให้ไม่เหลือผู้ดูแลระบบที่ใช้งานได้
 */
class UserForm extends Model
{
    public ?string $username = null;
    public ?string $fullname = null;
    public ?string $email = null;
    public ?string $role = null;
    public $active = 1;
    public ?string $password = null;
    public ?string $password_repeat = null;

    public function __construct(public readonly User $user, $config = [])
    {
        parent::__construct($config);
        if (!$user->isNewRecord) {
            $this->username = $user->username;
            $this->fullname = $user->fullname;
            $this->email = $user->email;
            $this->role = array_key_first(Yii::$app->authManager->getRolesByUser($user->id)) ?? $user->role;
            $this->active = (int)($user->status === User::STATUS_ACTIVE);
        }
    }

    public function rules(): array
    {
        $min = (int)(Yii::$app->params['user.passwordMinLength'] ?? 8);
        return [
            [['username', 'fullname', 'email'], 'trim'],
            [['username'], 'filter', 'filter' => 'strtolower'],
            [['username', 'fullname', 'email', 'role'], 'required'],
            [['username'], 'match', 'pattern' => '/^[a-z0-9._-]{3,32}$/', 'message' => 'ภาษาอังกฤษตัวเล็ก ตัวเลข . _ - (3–32 ตัว)'],
            [['username'], 'unique', 'targetClass' => User::class, 'filter' => fn($q) => $this->user->isNewRecord ? $q : $q->andWhere(['<>', 'id', $this->user->id]), 'message' => 'ชื่อผู้ใช้นี้มีแล้ว'],
            [['email'], 'email'],
            [['email'], 'unique', 'targetClass' => User::class, 'filter' => fn($q) => $this->user->isNewRecord ? $q : $q->andWhere(['<>', 'id', $this->user->id]), 'message' => 'อีเมลนี้มีแล้ว'],
            [['fullname'], 'string', 'max' => 100],
            [['role'], 'in', 'range' => array_keys(Rbac::ROLES)],
            [['active'], 'boolean'],
            [['password'], 'required', 'when' => fn() => $this->user->isNewRecord, 'whenClient' => 'function(){return false}'],
            [['password'], 'string', 'min' => $min, 'max' => 72, 'tooShort' => "รหัสผ่านอย่างน้อย {$min} ตัวอักษร"],
            [['password_repeat'], 'compare', 'compareAttribute' => 'password', 'skipOnEmpty' => false, 'when' => fn() => (string)$this->password !== '', 'message' => 'รหัสผ่านไม่ตรงกัน'],
            [['role'], 'validateLockout'],
        ];
    }

    public function attributeLabels(): array
    {
        return ['username' => 'ชื่อผู้ใช้ (เข้าสู่ระบบ)', 'fullname' => 'ชื่อ-นามสกุล', 'email' => 'อีเมล', 'role' => 'บทบาท',
            'active' => 'ใช้งานได้', 'password' => 'รหัสผ่าน', 'password_repeat' => 'ยืนยันรหัสผ่าน'];
    }

    /** ตรวจครั้งเดียว (ผูกกับ role) แล้วแจ้งข้อผิดพลาดที่ตรงที่สุดข้อเดียว */
    public function validateLockout(): void
    {
        if ($this->user->isNewRecord || $this->hasErrors('role') || $this->hasErrors('active')) {
            return;
        }
        $self = !Yii::$app->user->isGuest && (int)Yii::$app->user->id === (int)$this->user->id;
        $wasAdmin = isset(Yii::$app->authManager->getRolesByUser($this->user->id)[User::ROLE_ADMIN]) && $this->user->status === User::STATUS_ACTIVE;
        $staysAdmin = $this->role === User::ROLE_ADMIN && (int)$this->active === 1;
        if ($self && !(int)$this->active) {
            $this->addError('active', 'ปิดบัญชีของตัวเองไม่ได้');
        } elseif ($self && $wasAdmin && $this->role !== User::ROLE_ADMIN) {
            $this->addError('role', 'ลดสิทธิ์ผู้ดูแลระบบของตัวเองไม่ได้ (ให้ผู้ดูแลคนอื่นทำ)');
        } elseif ($wasAdmin && !$staysAdmin && Rbac::activeAdminCount() <= 1) {
            $this->addError($this->role !== User::ROLE_ADMIN ? 'role' : 'active', 'ต้องมีผู้ดูแลระบบที่ใช้งานได้อย่างน้อย 1 บัญชี');
        }
    }

    public function save(): bool
    {
        if (!$this->validate()) {
            return false;
        }
        $u = $this->user;
        $isNew = $u->isNewRecord;
        $oldRole = $isNew ? null : array_key_first(Yii::$app->authManager->getRolesByUser($u->id));
        $u->username = $this->username;
        $u->fullname = $this->fullname;
        $u->email = $this->email;
        $u->status = (int)$this->active ? User::STATUS_ACTIVE : User::STATUS_INACTIVE;
        $pwd = (string)$this->password !== '';
        if ($pwd) {
            $u->setPassword($this->password);
            $u->generateAuthKey();   // ตัด "จดจำฉัน" ของเครื่องอื่น
        }
        if ($isNew) {
            $u->generateAuthKey();
            $u->role = $this->role;
        }
        $changes = AdminAudit::diff($u);
        unset($changes['updated_at'], $changes['created_at']);

        $tx = Yii::$app->db->beginTransaction();
        $u->save(false);
        Rbac::assign($u, $this->role);
        $tx->commit();

        if ($oldRole !== $this->role) {
            $changes['role'] = [$oldRole, $this->role];
        }
        if ($changes) {
            $action = $isNew ? 'create' : ($pwd && count($changes) <= 2 ? 'password' : 'update');
            AdminAudit::record($action, 'user', $u->id, ($isNew ? 'เพิ่มผู้ใช้ ' : ($pwd ? 'ตั้งรหัสผ่าน/แก้ไขผู้ใช้ ' : 'แก้ไขผู้ใช้ ')) . $u->username, $changes);
        }
        return true;
    }
}
