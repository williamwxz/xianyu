<?php
namespace addon\baijia_tools\app\api\controller;

use addon\baijia_tools\app\service\api\MemberProfileService;
use core\base\BaseApiController;
use think\Response;

class Profile extends BaseApiController
{
    public function get(): Response
    {
        return success((new MemberProfileService())->get());
    }

    public function save(): Response
    {
        return success((new MemberProfileService())->save($this->request->post()));
    }
}
