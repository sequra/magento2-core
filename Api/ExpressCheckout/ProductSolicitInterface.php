<?php

namespace Sequra\Core\Api\ExpressCheckout;

/**
 * Interface ProductSolicitInterface
 *
 * Solicits a SeQura Express Checkout order for a single product on the product detail page.
 */
interface ProductSolicitInterface
{
    /**
     * Solicits the Express Checkout order for the viewed product and returns its cart summary.
     *
     * @param mixed[] $payload Add-to-cart form data (product, qty, options).
     *
     * @return mixed[]
     */
    public function solicit(array $payload): array;
}
