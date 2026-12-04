<?php

namespace Sequra\Core\Services\BusinessLogic\ExpressCheckout;

use Magento\Customer\Model\Session as CustomerSession;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutFlowTokenStorageInterface;

/**
 * Class FlowTokenStorage
 *
 * Keeps the shopper's Express Checkout flow tokens, each naming the cart its form may change, on the
 * customer session.
 */
class FlowTokenStorage implements ExpressCheckoutFlowTokenStorageInterface
{
    /**
     * Customer-session key of the token map. The key older releases stored their map under, so
     * forms open across a release keep their tokens.
     */
    private const SESSION_KEY ='sequra_express_solicited_quotes';

    /**
     * @var CustomerSession
     */
    private CustomerSession $customerSession;

    /**
     * FlowTokenStorage constructor.
     *
     * @param CustomerSession $customerSession
     */
    public function __construct(CustomerSession $customerSession)
    {
        $this->customerSession = $customerSession;
    }

    /**
     * The session's token map, oldest first, with the cart ids as strings.
     *
     * @return array<string, string>
     */
    public function getFlowTokens(): array
    {
        $stored = $this->customerSession->getData(self::SESSION_KEY);
        if (!is_array($stored)) {
            return [];
        }

        $tokens = [];
        foreach ($stored as $token => $cartId) {
            if (!is_string($token) || !is_scalar($cartId)) {
                continue;
            }

            $tokens[$token] = (string)$cartId;
        }

        return $tokens;
    }

    /**
     * Replaces the session's token map.
     *
     * @param string[] $tokens Flow token to cart id map.
     *
     * @return void
     */
    public function saveFlowTokens(array $tokens): void
    {
        // @phpstan-ignore-next-line magic method forwarded to Storage via SessionManager::__call
        $this->customerSession->setData(self::SESSION_KEY, $tokens);
    }
}
