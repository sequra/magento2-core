<?php

namespace Sequra\Core\Services\BusinessLogic\ExpressCheckout;

use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutPeerAddressProviderInterface;

/**
 * Class PeerAddressProvider
 *
 * The connection's own peer address, for integration-core's per-address Express Checkout throttle.
 *
 * Wired in di.xml to a RemoteAddress that reads REMOTE_ADDR only: a forwarded header is
 * client-supplied, so it could change per request and void the throttle.
 */
class PeerAddressProvider implements ExpressCheckoutPeerAddressProviderInterface
{
    /**
     * @var RemoteAddress
     */
    private RemoteAddress $remoteAddress;

    /**
     * PeerAddressProvider constructor.
     *
     * @param RemoteAddress $remoteAddress
     */
    public function __construct(RemoteAddress $remoteAddress)
    {
        $this->remoteAddress = $remoteAddress;
    }

    /**
     * The peer address, or null when there is none, so core counts the request in its unknown bucket.
     *
     * @return string|null
     */
    public function getPeerAddress(): ?string
    {
        $address = $this->remoteAddress->getRemoteAddress();

        return is_string($address) && $address !== '' ? $address : null;
    }
}
