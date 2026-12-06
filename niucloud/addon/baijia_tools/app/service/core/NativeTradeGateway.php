<?php
namespace addon\baijia_tools\app\service\core;

use core\exception\ApiException;
use GuzzleHttp\Client;

abstract class NativeTradeGateway
{
    public function __construct(protected int $site) {}

    public static function sign(array $params, string $key, string $secret): string
    {
        ksort($params, SORT_STRING);
        $edge = 'apikey=' . $key . '&secret=' . $secret;
        $parts = [$edge];
        foreach ($params as $name => $value) {
            if ($value !== null && $value !== '') $parts[] = $name . '=' . $value;
        }
        $parts[] = $edge;
        return md5(implode('&', $parts));
    }

    public function call(string $method, array $params): array
    {
        $key = (string)env('HAOJINGKE.APIKEY', '');
        $secret = (string)env('HAOJINGKE.SECRET', '');
        if (!$key || !$secret || $this->site <= 0 || $this->site !== (int)env('HAOJINGKE.SITE_ID')) throw new ApiException('本站交易服务暂不可用');
        if ($method === static::CREATE_METHOD && !static::approved($params['third_orderid'] ?? '')) throw new ApiException('该笔交易尚待商户确认');
        if (!in_array($method, static::UNSIGNED, true)) $params['sign'] = self::sign($params, $key, $secret);
        try {
            $response = (new Client(['timeout'=>10, 'connect_timeout'=>4, 'allow_redirects'=>false]))
                ->post('https://api-gw.haojingke.com/index.php/v2/api/' . static::PREFIX . '/' . $method, ['query'=>['apikey'=>$key] + $params]);
            $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\Throwable $e) {
            throw new ApiException('交易供应商响应中断，请稍后查看订单');
        }
        if ((string)($body['status_code'] ?? '') !== '200') {
            $code = (int)($body['status_code'] ?? 0);
            if (static::PREFIX === 'diancan' && $code === -999 && ($body['message'] ?? '') === '无权限') {
                throw new ApiException('本站肯德基点餐接口尚未获得供应商授权', $code);
            }
            throw new ApiException('供应商未确认请求，请稍后重试或联系商户', $code);
        }
        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    public static function approved(string $sn): bool
    {
        $rule = trim((string)env(static::APPROVAL, ''));
        if ($sn === '' || $rule === '') return false;
        return $rule === '*' || hash_equals($rule, $sn);
    }

}
