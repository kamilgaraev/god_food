<?php

declare(strict_types=1);

namespace Theobroma\Commerce\Tests;

use Theobroma\Commerce\Checkout\CdekCheckoutService;
use Theobroma\Commerce\Integrations\Cdek\CdekClient;
use Theobroma\Commerce\Tests\Fakes\MemoryTokenStore;
use Theobroma\Commerce\Tests\Fakes\RecordingTransport;

final class CdekCheckoutServiceTest extends TestCase
{
    public function testReturnsNormalizedPickupPointsForResolvedCity(): void
    {
        $tokens = new MemoryTokenStore();
        $tokens->put('token', time() + 3600);
        $transport = new RecordingTransport([
            ['status' => 200, 'body' => [['code' => 44, 'city' => 'Москва']]],
            ['status' => 200, 'body' => [[
                'code' => 'MSK1',
                'name' => 'ПВЗ СДЭК',
                'work_time' => '10:00–20:00',
                'location' => ['address_full' => 'Москва, Арбат, 1', 'latitude' => 55.75, 'longitude' => 37.59],
            ]]],
        ]);
        $service = new CdekCheckoutService(new CdekClient($transport, $tokens, 'id', 'secret'));

        $points = $service->points('Москва');

        $this->assertSame('MSK1', $points[0]['id']);
        $this->assertSame('Москва, Арбат, 1', $points[0]['address']);
        $this->assertSame(37.59, $points[0]['longitude']);
    }

    public function testResolvesKazakhstanCityForQuote(): void
    {
        $tokens = new MemoryTokenStore();
        $tokens->put('token', time() + 3600);
        $transport = new RecordingTransport([
            ['status' => 200, 'body' => [['code' => 4756, 'country_code' => 'KZ']]],
            ['status' => 200, 'body' => ['tariff_codes' => [
                ['tariff_code' => 136, 'delivery_mode' => 2, 'delivery_sum' => 900],
            ]]],
            ['status' => 200, 'body' => ['total_sum' => 900, 'currency' => 'RUB']],
        ]);
        $service = new CdekCheckoutService(new CdekClient($transport, $tokens, 'id', 'secret'));
        $quote = $service->quote(['to_location' => ['country_code' => 'KZ', 'city' => 'Алматы']], 'pickup');
        $this->assertSame('KZ', $transport->requests[0]['options']['query']['country_codes']);
        $this->assertSame(4756, $transport->requests[1]['options']['json']['to_location']['code']);
        $this->assertSame(900.0, $quote->cost());
    }

    public function testReturnsCheapestConfirmedRateForRequestedKind(): void
    {
        $tokens = new MemoryTokenStore();
        $tokens->put('token', time() + 3600);
        $transport = new RecordingTransport([['status' => 200, 'body' => ['tariff_codes' => [
            ['tariff_code' => 136, 'delivery_mode' => 2, 'delivery_sum' => 490, 'period_min' => 2, 'period_max' => 3],
            ['tariff_code' => 137, 'delivery_mode' => 2, 'delivery_sum' => 350, 'period_min' => 3, 'period_max' => 4],
        ]]], ['status' => 200, 'body' => ['total_sum' => 350, 'currency' => 'RUB']]]);
        $service = new CdekCheckoutService(new CdekClient($transport, $tokens, 'id', 'secret'));

        $quote = $service->quote(['type' => 1, 'from_location' => ['code' => 1], 'to_location' => ['city' => 'Москва'], 'packages' => [['weight' => 100]]], 'pickup');

        $this->assertSame(350.0, $quote->cost());
        $this->assertSame(137, $quote->createPayload()['tariff_code']);
        $this->assertSame('pickup', $quote->createPayload()['delivery_kind']);
    }
    public function testKeepsWarehouseOriginInQuote(): void
    {
        $tokens = new MemoryTokenStore();
        $tokens->put('token', time() + 3600);
        $transport = new RecordingTransport([['status' => 200, 'body' => [[
            'code' => 'MSK362', 'is_reception' => true, 'location' => ['city_code' => 44],
        ]]], ['status' => 200, 'body' => ['tariff_codes' => [
            ['tariff_code' => 136, 'delivery_mode' => 4, 'delivery_sum' => 490],
            ['tariff_code' => 138, 'delivery_mode' => 2, 'delivery_sum' => 300],
        ]]], ['status' => 200, 'body' => ['total_sum' => 490, 'currency' => 'RUB']]]);
        $service = new CdekCheckoutService(new CdekClient($transport, $tokens, 'id', 'secret'));
        $payload = ['shipment_point' => 'MSK362', 'to_location' => ['code' => 44]];
        $quote = $service->quote($payload, 'pickup');
        $this->assertSame(44, $transport->requests[1]['options']['json']['from_location']['code']);
        $this->assertSame(136, $quote->createPayload()['tariff_code']);
        $this->assertSame('MSK362', $quote->createPayload()['shipment_point']);
        $this->assertSame('MSK362', $transport->requests[1]['options']['json']['shipment_point']);
    }
    public function testRejectsCourierWithoutRequestingCarrier(): void
    {
        $tokens = new MemoryTokenStore();
        $transport = new RecordingTransport([]);
        $service = new CdekCheckoutService(new CdekClient($transport, $tokens, 'id', 'secret'));
        try {
            $service->quote(['shipment_point' => 'MSK362'], 'courier');
            throw new \RuntimeException('Courier quote must be rejected');
        } catch (\InvalidArgumentException $error) {
            $this->assertSame('СДЭК доступен только до пункта выдачи.', $error->getMessage());
        }
        $this->assertSame([], $transport->requests);
    }

    public function testUsesCarrierTotalWithVatAndInsurance(): void
    {
        $tokens = new MemoryTokenStore();
        $tokens->put('token', time() + 3600);
        $transport = new RecordingTransport([
            ['status' => 200, 'body' => ['tariff_codes' => [['tariff_code' => 136, 'delivery_mode' => 2, 'delivery_sum' => 195]]]],
            ['status' => 200, 'body' => ['delivery_sum' => 195, 'total_sum' => 269.66, 'currency' => 'RUB']],
        ]);
        $service = new CdekCheckoutService(new CdekClient($transport, $tokens, 'id', 'secret'));
        $quote = $service->quote(['services' => [['code' => 'INSURANCE', 'parameter' => '3470.00']]], 'pickup');
        $this->assertSame(269.66, $quote->cost());
        $this->assertSame('https://api.cdek.ru/v2/calculator/tariff', $transport->requests[1]['url']);
        $this->assertSame(136, $transport->requests[1]['options']['json']['tariff_code']);
        $this->assertSame('3470.00', $transport->requests[1]['options']['json']['services'][0]['parameter']);
    }
    public function testRejectsMissingFullTotalInsteadOfUsingBasePrice(): void
    {
        $tokens = new MemoryTokenStore();
        $tokens->put('token', time() + 3600);
        $transport = new RecordingTransport([
            ['status' => 200, 'body' => ['tariff_codes' => [['tariff_code' => 136, 'delivery_mode' => 2, 'delivery_sum' => 195]]]],
            ['status' => 200, 'body' => ['delivery_sum' => 195]],
        ]);
        $service = new CdekCheckoutService(new CdekClient($transport, $tokens, 'id', 'secret'));
        $this->assertThrows(static fn () => $service->quote([], 'pickup'), \Throwable::class);
    }

}
