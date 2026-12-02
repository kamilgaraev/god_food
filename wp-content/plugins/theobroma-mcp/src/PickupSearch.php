<?php
declare(strict_types=1);
namespace Theobroma\Mcp;

/** Address-based discovery only: never chooses a delivery or creates an order. */
final class PickupSearch
{
    public static function find(array $args, array $providers, callable $geocode, callable $load): array
    {
        $providers = array_values(array_intersect($providers, isset($args['provider']) ? [$args['provider']] : ['cdek', 'ozon']));
        if (!$providers) { throw new \InvalidArgumentException('Выбранная служба доставки недоступна.'); }
        $origin = $geocode($args);
        if (!self::coordinates($origin)) { throw new \InvalidArgumentException('Не удалось определить точный адрес. Уточните улицу и номер дома.'); }
        $lat = (float)$origin['latitude']; $lon = (float)$origin['longitude'];
        $radius = 5000;
        $latDelta = $radius / 111195;
        $lonDelta = $latDelta / max(0.01, cos(deg2rad($lat)));
        $points = []; $errors = []; $limited = [];
        foreach ($providers as $provider) {
            try {
                $list = [];
                foreach ($provider === 'ozon' ? [500,1500,5000] : [5000] as $windowRadius) {
                    $scale = $windowRadius / $radius;
                    $window = ['left_bottom_lat'=>max(-90,$lat-$latDelta*$scale), 'left_bottom_long'=>max(-180,$lon-$lonDelta*$scale), 'right_top_lat'=>min(90,$lat+$latDelta*$scale), 'right_top_long'=>min(180,$lon+$lonDelta*$scale)];
                    try { $batch = $load($provider, $window); }
                    catch (\Throwable $error) { if (!$list) { throw $error; } $errors[$provider] = 'Расширение поиска недоступно; показаны ранее полученные ПВЗ.'; break; }
                    foreach ($batch as $point) {
                        if (!empty($point['id']) && self::coordinates($point) && self::distance($origin,$point)<=$windowRadius) { $list[(string)$point['id']] = $point; }
                    }
                    if ($provider !== 'ozon' || count($list)>=($args['offset']??0)+($args['limit']??5)+1) { break; }
                }
                if ($provider === 'ozon') { $limited[] = $provider; }
                foreach ($list as $point) {
                    if (empty($point['id']) || !self::coordinates($point)) { continue; }
                    $distance = self::distance($origin,$point);
                    if ($distance > $radius) { continue; }
                    $points[$provider.':'.$point['id']] = $point + ['provider'=>$provider, 'distance_m'=>(int)round($distance)];
                }
            } catch (\Throwable) { $errors[$provider] = 'Не удалось получить ПВЗ этой службы. Повторите поиск позже.'; }
        }
        $points = array_values($points);
        usort($points, static fn($a,$b) => ($a['distance_m'] <=> $b['distance_m']) ?: strcmp($a['provider'].':'.$a['id'], $b['provider'].':'.$b['id']));
        $nearest = [];
        foreach ($points as $point) { $nearest[$point['provider']] ??= $point; }
        $offset = $args['offset'] ?? 0; $limit = $args['limit'] ?? 5;
        return ['origin'=>$origin, 'nearest_by_provider'=>$nearest ?: (object)[], 'points'=>array_slice($points,$offset,$limit), 'next_offset'=>count($points)>$offset+$limit ? $offset+$limit : null,
            'distance_type'=>'straight_line', 'search_radius_m'=>$radius, 'provider_errors'=>$errors ?: (object)[], 'limited_providers'=>$limited,
            'notice'=>'Ближайшие среди полученных ПВЗ в радиусе 5 км; расстояние по прямой. При limited_providers список службы может быть неполным. Покажите адрес ПВЗ покупателю; доступность для корзины и тариф проверяет quote_checkout.'];
    }

    public static function selectAddress(array $args, array $suggestions): array
    {
        preg_match_all('/\d+/u', $args['address'], $requested);
        $matches = [];
        foreach ($suggestions as $item) {
            preg_match_all('/\d+/u', (string)($item['address'] ?? ''), $numbers);
            if (!$requested[0] || self::normalizeAddress((string)($item['address'] ?? '')) !== self::normalizeAddress($args['address']) || trim((string)($item['address'] ?? '')) === ''
                || mb_strtolower(trim((string)($item['city'] ?? ''))) !== mb_strtolower(trim($args['city'])) || !self::coordinates($item)) { continue; }
            $matches[(string)$item['latitude'].':'.(string)$item['longitude']] = $item;
        }
        if (!$matches) { throw new \InvalidArgumentException('Не удалось однозначно определить дом. Уточните город, улицу, номер дома и корпус.'); }
        $item = reset($matches);
        // Multiple POIs/entrances of the same normalized building may have nearby coordinates.
        foreach ($matches as $candidate) {
            $dy = ((float)$candidate['latitude']-(float)$item['latitude'])*111195;
            $dx = ((float)$candidate['longitude']-(float)$item['longitude'])*111195*cos(deg2rad((float)$item['latitude']));
            if (hypot($dx,$dy)>100) { throw new \InvalidArgumentException('Адрес неоднозначен. Уточните улицу, дом и корпус.'); }
        }
        return ['latitude'=>(float)$item['latitude'], 'longitude'=>(float)$item['longitude'], 'address'=>$item['address'], 'city'=>$item['city']];
    }

    private static function distance(array $origin, array $point): float
    {
        $a = sin(deg2rad((float)$point['latitude']-(float)$origin['latitude'])/2)**2
            + cos(deg2rad((float)$origin['latitude']))*cos(deg2rad((float)$point['latitude']))*sin(deg2rad((float)$point['longitude']-(float)$origin['longitude'])/2)**2;
        return 6371000 * 2 * asin(sqrt(max(0,min(1,$a))));
    }

    private static function normalizeAddress(string $address): string
    {
        $address = mb_strtolower(trim($address));
        $address = preg_replace('/(?<!\p{L})(?:пр-кт|пр-т|просп\.)(?!\p{L})/u', 'проспект', $address);
        $address = preg_replace('/(?<!\p{L})(?:ул\.?|улица|дом|д\.?)(?=\s|\d|,|$)/u', '', $address);
        $address = preg_replace('/(?<!\p{L})(?:корпус|корп\.?)(?=\s|\d|$)/u', 'к', $address);
        $address = preg_replace('/(?<!\p{L})(?:строение|стр\.?)(?=\s|\d|$)/u', 'с', $address);
        return preg_replace('/[^\p{L}\p{N}\/-]/u', '', $address);
    }

    private static function coordinates(array $point): bool
    {
        return isset($point['latitude'],$point['longitude']) && is_numeric($point['latitude']) && is_numeric($point['longitude'])
            && is_finite((float)$point['latitude']) && is_finite((float)$point['longitude'])
            && abs((float)$point['latitude'])<=90 && abs((float)$point['longitude'])<=180;
    }
}
