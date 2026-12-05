<?php
namespace addon\baijia_tools\app\job;

use addon\baijia_tools\app\service\core\TransferReconcile;
use core\base\BaseJob;

class TransferReconcileJob extends BaseJob
{
    public function doJob()
    {
        return '核对微信提现 ' . (new TransferReconcile())->run();
    }
}
