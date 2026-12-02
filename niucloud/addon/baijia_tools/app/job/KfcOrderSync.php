<?php
namespace addon\baijia_tools\app\job;

use addon\baijia_tools\app\service\core\KfcFulfillment;
use core\base\BaseJob;

class KfcOrderSync extends BaseJob
{
    public function doJob()
    {
        return '核对肯德基订单 ' . (new KfcFulfillment())->run();
    }
}
