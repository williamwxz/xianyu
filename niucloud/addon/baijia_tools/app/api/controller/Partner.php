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

    public function settings(): Response
    {
        return success((new PartnerService())->saveSettings($this->request->post()));
    }

    public function buttons(): Response
    {
        return success((new PartnerService())->buttons());
    }

    public function saveButton(): Response
    {
        return success((new PartnerService())->saveButton($this->request->post()));
    }

    public function deleteButton(): Response
    {
        return success((new PartnerService())->deleteButton((int)$this->request->post('id', 0)));
    }

    public function goods(): Response
    {
        return success((new PartnerService())->goods());
    }

    public function saveGoods(): Response
    {
        return success((new PartnerService())->saveGoods($this->request->post()));
    }
}
