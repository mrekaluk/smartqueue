<?php

declare(strict_types=1);

namespace backend\tests\Unit;

use backend\controllers\admin\RouteController;
use backend\models\UserForm;
use Codeception\Test\Unit;
use common\models\AdminAudit;
use common\models\Route;
use common\models\ServicePoint;
use common\models\User;
use common\rbac\Rbac;
use common\services\his\LocalHisAdapter;
use common\services\QueueService;
use console\controllers\SeedController;
use Yii;

final class AdminTest extends Unit
{
    protected function _before(): void
    {
        Yii::$app->params = array_merge(Yii::$app->params, ['qrSecret' => 'unit-test-secret', 'publicBaseUrl' => 'http://test', 'user.passwordMinLength' => 8]);
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        $seed->actionDemo(3);
        ob_end_clean();
        Yii::$app->user->logout();
    }

    private function user(string $name): User
    {
        return User::findByUsername($name) ?? User::findOne(['username' => $name]);
    }

    private function form(User $u, array $data): UserForm
    {
        $f = new UserForm($u);
        $f->setAttributes($data, false);
        return $f;
    }

    // ------------------------------------------------------------------ RBAC

    public function testRolePermissionMatrix(): void
    {
        $auth = Yii::$app->authManager;
        $can = fn(string $role) => array_keys($auth->getPermissionsByRole($role));
        verify($can(User::ROLE_STAFF))->equalsCanonicalizing([Rbac::QUEUE_OPERATE, Rbac::SLIP_VIEW]);
        verify($can(User::ROLE_DOCTOR))->equalsCanonicalizing([Rbac::QUEUE_OPERATE]);
        verify($can(User::ROLE_EXECUTIVE))->equalsCanonicalizing([Rbac::REPORT_VIEW]);
        verify($can(User::ROLE_HEAD))->equalsCanonicalizing([Rbac::QUEUE_OPERATE, Rbac::SLIP_VIEW, Rbac::ANNOUNCEMENT_MANAGE, Rbac::REPORT_VIEW, Rbac::AUDIT_VIEW]);
        verify($can(User::ROLE_ADMIN))->equalsCanonicalizing(array_keys(Rbac::PERMISSIONS));
    }

    public function testSyncIsIdempotentAndRemovesStaleChildren(): void
    {
        $auth = Yii::$app->authManager;
        $auth->addChild($auth->getRole(User::ROLE_DOCTOR), $auth->getPermission(Rbac::USER_MANAGE));   // สิทธิ์เกิน
        Rbac::sync();
        Rbac::sync();
        verify(array_keys($auth->getPermissionsByRole(User::ROLE_DOCTOR)))->equals([Rbac::QUEUE_OPERATE]);
    }

    public function testAssignKeepsSingleRoleAndColumnInSync(): void
    {
        $u = $this->user('nurse');
        Rbac::assign($u, User::ROLE_HEAD);
        verify(array_keys(Yii::$app->authManager->getRolesByUser($u->id)))->equals([User::ROLE_HEAD]);
        $u->refresh();
        verify($u->role)->equals(User::ROLE_HEAD);
    }

    // ------------------------------------------------------------------ users

    public function testCreateUserAssignsRoleAndAuditsWithoutSecrets(): void
    {
        $f = $this->form(new User(['status' => User::STATUS_ACTIVE]), [
            'username' => 'Cashier2', 'fullname' => 'การเงิน 2', 'email' => 'c2@smartqueue.test', 'role' => User::ROLE_STAFF,
            'active' => 1, 'password' => 'Cashier#2569', 'password_repeat' => 'Cashier#2569',
        ]);
        verify($f->save())->true();
        $u = User::findByUsername('cashier2');
        verify($u)->notNull();
        verify($u->validatePassword('Cashier#2569'))->true();
        verify(Yii::$app->authManager->checkAccess($u->id, Rbac::QUEUE_OPERATE))->true();
        verify(Yii::$app->authManager->checkAccess($u->id, Rbac::MASTER_MANAGE))->false();

        $a = AdminAudit::find()->where(['entity' => 'user', 'entity_id' => (string)$u->id])->one();
        verify($a->changes['password_hash'])->equals(['***', '***']);
        verify(json_encode($a->changes))->stringNotContainsString('Cashier#2569');
    }

    public function testCannotDisableOrDemoteYourself(): void
    {
        $admin = $this->user('admin');
        Yii::$app->user->login($admin);
        $base = ['username' => 'admin', 'fullname' => 'x', 'email' => 'admin@smartqueue.test'];

        $f = $this->form($admin, $base + ['role' => User::ROLE_ADMIN, 'active' => 0]);
        verify($f->save())->false();
        verify($f->getErrors())->equals(['active' => ['ปิดบัญชีของตัวเองไม่ได้']]);

        $f = $this->form($admin, $base + ['role' => User::ROLE_HEAD, 'active' => 1]);
        verify($f->save())->false();
        verify(array_keys($f->getErrors()))->equals(['role']);
    }

    public function testLastActiveAdminIsProtected(): void
    {
        $admin = $this->user('admin');
        $other = $this->user('nurse');
        Rbac::assign($other, User::ROLE_ADMIN);
        Yii::$app->user->login($other);

        // มี admin 2 คน → ลด admin คนแรกได้
        verify($this->form($admin, ['username' => 'admin', 'fullname' => 'x', 'email' => 'admin@smartqueue.test', 'role' => User::ROLE_HEAD, 'active' => 1])->save())->true();

        // ตอนนี้ nurse เป็น admin คนเดียว → ให้คนอื่น (เช่น หัวหน้าใหม่) ลด nurse ไม่ได้
        $admin->refresh();
        Yii::$app->user->login($admin);
        $f = $this->form($other, ['username' => 'nurse', 'fullname' => 'x', 'email' => 'nurse@smartqueue.test', 'role' => User::ROLE_STAFF, 'active' => 1]);
        verify($f->save())->false();
        verify($f->getFirstError('role'))->stringContainsString('อย่างน้อย 1 บัญชี');
    }

    public function testPasswordChangeRotatesAuthKey(): void
    {
        Yii::$app->user->login($this->user('admin'));
        $u = $this->user('doctor');
        $oldKey = $u->auth_key;
        $f = $this->form($u, ['username' => 'doctor', 'fullname' => $u->fullname, 'email' => $u->email, 'role' => User::ROLE_DOCTOR, 'active' => 1,
            'password' => 'NewDoctor#1', 'password_repeat' => 'NewDoctor#1']);
        verify($f->save())->true();
        $u->refresh();
        verify($u->auth_key)->notEquals($oldKey);
        verify(AdminAudit::find()->where(['entity' => 'user', 'entity_id' => (string)$u->id, 'action' => 'password'])->exists())->true();
    }

    // ------------------------------------------------------------------ routes / master data

    public function testRouteStepValidation(): void
    {
        $points = ServicePoint::find()->with('rooms')->all();
        $ped = ServicePoint::findOne(['code' => 'PED'])->id;
        $fin = ServicePoint::findOne(['code' => 'FIN'])->id;

        verify(RouteController::validateSteps([], $points))->equals(['ต้องมีอย่างน้อย 1 ขั้นตอน']);
        verify(RouteController::validateSteps(RouteController::normalize([
            ['service_point_id' => $ped, 'room_type' => 'screen', 'label' => 'คัดกรอง'],
            ['service_point_id' => '', 'room_type' => '', 'label' => ''],               // แถวว่างถูกตัดทิ้ง
            ['service_point_id' => $fin, 'room_type' => 'cashier', 'label' => 'การเงิน', 'is_optional' => '1'],
        ]), $points))->equals([]);

        $errors = RouteController::validateSteps([
            ['service_point_id' => $ped, 'room_type' => 'cashier', 'label' => 'x', 'is_optional' => 1],
            ['service_point_id' => 999, 'room_type' => 'exam', 'label' => 'y', 'is_optional' => 0],
        ], $points);
        verify($errors[0])->stringContainsString('ไม่มีห้องประเภท ช่องการเงิน');
        verify($errors[1])->stringContainsString('ขั้นที่ 2: เลือกจุดบริการ');
        verify(end($errors))->stringContainsString('ขั้นแรกต้องไม่ใช่');
    }

    public function testRouteInUseIsDetected(): void
    {
        $route = Route::findOne(['name' => 'เด็กป่วย']);
        verify(RouteController::activeVisits($route->id))->equals(0);
        $vn = sprintf('%02d', ((int)date('Y') + 543) % 100) . date('md') . '000001';
        (new QueueService(new LocalHisAdapter()))->checkin($vn, ServicePoint::findOne(['code' => 'PED']));
        verify(RouteController::activeVisits($route->id))->equals(1);
    }

    public function testPointPrefixMustBeUniqueSingleLetter(): void
    {
        $p = new ServicePoint(['code' => 'eye', 'prefix' => 'k', 'name' => 'คลินิกตา']);
        verify($p->validate())->false();
        verify($p->code)->equals('EYE');
        verify($p->getFirstError('prefix'))->stringContainsString('ใช้กับจุดอื่นแล้ว');
        $p->prefix = 'E1';
        verify($p->validate(['prefix']))->false();
        $p->prefix = 'e';
        verify($p->validate())->true();
    }
}
