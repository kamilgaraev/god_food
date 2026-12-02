<?php

declare(strict_types=1);
namespace Theobroma\Mcp;

/** Exposes native field/cart/shipping/gateway validation without process_payment(). */
final class GuestCheckout extends \WC_Checkout
{
    public function validateGuest(array &$data, \WP_Error &$errors): void { $this->validate_checkout($data, $errors); }
}
