<?php
namespace addon\baijia_tools\app\adminapi\controller;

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
}
