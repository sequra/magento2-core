<?php

namespace Sequra\Core\Services\BusinessLogic\ExpressCheckout;

use Exception;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Configuration\Item\ItemResolverInterface;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Quote\Model\Cart\ShippingMethodConverter;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Theme\ViewModel\Block\Html\Header\LogoPathResolver;
use SeQura\Core\BusinessLogic\Domain\ExpressCheckout\Models\CartAddress;
use SeQura\Core\BusinessLogic\Domain\ExpressCheckout\Models\CartSummary;
use SeQura\Core\BusinessLogic\Domain\ExpressCheckout\Models\RegionOption;
use SeQura\Core\BusinessLogic\Domain\ExpressCheckout\Models\ShippingMethodOption;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutCartProviderInterface;
use SeQura\Core\BusinessLogic\Domain\Order\Builders\CreateOrderRequestBuilder;
use Sequra\Core\Model\Api\Builders\CreateOrderRequestBuilderFactory;
use Sequra\Core\Model\QuoteEmailResolver;
use Sequra\Core\Services\BusinessLogic\Utility\TransformEntityService;
use UnexpectedValueException;

/**
 * Class CartProvider
 *
 * Hands integration-core the Express Checkout cart: the create-order request builder it solicits
 * with, and the summary of the quote the SeQura Cart Summary page renders.
 */
class CartProvider implements ExpressCheckoutCartProviderInterface
{
    /**
     * @var CartLoader
     */
    private CartLoader $cartLoader;
    /**
     * @var CreateOrderRequestBuilderFactory
     */
    private $createOrderRequestBuilderFactory;
    /**
     * @var QuoteEmailResolver
     */
    private QuoteEmailResolver $emailResolver;
    /**
     * @var ShippingMethodConverter
     */
    private ShippingMethodConverter $shippingMethodConverter;
    /**
     * @var DirectoryHelper
     */
    private DirectoryHelper $directoryHelper;
    /**
     * @var LogoPathResolver
     */
    private LogoPathResolver $logoPathResolver;
    /**
     * @var ImageHelper
     */
    private ImageHelper $imageHelper;
    /**
     * @var ItemResolverInterface
     */
    private ItemResolverInterface $itemResolver;

    /**
     * CartProvider constructor.
     *
     * @param CartLoader $cartLoader
     * @param CreateOrderRequestBuilderFactory $createOrderRequestBuilderFactory
     * @param QuoteEmailResolver $emailResolver
     * @param ShippingMethodConverter $shippingMethodConverter
     * @param DirectoryHelper $directoryHelper
     * @param LogoPathResolver $logoPathResolver
     * @param ImageHelper $imageHelper
     * @param ItemResolverInterface $itemResolver
     */
    public function __construct(
        CartLoader $cartLoader,
        CreateOrderRequestBuilderFactory $createOrderRequestBuilderFactory,
        QuoteEmailResolver $emailResolver,
        ShippingMethodConverter $shippingMethodConverter,
        DirectoryHelper $directoryHelper,
        LogoPathResolver $logoPathResolver,
        ImageHelper $imageHelper,
        ItemResolverInterface $itemResolver
    ) {
        $this->cartLoader = $cartLoader;
        $this->createOrderRequestBuilderFactory = $createOrderRequestBuilderFactory;
        $this->emailResolver = $emailResolver;
        $this->shippingMethodConverter = $shippingMethodConverter;
        $this->directoryHelper = $directoryHelper;
        $this->logoPathResolver = $logoPathResolver;
        $this->imageHelper = $imageHelper;
        $this->itemResolver = $itemResolver;
    }

    /**
     * Summarises the quote for the SeQura Cart Summary page.
     *
     * The store name and the logo come from the quote's own store, whatever store the request
     * runs in.
     *
     * @param string $cartId Quote id.
     *
     * @return CartSummary
     *
     * @throws NoSuchEntityException When no quote has that id.
     */
    public function getCartSummary(string $cartId): CartSummary
    {
        $quote = $this->cartLoader->load($cartId);
        $shippingAddress = $quote->getShippingAddress();
        $appliedMethod = (string)$shippingAddress->getShippingMethod();

        return new CartSummary(
            $this->emailResolver->resolve($quote),
            $this->shippingAddress($shippingAddress),
            $this->shippingMethods($quote),
            $appliedMethod === '' ? null : $appliedMethod,
            $this->shippingCostWithTax($shippingAddress),
            $this->totalWithTax($quote),
            $this->regionOptions((string)$shippingAddress->getCountryId()),
            (string)$quote->getStore()->getFrontendName(),
            $this->storeLogoUrl($quote),
            $this->itemImages($quote)
        );
    }

    /**
     * Builds the create-order request of the quote, in the quote's own store.
     *
     * @param string $cartId Quote id.
     *
     * @return CreateOrderRequestBuilder
     *
     * @throws NoSuchEntityException When no quote has that id.
     */
    public function getCreateOrderRequestBuilder(string $cartId): CreateOrderRequestBuilder
    {
        $quote = $this->cartLoader->load($cartId);

        $builder = $this->createOrderRequestBuilderFactory->create([
            'cartId' => $cartId,
            'storeId' => (string)$quote->getStore()->getId(),
        ]);
        if (!$builder instanceof CreateOrderRequestBuilder) {
            throw new UnexpectedValueException('The create-order request builder factory built no builder.');
        }

        return $builder;
    }

    /**
     * The quote's grand total in cents, tax included.
     *
     * The exact expression the create-order request sends as `order_total_with_tax`, in the quote
     * currency, so the figure the shopper confirms is the figure SeQura was asked to fund.
     *
     * @param Quote $quote
     *
     * @return int
     */
    private function totalWithTax(Quote $quote): int
    {
        return TransformEntityService::transformPrice((float)$quote->getGrandTotal());
    }

    /**
     * The shipping cost the quote applied, in cents and tax included, or null with no rate applied.
     *
     * The address's own `shipping_incl_tax`, which is what the grand total contains, rather than the
     * carrier's quoted rate. Null rather than 0: the Cart Summary renders 0 as free shipping.
     *
     * @param Address $shippingAddress
     *
     * @return int|null
     */
    private function shippingCostWithTax(Address $shippingAddress): ?int
    {
        if ((string)$shippingAddress->getShippingMethod() === '') {
            return null;
        }

        return TransformEntityService::transformPrice((float)$shippingAddress->getShippingInclTax());
    }

    /**
     * The regions the delivery country requires a pick from, or none when it requires none.
     *
     * Magento refuses placeOrder() without a region id for every country in
     * `general/region/state_required`, and only accepts its own `directory_country_region` rows,
     * so the shopper picks one of these and the form carries Magento's region id back untouched.
     *
     * @param string $countryId ISO2 delivery country, possibly empty on an addressless quote.
     *
     * @return RegionOption[]
     */
    private function regionOptions(string $countryId): array
    {
        if ($countryId === '' || !$this->directoryHelper->isRegionRequired($countryId)) {
            return [];
        }

        $rows = $this->directoryHelper->getRegionData()[$countryId] ?? null;
        if (!is_array($rows)) {
            return [];
        }

        $options = [];
        foreach ($rows as $regionId => $row) {
            $name = is_array($row) && isset($row['name']) && is_scalar($row['name']) ? (string)$row['name'] : '';
            if ($name === '') {
                continue;
            }

            $options[] = new RegionOption((string)$regionId, $name);
        }

        return $options;
    }

    /**
     * Absolute URL of the store's configured header logo, or null when there is none.
     *
     * Resolved the way Magento's own header logo block does it, joined to the quote store's media
     * base URL. Unlike the block this does not check the file is there.
     *
     * @param Quote $quote
     *
     * @return string|null
     */
    private function storeLogoUrl(Quote $quote): ?string
    {
        $path = (string)$this->logoPathResolver->getPath();
        // With no logo configured the resolver returns the bare upload directory.
        if ($path === '' || substr($path, -1) === '/') {
            return null;
        }

        $baseUrl = (string)$quote->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);

        return rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
    }

    /**
     * The quote's available shipping rates, in the order Magento collected them.
     *
     * Each rate goes through Magento's own ShippingMethodConverter, as the regular checkout's does,
     * so the price is taxed and converted into the quote currency. The carrier is the name and the
     * method title the description; a carrier with no title is named by its rate code.
     *
     * @param Quote $quote
     *
     * @return ShippingMethodOption[]
     */
    private function shippingMethods(Quote $quote): array
    {
        $quoteCurrencyCode = (string)$quote->getQuoteCurrencyCode();

        $methods = [];
        foreach ($quote->getShippingAddress()->getAllShippingRates() as $rate) {
            $converted = $this->shippingMethodConverter->modelToDataObject($rate, $quoteCurrencyCode);
            if (!$converted->getAvailable()) {
                continue;
            }

            $reference = (string)$rate->getCode();
            $methods[] = new ShippingMethodOption(
                $reference,
                (string)($converted->getCarrierTitle() ?: $reference),
                TransformEntityService::transformPrice((float)$converted->getPriceInclTax()),
                (string)$converted->getMethodTitle()
            );
        }

        return $methods;
    }

    /**
     * The address's Magento region id as a string, or '' when it has none.
     *
     * @param Address $address
     *
     * @return string
     */
    private function regionIdOf(Address $address): string
    {
        $regionId = $address->getRegionId();

        return is_scalar($regionId) && (int)$regionId > 0 ? (string)$regionId : '';
    }

    /**
     * The quote items' thumbnails keyed by SKU, the reference the SeQura order items carry.
     *
     * @param Quote $quote
     *
     * @return array<string, string>
     */
    private function itemImages(Quote $quote): array
    {
        $images = [];
        foreach ($quote->getAllVisibleItems() as $item) {
            $sku = (string)$item->getSku();
            // Two visible lines can share a SKU; the form pairs image and item by SKU, so the first wins.
            if ($sku === '' || isset($images[$sku])) {
                continue;
            }

            try {
                // Parent or child the way Magento's own cart thumbnails pick it.
                $product = $this->itemResolver->getFinalProduct($item);
                if (!$product instanceof Product) {
                    continue;
                }

                $url = $this->imageHelper->init($product, 'cart_page_product_thumbnail')->getUrl();
            } catch (Exception $e) {
                continue;
            }

            if ($url !== '') {
                $images[$sku] = $url;
            }
        }

        return $images;
    }

    /**
     * Splits a stored street into the two lines the Cart Summary address sheet shows.
     *
     * The inverse of the join QuoteShippingResolver::applyAddress performs: the first line is line
     * 1 and everything after it is line 2, so a saved address survives being read back and saved.
     *
     * @param string[]|string|null $street Street as the quote address stores it.
     *
     * @return array{0: string, 1: string}
     */
    private function splitStreet($street): array
    {
        if (!is_array($street)) {
            return [trim((string)$street), ''];
        }

        $lines = array_values(array_filter(array_map(
            static function ($line): string {
                return trim((string)$line);
            },
            $street
        ), static function (string $line): bool {
            return $line !== '';
        }));

        return [
            $lines[0] ?? '',
            implode(', ', array_slice($lines, 1)),
        ];
    }

    /**
     * Maps the quote's shipping address to the Cart Summary address.
     *
     * The region id is echoed back so the province selector reopens on the shopper's pick.
     *
     * @param Address $address
     *
     * @return CartAddress
     */
    private function shippingAddress(Address $address): CartAddress
    {
        $lines = $this->splitStreet($address->getStreet());
        $addressId = $address->getId();

        return new CartAddress(
            is_scalar($addressId) ? (string)$addressId : '',
            trim((string)$address->getName()),
            (string)$address->getFirstname(),
            (string)$address->getLastname(),
            $lines[0],
            $lines[1],
            (string)$address->getPostcode(),
            (string)$address->getCity(),
            (string)$address->getCountryId(),
            $this->regionIdOf($address),
            (string)$address->getTelephone()
        );
    }
}
