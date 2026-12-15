<?php
declare(strict_types=1);
namespace Theobroma\Commerce\Tests;
use Theobroma\Commerce\Checkout\CheckoutProductLines;
use Theobroma\Commerce\Rest\DeliveryProviderFailure;
use Theobroma\Commerce\Shipping\MissingProductWeight;
final class MissingProductWeightTest extends TestCase {
 public function testRejectsMissingWeightWithProductIdentity(): void {
  $p=new class {public function get_id(){return 337;}public function get_weight(){return '';}public function get_name(){return 'Молочный шоколад 30 г';}};
  try{(new CheckoutProductLines())->cdek([['data'=>$p,'product_id'=>337,'quantity'=>2]]);}catch(MissingProductWeight $e){$this->assertSame(337,$e->productId());$this->assertSame('Молочный шоколад 30 г',$e->productName());return;}
  throw new \RuntimeException('Expected an actionable missing-weight exception');
 }
 public function testQuoteExplainsTheProductIssueWithoutBlamingAddress(): void {
  $failure=DeliveryProviderFailure::forQuote('cdek',new MissingProductWeight(484,'Набор «Классика»'));
  $this->assertSame('Не удалось рассчитать доставку для товара: Набор «Классика». Свяжитесь с нами — поможем оформить заказ.',$failure->publicMessage());
  $this->assertSame(484,$failure->logContext()['product_id']);
  $this->assertSame('missing_product_weight',$failure->logContext()['reason']);
 }
 public function testDoesNotReplaceOtherProviderFailures(): void {
  $failure=DeliveryProviderFailure::forQuote('cdek',new \RuntimeException('upstream timed out'));
  $this->assertSame('Не удалось рассчитать доставку. Проверьте адрес и попробуйте ещё раз.',$failure->publicMessage());
 }
}
