<?php

namespace Sequra\Core\Services\BusinessLogic\ExpressCheckout;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;

/**
 * Class CartLoader
 *
 * Loads the quote an Express Checkout cart id names, active or not.
 */
class CartLoader
{
    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $quoteRepository;

    /**
     * CartLoader constructor.
     *
     * @param CartRepositoryInterface $quoteRepository
     */
    public function __construct(CartRepositoryInterface $quoteRepository)
    {
        $this->quoteRepository = $quoteRepository;
    }

    /**
     * Loads the quote whose id is the given cart id.
     *
     * Express drafts are left inactive between solicits so they never shadow the shopper's real
     * cart, so an inactive quote is the normal case and is loaded as well.
     *
     * @param string $cartId Quote id, as a string.
     *
     * @return Quote
     *
     * @throws NoSuchEntityException When no quote has that id.
     */
    public function load(string $cartId): Quote
    {
        try {
            $quote = $this->quoteRepository->getActive((int)$cartId);
        } catch (NoSuchEntityException $e) {
            $quote = $this->quoteRepository->get((int)$cartId);
        }

        if (!$quote instanceof Quote) {
            throw new NoSuchEntityException(__('No SeQura Express Checkout cart with id %1.', $cartId));
        }

        return $quote;
    }
}
