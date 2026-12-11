<?php
namespace addon\baijia_tools\app\api\controller;

use addon\baijia_tools\app\service\api\KfcOrderService;
use core\base\BaseApiController;
use think\Response;

class KfcOrder extends BaseApiController
{
    public function checkout(): Response
    {
        return success((new KfcOrderService())->checkout($this->request->params([
            ['brand','kfc'],['source',''],['city',''],['store',''],['phone',''],['goods',[]],['request_key',''],['dine','pack']
        ])));
    }

    public function pay(): Response
    {
        return success((new KfcOrderService())->pay($this->request->params([['sn','']])['sn']));
    }

    public function detail(): Response
    {
        return success((new KfcOrderService())->detail($this->request->params([['sn','']])['sn']));
    }

    public function orders(): Response
    {
        return success((new KfcOrderService())->memberOrders((int)$this->request->params([['page',1]])['page']));
    }

    public function notifyConfig(): Response
    {
        return success((new KfcOrderService())->notifyConfig());
    }
}
