<?php

namespace Sequra\Core\Services;

use SeQura\Core\BusinessLogic\BootstrapComponent;
use SeQura\Core\BusinessLogic\DataAccess\AdvancedSettings\Entities\AdvancedSettings;
use SeQura\Core\BusinessLogic\DataAccess\Affiliate\Entities\AffiliateSettings;
use SeQura\Core\BusinessLogic\DataAccess\BannerSettings\Entities\BannerSettings;
use SeQura\Core\BusinessLogic\DataAccess\ConnectionData\Entities\ConnectionData;
use SeQura\Core\BusinessLogic\DataAccess\CountryConfiguration\Entities\CountryConfiguration;
use SeQura\Core\BusinessLogic\DataAccess\Credentials\Entities\Credentials;
use SeQura\Core\BusinessLogic\DataAccess\Deployments\Entities\Deployment;
use SeQura\Core\BusinessLogic\DataAccess\ExpressCheckout\Entities\ExpressCheckoutSettings;
use SeQura\Core\BusinessLogic\DataAccess\GeneralSettings\Entities\GeneralSettings;
use SeQura\Core\BusinessLogic\DataAccess\OrderSettings\Entities\OrderStatusSettings;
use SeQura\Core\BusinessLogic\DataAccess\PaymentMethod\Entities\PaymentMethod;
use SeQura\Core\BusinessLogic\DataAccess\PromotionalWidgets\Entities\WidgetSettings;
use SeQura\Core\BusinessLogic\DataAccess\SendReport\Entities\SendReport;
use SeQura\Core\BusinessLogic\DataAccess\StatisticalData\Entities\StatisticalData;
use SeQura\Core\BusinessLogic\DataAccess\TransactionLog\Entities\TransactionLog;
use SeQura\Core\BusinessLogic\Domain\Integration\Banner\BannerServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\Category\CategoryServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\Disconnect\DisconnectServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutCartProviderInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutCartUpdaterInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutFlowTokenStorageInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutIntegrationInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutPeerAddressProviderInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutRateLimitCacheInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\ExpressCheckout\ExpressCheckoutSessionIdProviderInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\Log\LogServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\Order\MerchantDataProviderInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\Order\OrderCreationInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\OrderReport\OrderReportServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\Product\ProductServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\PromotionalWidgets\MiniWidgetMessagesProviderInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\PromotionalWidgets\WidgetConfiguratorInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\SellingCountries\SellingCountriesServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\ShopOrderStatuses\ShopOrderStatusesServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\Store\StoreServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\StoreInfo\StoreInfoServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\StoreIntegration\StoreIntegrationServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\TaskExecution\TaskMetadataProviderInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\TaskExecution\RecurringWorkLockInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\TaskExecution\TaskExecutorInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\Version\VersionServiceInterface;
use SeQura\Core\BusinessLogic\Domain\Order\Models\SeQuraOrder;
use SeQura\Core\BusinessLogic\Domain\Order\RepositoryContracts\SeQuraOrderRepositoryInterface;
use SeQura\Core\BusinessLogic\Domain\Order\Service\OrderService;
use SeQura\Core\BusinessLogic\Domain\OrderStatusSettings\RepositoryContracts\OrderStatusSettingsRepositoryInterface;
use SeQura\Core\BusinessLogic\Domain\SendReport\RepositoryContracts\SendReportRepositoryInterface;
use SeQura\Core\BusinessLogic\Domain\StatisticalData\RepositoryContracts\StatisticalDataRepositoryInterface;
use SeQura\Core\BusinessLogic\Domain\TaskExecution\Services\DefaultTaskMetadataProvider;
use SeQura\Core\BusinessLogic\Utility\EncryptorInterface;
use SeQura\Core\BusinessLogic\Webhook\Services\ShopOrderService;
use SeQura\Core\Infrastructure\Configuration\ConfigEntity;
use SeQura\Core\Infrastructure\Configuration\Configuration;
use SeQura\Core\Infrastructure\Logger\Interfaces\ShopLoggerAdapter as ShopLoggerAdapterInterface;
use SeQura\Core\Infrastructure\Logger\Interfaces\DefaultLoggerAdapter as DefaultLoggerAdapterInterface;
use SeQura\Core\Infrastructure\ORM\Exceptions\RepositoryClassException;
use SeQura\Core\Infrastructure\ORM\RepositoryRegistry;
use SeQura\Core\Infrastructure\Serializer\Concrete\JsonSerializer;
use SeQura\Core\Infrastructure\Serializer\Serializer;
use SeQura\Core\Infrastructure\ServiceRegister;
use SeQura\Core\Infrastructure\TaskExecution\Interfaces\AsyncProcessService;
use SeQura\Core\Infrastructure\TaskExecution\Interfaces\TaskRunnerWakeup;
use SeQura\Core\Infrastructure\TaskExecution\Process;
use SeQura\Core\Infrastructure\TaskExecution\QueueItem;
use SeQura\Core\Infrastructure\TaskExecution\TaskEvents\TickEvent;
use SeQura\Core\Infrastructure\Utility\Events\EventBus;
use SeQura\Core\Infrastructure\Utility\TimeProvider;
use Sequra\Core\Repository\BaseRepository;
use Sequra\Core\Repository\QueueItemRepository;
use Sequra\Core\Repository\SeQuraOrderRepository;
use Sequra\Core\Services\BusinessLogic\BannerService;
use Sequra\Core\Services\BusinessLogic\CategoryService;
use Sequra\Core\Services\BusinessLogic\ConfigurationService;
use Sequra\Core\Services\BusinessLogic\DisconnectService;
use Sequra\Core\Services\BusinessLogic\ExpressCheckout\CartProvider as ExpressCheckoutCartProvider;
use Sequra\Core\Services\BusinessLogic\ExpressCheckout\CartUpdater as ExpressCheckoutCartUpdater;
use Sequra\Core\Services\BusinessLogic\ExpressCheckout\FlowTokenStorage as ExpressCheckoutFlowTokenStorage;
use Sequra\Core\Services\BusinessLogic\ExpressCheckout\PeerAddressProvider as ExpressCheckoutPeerAddressProvider;
use Sequra\Core\Services\BusinessLogic\ExpressCheckout\RateLimitCache as ExpressCheckoutRateLimitCache;
use Sequra\Core\Services\BusinessLogic\ExpressCheckout\SessionIdProvider as ExpressCheckoutSessionIdProvider;
use Sequra\Core\Services\BusinessLogic\ExpressCheckoutIntegrationService;
use Sequra\Core\Services\BusinessLogic\LogService;
use Sequra\Core\Services\BusinessLogic\Order\MerchantDataProvider;
use Sequra\Core\Services\BusinessLogic\OrderReportService;
use Sequra\Core\Services\BusinessLogic\OrderServiceFactory;
use Sequra\Core\Services\BusinessLogic\Order\OrderCreationFactory;
use Sequra\Core\Services\BusinessLogic\OrderCleanup\OrderCleanupScheduler;
use Sequra\Core\Model\Api\TrackingSynchronizer;
use Sequra\Core\Model\Api\TrackingSynchronizerFactory;
use Sequra\Core\Services\BusinessLogic\ProductService;
use Sequra\Core\Services\BusinessLogic\PromotionalWidget\MiniWidgetMessagesProvider;
use Sequra\Core\Services\BusinessLogic\PromotionalWidget\WidgetConfigurator;
use Sequra\Core\Services\BusinessLogic\SellingCountriesService;
use Sequra\Core\Services\BusinessLogic\ShopOrderStatusesService;
use Sequra\Core\Services\BusinessLogic\StatisticalDataService;
use Sequra\Core\Services\BusinessLogic\StoreInfoService;
use Sequra\Core\Services\BusinessLogic\StoreIntegrationService;
use Sequra\Core\Services\BusinessLogic\StoreService;
use Sequra\Core\Services\BusinessLogic\TaskExecution\TaskMetadataProvider;
use Sequra\Core\Services\BusinessLogic\TaskExecution\RecurringWorkLock;
use Sequra\Core\Services\BusinessLogic\TaskExecution\JobExecutor;
use Sequra\Core\Services\BusinessLogic\TaskExecution\NoOpAsyncProcessService;
use Sequra\Core\Services\BusinessLogic\TaskExecution\NoOpTaskRunnerWakeup;
use Sequra\Core\Services\BusinessLogic\Utility\Encryptor;
use Sequra\Core\Services\BusinessLogic\VersionService;
use Sequra\Core\Services\BusinessLogic\Webhook\Repositories\OrderStatusMappingRepositoryOverride;
use Sequra\Core\Services\Infrastructure\ShopLoggerAdapter;
use Sequra\Core\Services\Infrastructure\DefaultLoggerAdapter;

class Bootstrap extends BootstrapComponent
{
    /**
     * Class instance.
     *
     * @var static
     */
    protected static Bootstrap $instance;
    /**
     * @var EventBus|null
     */
    private static ?EventBus $eventBusWithHandlers = null;
    /**
     * @var DefaultLoggerAdapter
     */
    private DefaultLoggerAdapter $defaultLoggerAdapter;
    /**
     * @var ShopLoggerAdapter
     */
    private ShopLoggerAdapter $shopLoggerAdapter;
    /**
     * @var ConfigurationService
     */
    private ConfigurationService $configurationService;
    /**
     * @var StoreService
     */
    private StoreService $storeService;
    /**
     * @var StoreIntegrationService
     */
    private StoreIntegrationService $storeIntegrationService;
    /**
     * @var VersionService
     */
    private VersionService $versionService;
    /**
     * @var SellingCountriesService
     */
    private SellingCountriesService $sellingCountriesService;
    /**
     * @var CategoryService
     */
    private CategoryService $categoryService;
    /**
     * @var DisconnectService
     */
    private DisconnectService $disconnectService;
    /**
     * @var OrderReportService
     */
    private OrderReportService $orderReportService;
    /**
     * @var Encryptor
     */
    private Encryptor $encryptor;
    /**
     * @var OrderServiceFactory
     */
    private $orderServiceFactory;
    /**
     * @var WidgetConfigurator
     */
    private WidgetConfigurator $widgetConfigurator;
    /**
     * @var MiniWidgetMessagesProvider
     */
    private MiniWidgetMessagesProvider $miniWidgetMessagesProvider;
    /**
     * @var ProductService
     */
    private ProductService $productService;
    /**
     * @var BannerService
     */
    private BannerService $bannerService;
    /**
     * @var MerchantDataProvider
     */
    private MerchantDataProvider $merchantDataProvider;

    /** @var OrderCreationFactory */
    private $orderCreationFactory;

    /** @var TrackingSynchronizerFactory */
    private $trackingSynchronizerFactory;
    /** @var OrderCleanupScheduler */
    private $orderCleanupScheduler;
    /**
     * @var LogService
     */
    private LogService $logService;
    /**
     * @var StoreInfoService
     */
    private StoreInfoService $storeInfoService;
    /**
     * @var ExpressCheckoutCartProvider
     */
    private ExpressCheckoutCartProvider $expressCheckoutCartProvider;
    /**
     * @var ExpressCheckoutFlowTokenStorage
     */
    private ExpressCheckoutFlowTokenStorage $expressCheckoutFlowTokenStorage;
    /**
     * @var ExpressCheckoutCartUpdater
     */
    private ExpressCheckoutCartUpdater $expressCheckoutCartUpdater;
    /**
     * @var ExpressCheckoutRateLimitCache
     */
    private ExpressCheckoutRateLimitCache $expressCheckoutRateLimitCache;
    /**
     * @var ExpressCheckoutPeerAddressProvider
     */
    private ExpressCheckoutPeerAddressProvider $expressCheckoutPeerAddressProvider;
    /**
     * @var ExpressCheckoutSessionIdProvider
     */
    private ExpressCheckoutSessionIdProvider $expressCheckoutSessionIdProvider;
    /**
     * @var RecurringWorkLock
     */
    private RecurringWorkLock $recurringWorkLock;
    /**
     * @var JobExecutor
     */
    private JobExecutor $jobExecutor;

    /**
     *  Constructor for Bootstrap
     *
     * @param DefaultLoggerAdapter $defaultLoggerAdapter
     * @param ShopLoggerAdapter $shopLoggerAdapter
     * @param ConfigurationService $configurationService
     * @param StoreService $storeService
     * @param StoreIntegrationService $storeIntegrationService
     * @param VersionService $versionService
     * @param SellingCountriesService $sellingCountriesService
     * @param CategoryService $categoryService
     * @param DisconnectService $disconnectService
     * @param OrderReportService $orderReportService
     * @param Encryptor $encryptor
     * @param OrderServiceFactory $orderServiceFactory
     * @param WidgetConfigurator $widgetConfigurator
     * @param MiniWidgetMessagesProvider $miniWidgetMessagesProvider
     * @param ProductService $productService
     * @param BannerService $bannerService
     * @param MerchantDataProvider $merchantDataProvider
     * @param LogService $logService
     * @param StoreInfoService $storeInfoService
     * @param OrderCreationFactory $orderCreationFactory
     * @param TrackingSynchronizerFactory $trackingSynchronizerFactory
     * @param OrderCleanupScheduler $orderCleanupScheduler
     * @param ExpressCheckoutCartProvider $expressCheckoutCartProvider
     * @param ExpressCheckoutFlowTokenStorage $expressCheckoutFlowTokenStorage
     * @param ExpressCheckoutCartUpdater $expressCheckoutCartUpdater
     * @param ExpressCheckoutRateLimitCache $expressCheckoutRateLimitCache
     * @param ExpressCheckoutPeerAddressProvider $expressCheckoutPeerAddressProvider
     * @param ExpressCheckoutSessionIdProvider $expressCheckoutSessionIdProvider
     * @param RecurringWorkLock $recurringWorkLock
     * @param JobExecutor $jobExecutor
     */
    public function __construct(
        DefaultLoggerAdapter $defaultLoggerAdapter,
        ShopLoggerAdapter $shopLoggerAdapter,
        ConfigurationService $configurationService,
        StoreService $storeService,
        StoreIntegrationService $storeIntegrationService,
        VersionService $versionService,
        SellingCountriesService $sellingCountriesService,
        CategoryService $categoryService,
        DisconnectService $disconnectService,
        OrderReportService $orderReportService,
        Encryptor $encryptor,
        OrderServiceFactory $orderServiceFactory,
        WidgetConfigurator $widgetConfigurator,
        MiniWidgetMessagesProvider $miniWidgetMessagesProvider,
        ProductService $productService,
        BannerService $bannerService,
        MerchantDataProvider $merchantDataProvider,
        LogService $logService,
        StoreInfoService $storeInfoService,
        OrderCreationFactory $orderCreationFactory,
        TrackingSynchronizerFactory $trackingSynchronizerFactory,
        OrderCleanupScheduler $orderCleanupScheduler,
        ExpressCheckoutCartProvider $expressCheckoutCartProvider,
        ExpressCheckoutFlowTokenStorage $expressCheckoutFlowTokenStorage,
        ExpressCheckoutCartUpdater $expressCheckoutCartUpdater,
        ExpressCheckoutRateLimitCache $expressCheckoutRateLimitCache,
        ExpressCheckoutPeerAddressProvider $expressCheckoutPeerAddressProvider,
        ExpressCheckoutSessionIdProvider $expressCheckoutSessionIdProvider,
        RecurringWorkLock $recurringWorkLock,
        JobExecutor $jobExecutor
    ) {
        $this->defaultLoggerAdapter = $defaultLoggerAdapter;
        $this->shopLoggerAdapter = $shopLoggerAdapter;
        $this->configurationService = $configurationService;
        $this->storeService = $storeService;
        $this->storeIntegrationService = $storeIntegrationService;
        $this->versionService = $versionService;
        $this->sellingCountriesService = $sellingCountriesService;
        $this->categoryService = $categoryService;
        $this->disconnectService = $disconnectService;
        $this->orderReportService = $orderReportService;
        $this->encryptor = $encryptor;
        $this->orderServiceFactory = $orderServiceFactory;
        $this->widgetConfigurator = $widgetConfigurator;
        $this->miniWidgetMessagesProvider = $miniWidgetMessagesProvider;
        $this->productService = $productService;
        $this->bannerService = $bannerService;
        $this->merchantDataProvider = $merchantDataProvider;
        $this->logService = $logService;
        $this->storeInfoService = $storeInfoService;
        $this->orderCreationFactory = $orderCreationFactory;
        $this->trackingSynchronizerFactory = $trackingSynchronizerFactory;
        $this->orderCleanupScheduler = $orderCleanupScheduler;
        $this->expressCheckoutCartProvider = $expressCheckoutCartProvider;
        $this->expressCheckoutFlowTokenStorage = $expressCheckoutFlowTokenStorage;
        $this->expressCheckoutCartUpdater = $expressCheckoutCartUpdater;
        $this->expressCheckoutRateLimitCache = $expressCheckoutRateLimitCache;
        $this->expressCheckoutPeerAddressProvider = $expressCheckoutPeerAddressProvider;
        $this->expressCheckoutSessionIdProvider = $expressCheckoutSessionIdProvider;
        $this->recurringWorkLock = $recurringWorkLock;
        $this->jobExecutor = $jobExecutor;

        static::$instance = $this;
    }

    /**
     * Initializes instance.
     */
    public function initInstance(): void
    {
        self::init();
    }

    // TODO: Static method cannot be intercepted and its use is discouraged.
    // phpcs:disable Magento2.Functions.StaticFunction.StaticFunction
    /**
     * @inheritDoc
     */
    protected static function initServices(): void
    {
        parent::initServices();

        $instance = static::$instance;

        ServiceRegister::registerService(
            TaskRunnerWakeup::CLASS_NAME,
            static function () {
                return new NoOpTaskRunnerWakeup();
            }
        );

        ServiceRegister::registerService(
            AsyncProcessService::CLASS_NAME,
            static function () {
                return new NoOpAsyncProcessService();
            }
        );

        ServiceRegister::registerService(
            RecurringWorkLockInterface::class,
            static function () {
                return static::$instance->recurringWorkLock;
            }
        );

        ServiceRegister::registerService(
            Configuration::class,
            static function () {
                return static::$instance->configurationService;
            }
        );

        ServiceRegister::registerService(
            ShopLoggerAdapterInterface::CLASS_NAME,
            static function () use ($instance) {
                return $instance->shopLoggerAdapter;
            }
        );

        ServiceRegister::registerService(
            DefaultLoggerAdapterInterface::CLASS_NAME,
            static function () use ($instance) {
                return $instance->defaultLoggerAdapter;
            }
        );

        ServiceRegister::registerService(
            Serializer::class,
            static function () {
                return new JsonSerializer();
            }
        );

        ServiceRegister::registerService(
            EncryptorInterface::class,
            static function () {
                return static::$instance->encryptor;
            }
        );

        ServiceRegister::registerService(
            ShopOrderService::class,
            function () {
                return static::$instance->orderServiceFactory->create([
                    'seQuraOrderRepository' => ServiceRegister::getService(SeQuraOrderRepositoryInterface::class),
                    'sequraOrderService' => ServiceRegister::getService(OrderService::class)
                ]);
            }
        );

        ServiceRegister::registerService(
            DefaultLoggerAdapter::class,
            static function () {
                return static::$instance->defaultLoggerAdapter;
            }
        );

        ServiceRegister::registerService(
            StoreServiceInterface::class,
            static function () {
                return static::$instance->storeService;
            }
        );

        ServiceRegister::registerService(
            StoreIntegrationServiceInterface::class,
            static function () {
                return static::$instance->storeIntegrationService;
            }
        );

        ServiceRegister::registerService(
            ExpressCheckoutIntegrationInterface::class,
            static function () {
                return new ExpressCheckoutIntegrationService();
            }
        );

        ServiceRegister::registerService(
            ExpressCheckoutCartProviderInterface::class,
            static function () {
                return static::$instance->expressCheckoutCartProvider;
            }
        );

        ServiceRegister::registerService(
            ExpressCheckoutFlowTokenStorageInterface::class,
            static function () {
                return static::$instance->expressCheckoutFlowTokenStorage;
            }
        );

        ServiceRegister::registerService(
            ExpressCheckoutCartUpdaterInterface::class,
            static function () {
                return static::$instance->expressCheckoutCartUpdater;
            }
        );

        ServiceRegister::registerService(
            ExpressCheckoutRateLimitCacheInterface::class,
            static function () {
                return static::$instance->expressCheckoutRateLimitCache;
            }
        );

        ServiceRegister::registerService(
            ExpressCheckoutPeerAddressProviderInterface::class,
            static function () {
                return static::$instance->expressCheckoutPeerAddressProvider;
            }
        );

        ServiceRegister::registerService(
            ExpressCheckoutSessionIdProviderInterface::class,
            static function () {
                return static::$instance->expressCheckoutSessionIdProvider;
            }
        );

        ServiceRegister::registerService(
            LogServiceInterface::class,
            static function () {
                return static::$instance->logService;
            }
        );

        ServiceRegister::registerService(
            TaskExecutorInterface::class,
            static function () {
                return static::$instance->jobExecutor;
            }
        );

        ServiceRegister::registerService(
            StoreInfoServiceInterface::class,
            static function () {
                return static::$instance->storeInfoService;
            }
        );

        ServiceRegister::registerService(
            VersionServiceInterface::class,
            static function () {
                return static::$instance->versionService;
            }
        );

        ServiceRegister::registerService(
            SellingCountriesServiceInterface::class,
            static function () {
                return static::$instance->sellingCountriesService;
            }
        );

        ServiceRegister::registerService(
            CategoryServiceInterface::class,
            static function () {
                return static::$instance->categoryService;
            }
        );

        ServiceRegister::registerService(
            DisconnectServiceInterface::class,
            static function () {
                return static::$instance->disconnectService;
            }
        );

        ServiceRegister::registerService(
            OrderReportServiceInterface::class,
            static function () {
                return static::$instance->orderReportService;
            }
        );

        ServiceRegister::registerService(
            MerchantDataProviderInterface::class,
            static function () {
                return static::$instance->merchantDataProvider;
            }
        );

        ServiceRegister::registerService(
            OrderCreationInterface::class,
            static function () {
                return static::$instance->orderCreationFactory->create();
            }
        );

        ServiceRegister::registerService(
            TrackingSynchronizer::class,
            static function () {
                return static::$instance->trackingSynchronizerFactory->create();
            }
        );

        ServiceRegister::registerService(
            TaskMetadataProviderInterface::class,
            static function () {
                return new TaskMetadataProvider(new DefaultTaskMetadataProvider());
            }
        );

        ServiceRegister::registerService(
            \SeQura\Core\BusinessLogic\Domain\StatisticalData\Services\StatisticalDataService::class,
            static function () {
                return new StatisticalDataService(
                    ServiceRegister::getService(StatisticalDataRepositoryInterface::class),
                    ServiceRegister::getService(SendReportRepositoryInterface::class),
                    ServiceRegister::getService(TimeProvider::class)
                );
            }
        );

        ServiceRegister::registerService(
            ShopOrderStatusesServiceInterface::class,
            static function () {
                return new ShopOrderStatusesService();
            }
        );

        ServiceRegister::registerService(
            WidgetConfiguratorInterface::class,
            static function () {
                return static::$instance->widgetConfigurator;
            }
        );

        ServiceRegister::registerService(
            MiniWidgetMessagesProviderInterface::class,
            static function () {
                return static::$instance->miniWidgetMessagesProvider;
            }
        );

        ServiceRegister::registerService(
            ProductServiceInterface::class,
            static function () {
                return static::$instance->productService;
            }
        );

        ServiceRegister::registerService(
            BannerServiceInterface::class,
            static function () {
                return static::$instance->bannerService;
            }
        );
    }

    /**
     * @inheritDoc
     *
     * @throws RepositoryClassException
     */
    protected static function initRepositories(): void
    {
        parent::initRepositories();

        RepositoryRegistry::registerRepository(ConfigEntity::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(QueueItem::class, QueueItemRepository::class);
        RepositoryRegistry::registerRepository(Process::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(ConnectionData::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(OrderStatusSettings::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(StatisticalData::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(CountryConfiguration::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(GeneralSettings::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(SeQuraOrder::class, SeQuraOrderRepository::class);
        RepositoryRegistry::registerRepository(WidgetSettings::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(BannerSettings::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(SendReport::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(StatisticalData::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(TransactionLog::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(PaymentMethod::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(Credentials::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(Deployment::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(AdvancedSettings::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(AffiliateSettings::class, BaseRepository::class);
        RepositoryRegistry::registerRepository(ExpressCheckoutSettings::class, BaseRepository::class);

        ServiceRegister::registerService(
            OrderStatusSettingsRepositoryInterface::class,
            static function () {
                return new OrderStatusMappingRepositoryOverride();
            }
        );
    }

    /**
     * @inheritDoc
     */
    protected static function initEvents(): void
    {
        /** @var EventBus $eventBus */
        $eventBus = ServiceRegister::getService(EventBus::CLASS_NAME);
        if (self::$eventBusWithHandlers === $eventBus) {
            return;
        }
        self::$eventBusWithHandlers = $eventBus;

        parent::initEvents();

        $eventBus->when(
            TickEvent::class,
            static function () {
                static::$instance->orderCleanupScheduler->ensureScheduled();
            }
        );
    }
    // phpcs:enable Magento2.Functions.StaticFunction.StaticFunction
}
