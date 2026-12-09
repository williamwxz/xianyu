<?php
namespace addon\baijia_tools\app\adminapi\controller;

use addon\baijia_tools\app\service\core\HomeBannerService;
use core\base\BaseAdminController;
use think\Response;

class HomeBanner extends BaseAdminController
{
    public function read(): Response
    {
        return success(['items' => HomeBannerService::all($this->request->siteId())]);
    }

    public function edit(): Response
    {
        $items = $this->request->param('items', []);
        $saved = HomeBannerService::save($this->request->siteId(), is_array($items) ? $items : []);
        return success('保存成功', ['items' => $saved]);
    }
}
