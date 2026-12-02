<?php

namespace Solspace\Freeform\Library\Helpers;

/**
 * Access Yii application components without the Craft app facade.
 *
 * Bridge only; methods can be removed once all callers migrate to native Craft 6 / Laravel APIs.
 * cut so far: view → HtmlStack/SoftAssetRegistrar; queue → QueueHealthScan default;
 * user → craftAuth; dashboard → Dashboard; setContainer → Laravel app()->singleton;
 * modules → Plugins; relations → ElementRelations.
 * Left: mailer (Yii Message); categories/tags (no facade yet); setModule/isActive (Yii module).
 */
final class YiiApp
{
    public static function mailer(): object
    {
        return \Yii::$app->get('mailer');
    }

    public static function categories(): object
    {
        return \Yii::$app->get('categories');
    }

    public static function tags(): object
    {
        return \Yii::$app->get('tags');
    }

    public static function setModule(string $id, mixed $module): void
    {
        \Yii::$app->setModule($id, $module);
    }

    public static function isActive(): bool
    {
        return null !== \Yii::$app;
    }
}
