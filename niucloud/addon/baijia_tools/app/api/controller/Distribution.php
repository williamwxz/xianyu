<?php
namespace addon\baijia_tools\app\api\controller;

use addon\baijia_tools\app\service\api\DistributionService;
use core\base\BaseApiController;
use think\Response;

class Distribution extends BaseApiController
{
    public function summary(): Response
    {
        return success((new DistributionService())->summary());
    }

    public function fans(): Response
    {
        return success((new DistributionService())->fans($this->request->params([['page', 1], ['level', 1]])));
    }

    public function orders(): Response
    {
        return success((new DistributionService())->orders($this->request->params([['page', 1], ['tab', ''], ['level', 0]])));
    }

    public function qrcode(): Response
    {
        return success((new DistributionService())->qrcode());
    }

    public function bindReferrer(): Response
    {
        $pid = (int)$this->request->param('pid', 0);
        return success((new DistributionService())->bindReferrer($pid));
    }
}
