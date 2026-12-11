<?php
namespace addon\baijia_tools\app\adminapi\controller;

use addon\baijia_tools\app\service\core\DiningShare;
use addon\baijia_tools\app\service\core\KfcSupply;
use core\base\BaseAdminController;
use think\Response;

class KfcSupplyConfig extends BaseAdminController
{
    public function read(): Response
    {
        $site = $this->request->siteId();
        return success(KfcSupply::settings($site) + ['share_rate'=>DiningShare::rate($site)]);
    }

    public function edit(): Response
    {
        $args = $this->request->params([['source',''],['share_rate','']]);
        $site = $this->request->siteId();
        if ($args['share_rate'] !== '' && $args['share_rate'] !== null) DiningShare::save($site, $args['share_rate']);
        if ($args['source'] !== '') KfcSupply::select($site,is_string($args['source']) ? $args['source'] : '');
        return success('保存成功');
    }
}
