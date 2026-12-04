<?php

namespace Sequra\Core\Api\ExpressCheckout;

/**
 * Interface SolicitInterface
 */
interface SolicitInterface
{
    /**
     * Solicits the Express Checkout order for the cart and returns its cart summary.
     *
     * @param string $cartId
     *
     * @return mixed[]
     */
    public function solicit(string $cartId): array;
}
