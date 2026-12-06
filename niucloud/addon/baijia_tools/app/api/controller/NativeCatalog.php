<?php
namespace addon\baijia_tools\app\api\controller;

use addon\baijia_tools\app\service\api\NativeCatalogService;
use addon\baijia_tools\app\service\core\KfcSupply;
use core\base\BaseApiController;
use think\Response;

class NativeCatalog extends BaseApiController
{
    public function kfc(): Response
    {
        $args = $this->request->params([['city', ''], ['store', ''], ['source','']]);
        $site = $this->request->siteId();
        if ($args['store'] === '' && KfcSupply::active($site) === KfcSupply::PAUSED)
            return success(['stores'=>[], 'paused'=>true]);
        $source = KfcSupply::forNewOrder($site,(string)$args['source']);
        return success(KfcSupply::catalog($source)->kfc((string)$args['city'], (string)$args['store']) + ['source'=>$source]);
    }

    public function kfcItem(): Response
    {
        $args = $this->request->params([['store',''],['item',''],['source','']]);
        $source = KfcSupply::forNewOrder($this->request->siteId(),(string)$args['source']);
        return success(KfcSupply::catalog($source)->kfcItem($args['store'],$args['item']));
    }

    public function dining(): Response
    {
        $args = $this->request->params([['brand', ''], ['city', ''], ['store', ''], ['source', '']]);
        $brand = (string)$args['brand'];
        if ($brand === 'kfc') return $this->kfc();
        $site = $this->request->siteId();
        if ($args['store'] === '' && KfcSupply::active($site) === KfcSupply::PAUSED)
            return success(['stores' => [], 'paused' => true]);
        $source = KfcSupply::forNewOrder($site, (string)$args['source']);
        return success((new NativeCatalogService())->dining($brand, (string)$args['city'], (string)$args['store']) + ['source' => $source]);
    }

    public function diningItem(): Response
    {
        $args = $this->request->params([['brand', ''], ['store', ''], ['item', ''], ['source', '']]);
        $brand = (string)$args['brand'];
        if ($brand === 'kfc') return $this->kfcItem();
        KfcSupply::forNewOrder($this->request->siteId(), (string)$args['source']);
        return success((new NativeCatalogService())->diningItem($brand, (string)$args['store'], (string)$args['item']));
    }

    public function movies(): Response
    {
        $args = $this->request->params([['city', ''], ['film', ''], ['cinema', ''], ['page', 1]]);
        return success((new NativeCatalogService())->movies((string)$args['city'], (string)$args['film'], (string)$args['cinema'], (int)$args['page']));
    }
}
