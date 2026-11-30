<?php

namespace common\assets;

use common\services\Realtime;
use Yii;
use yii\helpers\Json;
use yii\web\AssetBundle;
use yii\web\View;

/**
 * centrifuge-js (MIT, self-hosted ให้ทีวีทำงานได้แม้ไม่มีอินเทอร์เน็ต)
 */
class RealtimeAsset extends AssetBundle
{
    public $sourcePath = '@common/assets/liquid';
    public $js = ['js/vendor/centrifuge-5.8.0.js'];
    public $depends = [LiquidAsset::class];
    public $publishOptions = ['forceCopy' => YII_ENV_DEV];

    /**
     * ลงทะเบียน realtime ให้หน้านี้ และคืน JS literal สำหรับอาร์กิวเมนต์ที่ 4 ของ SQ.poll ('null' = polling อย่างเดียว)
     * @param string[] $channels
     */
    public static function client(View $view, array $channels, string $tokenUrl, int $ttl = 43200, int $jitterMs = 0): string
    {
        $cfg = Yii::$container->get(Realtime::class)->clientConfig($channels, $tokenUrl, $ttl, $jitterMs);
        if ($cfg === null) {
            return 'null';
        }
        static::register($view);
        return Json::htmlEncode($cfg);
    }
}
