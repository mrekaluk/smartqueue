<?php

namespace common\services\notify;

use common\models\NotifySubscription;

interface SenderInterface
{
    public function send(NotifySubscription $sub, Message $m): SendResult;
}
