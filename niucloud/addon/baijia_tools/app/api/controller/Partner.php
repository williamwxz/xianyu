<?php
namespace addon\baijia_tools\app\api\controller;

use addon\baijia_tools\app\service\api\PartnerService;
use core\base\BaseApiController;
use think\Response;

class Partner extends BaseApiController
{
    public function shop(): Response
    {
        return success((new PartnerService())->overview());
    }

    public function orders(): Response
    {
        return success((new PartnerService())->orders($this->request->params([['page', 1], ['tab', '']])));
    }

    public function income(): Response
    {
        return success((new PartnerService())->income());
    }

    public function qrcode(): Response
    {
        return success((new PartnerService())->qrcode());
    }
}
