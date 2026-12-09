<?php
namespace addon\baijia_tools\app\api\controller;

use addon\baijia_tools\app\service\core\HomeBannerService;
use core\base\BaseApiController;
use think\Response;

class HomeBanner extends BaseApiController
{
    public function index(): Response
    {
        $siteId = (int)$this->request->apiSiteId() ?: (int)$this->request->siteId();
        return success(['items' => HomeBannerService::publicList($siteId)]);
    }
}
