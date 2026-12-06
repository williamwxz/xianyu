<?php
namespace addon\baijia_tools\app\service\core;

use addon\baijia_tools\app\service\api\NativeCatalogService;
use app\service\core\sys\CoreConfigService;
use core\exception\ApiException;

class KfcSupply
{
    public const ORIGINAL = 'mayi';
    public const PAUSED = 'paused';
    private const KEY = 'BAIJIA_KFC_SUPPLY';
    private const SOURCES = [
        self::ORIGINAL => ['name'=>'蚂蚁星球', 'catalog'=>NativeCatalogService::class, 'gateway'=>KfcGateway::class],
    ];

    public static function active(int $site): string
    {
        $config = (new CoreConfigService())->getConfigValue($site,self::KEY);
        return $config['source'] ?? self::ORIGINAL;
    }

    public static function settings(int $site): array
    {
        $options = [];
        foreach (self::SOURCES as $key=>$source) $options[] = ['value'=>$key,'label'=>$source['name']];
        $options[] = ['value'=>self::PAUSED,'label'=>'暂停新单'];
        return ['source'=>self::active($site),'options'=>$options];
    }

    public static function select(int $site, string $source): void
    {
        if ($source !== self::PAUSED && !isset(self::SOURCES[$source])) throw new ApiException('请选择已接入的货源');
        (new CoreConfigService())->setConfig($site,self::KEY,['source'=>$source]);
    }

    public static function forNewOrder(int $site, string $expected = ''): string
    {
        $source = self::active($site);
        if ($source === self::PAUSED) throw new ApiException('本站在线点餐暂停接单');
        if (!isset(self::SOURCES[$source]) || ($expected !== '' && $expected !== $source))
            throw new ApiException('点餐货源已变更，请返回重新选择门店');
        return $source;
    }

    public static function catalog(string $source)
    {
        $class = self::SOURCES[$source]['catalog'] ?? null;
        if (!$class) throw new ApiException('门店货源不可用');
        return new $class();
    }

    public static function gateway(int $site, array $payload): NativeTradeGateway
    {
        // Quotes created before manual selection always belong to Mayi.
        $class = self::SOURCES[$payload['source'] ?? self::ORIGINAL]['gateway'] ?? null;
        if (!$class) throw new ApiException('订单原货源不可用，请联系商户');
        return new $class($site);
    }
}
