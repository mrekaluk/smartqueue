<?php

namespace common\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * ประวัติการแก้ไขตั้งค่า (ใคร ทำอะไร กับอะไร เมื่อไร)
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $action create|update|delete|password|role
 * @property string $entity
 * @property string|null $entity_id
 * @property string $summary
 * @property array|null $changes {field: [old, new]}
 * @property string|null $ip
 * @property string $created_at
 */
class AdminAudit extends ActiveRecord
{
    /** ไม่เก็บค่าเหล่านี้ใน audit */
    private const SECRET = ['password_hash', 'auth_key', 'password_reset_token', 'verification_token'];

    public static function tableName()
    {
        return '{{%admin_audit}}';
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    public static function record(string $action, string $entity, $id, string $summary, array $changes = []): void
    {
        foreach (self::SECRET as $k) {
            if (array_key_exists($k, $changes)) {
                $changes[$k] = ['***', '***'];
            }
        }
        $app = Yii::$app;
        (new self([
            'user_id' => $app->has('user') && !$app->user->isGuest ? $app->user->id : null,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $id === null ? null : (string)$id,
            'summary' => mb_substr($summary, 0, 255),
            'changes' => $changes ?: null,
            'ip' => $app->request instanceof \yii\web\Request ? $app->request->userIP : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]))->save(false);
    }

    /** เทียบค่าเดิม/ค่าใหม่ของ ActiveRecord (เรียกก่อน save) */
    public static function diff(ActiveRecord $m): array
    {
        $out = [];
        foreach ($m->getDirtyAttributes() as $k => $new) {
            $old = $m->getOldAttribute($k);
            if ((string)$old !== (string)$new) {
                $out[$k] = [$old, $new];
            }
        }
        return $out;
    }
}
