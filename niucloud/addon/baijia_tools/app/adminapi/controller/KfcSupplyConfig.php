<?php
namespace addon\baijia_tools\app\adminapi\controller;

use addon\baijia_tools\app\service\core\KfcSupply;
use core\base\BaseAdminController;
use think\Response;

class KfcSupplyConfig extends BaseAdminController
{
    public function read(): Response
    {
        return success(KfcSupply::settings($this->request->siteId()));
    }

    public function edit(): Response
    {
        $source = $this->request->params([['source','']])['source'];
        KfcSupply::select($this->request->siteId(),is_string($source) ? $source : '');
        return success('保存成功');
    }
}
