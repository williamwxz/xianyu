<?php
namespace addon\baijia_tools\app\api\controller;

use addon\baijia_tools\app\service\api\NativeCatalogService;
use addon\baijia_tools\app\service\core\KfcSupply;
use core\base\BaseApiController;
use think\Response;

class NativeCatalog extends BaseApiController
{
    private static function parseCoord($value, float $min, float $max): ?float
    {
        if (!is_numeric($value)) return null;
        $n = (float)$value;
        return (is_finite($n) && $n != 0.0 && $n >= $min && $n <= $max) ? $n : null;
    }

    public function kfc(): Response
    {
        $args = $this->request->params([['city', ''], ['store', ''], ['source',''], ['lat', ''], ['lng', '']]);
        $site = $this->request->siteId();
        if ($args['store'] === '' && KfcSupply::active($site) === KfcSupply::PAUSED)
            return success(['stores'=>[], 'paused'=>true]);
        $source = KfcSupply::forNewOrder($site,(string)$args['source']);
        $lat = self::parseCoord($args['lat'], -90, 90);
        $lng = self::parseCoord($args['lng'], -180, 180);
        return success(self::publicMenu(KfcSupply::catalog($source)->kfc((string)$args['city'], (string)$args['store'], $lat, $lng)) + ['source'=>$source]);
    }

    /** share_fen is internal checkout data (it reveals the channel price); members only see prices. */
    private static function publicMenu(array $menu): array
    {
        if (isset($menu['items']) && is_array($menu['items'])) {
            foreach ($menu['items'] as &$item) unset($item['share_fen'], $item['channel_priced']);
            unset($item);
        }
        return $menu;
    }

    public function kfcItem(): Response
    {
        $args = $this->request->params([['store',''],['item',''],['source','']]);
        $source = KfcSupply::forNewOrder($this->request->siteId(),(string)$args['source']);
        return success(KfcSupply::catalog($source)->kfcItem($args['store'],$args['item']));
    }

    public function dining(): Response
    {
        $args = $this->request->params([['brand', ''], ['city', ''], ['store', ''], ['source', ''], ['lat', ''], ['lng', '']]);
        $brand = (string)$args['brand'];
        if ($brand === 'kfc') return $this->kfc();
        $site = $this->request->siteId();
        if ($args['store'] === '' && KfcSupply::active($site) === KfcSupply::PAUSED)
            return success(['stores' => [], 'paused' => true]);
        $source = KfcSupply::forNewOrder($site, (string)$args['source']);
        $lat = self::parseCoord($args['lat'], -90, 90);
        $lng = self::parseCoord($args['lng'], -180, 180);
        return success(self::publicMenu((new NativeCatalogService())->dining($brand, (string)$args['city'], (string)$args['store'], $lat, $lng)) + ['source' => $source]);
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
        $args = $this->request->params([['city', ''], ['film', ''], ['cinema', ''], ['page', 1], ['lat',''], ['lng',''], ['tab', 'hot']]);
        return success((new NativeCatalogService())->movies((string)$args['city'], (string)$args['film'], (string)$args['cinema'], (int)$args['page'],
            self::parseCoord($args['lat'], -90, 90), self::parseCoord($args['lng'], -180, 180), (string)$args['tab']));
    }
}
