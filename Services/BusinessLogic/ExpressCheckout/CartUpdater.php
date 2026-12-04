<?php

namespace Sequra\Core\Services\BusinessLogic\ExpressCheckout;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use SeQura\Core\BusinessLogic\Domain\ExpressCheckout\Exceptions\InvalidShippingMethodReferenceException;
use SeQura\Core\BusinessLogic\Domain\ExpressCheckout\Models\CartAddressChange;
use SeQura\Core\BusinessLogic\Domain\ExpressCheckout\Models\CartChange;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutCartUpdaterInterface;
use Sequra\Core\Model\ExpressCheckout\QuoteShippingResolver;

/**
 * Class CartUpdater
 *
 * Applies the shopper's Cart Summary changes to the Express Checkout quote integration-core names.
 */
class CartUpdater implements ExpressCheckoutCartUpdaterInterface
{
    /**
     * @var CartLoader
     */
    private CartLoader $cartLoader;
    /**
     * @var QuoteShippingResolver
     */
    private QuoteShippingResolver $shippingResolver;

    /**
     * CartUpdater constructor.
     *
     * @param CartLoader $cartLoader
     * @param QuoteShippingResolver $shippingResolver
     */
    public function __construct(CartLoader $cartLoader, QuoteShippingResolver $shippingResolver)
    {
        $this->cartLoader = $cartLoader;
        $this->shippingResolver = $shippingResolver;
    }

    /**
     * Whether the quote still exists and has not become a shop order.
     *
     * A reserved order id is the signal, set the moment a quote goes through placeOrder. The active
     * flag is not: express drafts are left inactive between solicits on purpose.
     *
     * @param string $cartId Quote id.
     *
     * @return bool
     */
    public function isCartOpen(string $cartId): bool
    {
        try {
            $quote = $this->cartLoader->load($cartId);
        } catch (NoSuchEntityException $e) {
            return false;
        }

        return (string)$quote->getReservedOrderId() === '';
    }

    /**
     * Writes the change on the quote, then re-collects its rates and saves it.
     *
     * @param string $cartId Quote id.
     * @param CartChange $change
     *
     * @return bool False when the changed address is one Magento would refuse, or has no usable rate.
     *
     * @throws InvalidShippingMethodReferenceException When the quote does not offer the reference.
     * @throws NoSuchEntityException When no quote has that id.
     * @throws LocalizedException When the quote cannot be saved.
     */
    public function applyCartChange(string $cartId, CartChange $change): bool
    {
        $quote = $this->cartLoader->load($cartId);

        $applied = [];
        $address = $change->getAddress();
        if ($address !== null) {
            $applied['address'] = $this->addressFields($address);
        }

        if ($change->getShippingMethodReference() !== null) {
            $applied['shippingMethodReference'] = $change->getShippingMethodReference();
        }

        if ($change->getEmail() !== null) {
            $applied['email'] = $change->getEmail();
        }

        return $this->shippingResolver->applyChange($quote, $applied);
    }

    /**
     * The address fields QuoteShippingResolver::applyChange reads, the optional ones only when given.
     *
     * @param CartAddressChange $address
     *
     * @return array<string, string>
     */
    private function addressFields(CartAddressChange $address): array
    {
        $fields = [
            'givenName' => $address->getGivenName(),
            'surnames' => $address->getSurnames(),
            'addressLine1' => $address->getAddressLine1(),
            'postalCode' => $address->getPostalCode(),
            'city' => $address->getCity(),
            'mobilePhone' => $address->getMobilePhone(),
        ];

        if ($address->getAddressLine2() !== null) {
            $fields['addressLine2'] = $address->getAddressLine2();
        }

        if ($address->getCountryCode() !== null) {
            $fields['countryCode'] = $address->getCountryCode();
        }

        if ($address->getRegionId() !== null) {
            $fields['regionId'] = $address->getRegionId();
        }

        return $fields;
    }
}
