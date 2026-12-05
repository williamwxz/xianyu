<?php
namespace addon\baijia_tools\app\adminapi\controller;

use addon\baijia_tools\app\service\core\CpsOrderService;
use addon\baijia_tools\app\service\core\PartnerShop as Shops;
use core\base\BaseAdminController;
use think\Response;

/** Admin is the only binding source between a partner member and a shop. */
class PartnerShop extends BaseAdminController
{
    public function lists(): Response
    {
        $page = (int)$this->request->params([['page', 1]])['page'];
        return success(Shops::page($this->request->siteId(), $page));
    }

    public function bind(): Response
    {
        $data = $this->request->params([['member_id', 0], ['shop_name', '']]);
        $id = Shops::bind($this->request->siteId(), (int)$data['member_id'], (string)$data['shop_name'], (int)$this->request->uid());
        return success('绑定成功', ['id' => $id]);
    }

    public function status(int $id): Response
    {
        $status = (int)$this->request->params([['status', 0]])['status'];
        Shops::setStatus($this->request->siteId(), $id, $status);
        return success('保存成功');
    }

    /** Shop orders waiting for the channel's actual net income (待对账). */
    public function held(): Response
    {
        $page = (int)$this->request->params([['page', 1]])['page'];
        return success(Shops::heldOrders($this->request->siteId(), $page));
    }

    /** Orders whose reversal is still outstanding because the member had withdrawn. */
    public function reversals(): Response
    {
        $page = (int)$this->request->params([['page', 1]])['page'];
        return success(Shops::reversals($this->request->siteId(), $page));
    }

    /** Confirms one order's net settleable income from settlement evidence. */
    public function confirmNet(): Response
    {
        $data = $this->request->params([['source', ''], ['order_sn', ''], ['net_income', ''], ['evidence', '']]);
        $row = (new CpsOrderService())->confirmNet($this->request->siteId(), (string)$data['source'], (string)$data['order_sn'],
            $data['net_income'], (string)$data['evidence']);
        return success('已确认', $row);
    }
}
