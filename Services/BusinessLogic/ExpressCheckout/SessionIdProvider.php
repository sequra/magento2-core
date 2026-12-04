<?php

namespace Sequra\Core\Services\BusinessLogic\ExpressCheckout;

use Magento\Customer\Model\Session as CustomerSession;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutSessionIdProviderInterface;

/**
 * Class SessionIdProvider
 *
 * The storefront session's id, for integration-core's per-shopper Express Checkout throttle.
 */
class SessionIdProvider implements ExpressCheckoutSessionIdProviderInterface
{
    /**
     * @var CustomerSession
     */
    private CustomerSession $customerSession;

    /**
     * SessionIdProvider constructor.
     *
     * @param CustomerSession $customerSession
     */
    public function __construct(CustomerSession $customerSession)
    {
        $this->customerSession = $customerSession;
    }

    /**
     * The storefront session's id, or null when there is none.
     *
     * @return string|null
     */
    public function getSessionId(): ?string
    {
        $sessionId = $this->customerSession->getSessionId();

        return is_string($sessionId) && $sessionId !== '' ? $sessionId : null;
    }
}
