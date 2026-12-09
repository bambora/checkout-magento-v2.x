<?php
namespace Bambora\Online\Test\Unit\Controller\Checkout;

use Bambora\Online\Controller\AbstractActionController;
use Bambora\Online\Controller\Checkout\Accept;
use Bambora\Online\Helper\BamboraConstants;
use Bambora\Online\Helper\Data;
use Bambora\Online\Model\Method\Checkout\Payment as CheckoutPayment;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The accept URL must only mark the visitor's own order as accepted, and never put an order in the session
 */
#[AllowMockObjectsWithoutExpectations]
class AcceptTest extends TestCase
{
    private const MD5_KEY = 'secret';
    private const SUCCESS_PATH = 'checkout/onepage/success';
    private const HOME_PATH = '';
    private const CONFIRMED = 'Thank you. Your payment for order 000000099 has been received.';
    private const PROCESSING = 'Thank you. Your payment is being processed.';

    /**
     * @var Accept|MockObject
     */
    private $accept;

    /**
     * @var \Magento\Checkout\Model\Session
     */
    private $session;

    /**
     * The GET parameters of the request
     *
     * @var array
     */
    private $query = [];

    /**
     * The orders found by increment id
     *
     * @var Order[]
     */
    private $orders = [];

    /**
     * The orders as saved in the database, by entity id
     *
     * @var Order[]
     */
    private $database = [];

    /**
     * The increment ids of the payments that were saved
     *
     * @var string[]
     */
    private $saved = [];

    /**
     * The increment id of the order of each payment, by object id
     *
     * @var string[]
     */
    private $paymentOwners = [];

    /**
     * The accepted flags that were set, by increment id
     *
     * @var array
     */
    private $accepted = [];

    /**
     * @var string[]
     */
    private $lookups = [];

    /**
     * @var array
     */
    private $locks = [];

    /**
     * @var bool
     */
    private $lockResult = true;

    /**
     * @var string|null
     */
    private $redirectPath;

    /**
     * The Merchant API: 'valid' returns the transactions below, 'invalid' returns them for another order,
     * 'down' returns null (as Merchant::getTransaction() does when the API can not be reached) and 'throw' throws
     *
     * @var string
     */
    private $api = 'invalid';

    /**
     * The transactions in Worldline: txnid => [orderid, authorized amount, currency, status (default approved)]
     *
     * @var array
     */
    private $transactions = [
        '1234567' => ['000000099', 3900, 'DKK'],
        '7654321' => ['000000099', 3900, 'DKK'],
    ];

    /**
     * The transaction ids fetched from the Merchant API, by call
     *
     * @var string[]
     */
    private $apiCalls = [];

    /**
     * The messages shown to the visitor
     *
     * @var string[]
     */
    private $messages = [];

    /**
     * @var \Bambora\Online\Logger\BamboraLogger|MockObject
     */
    private $logger;

    /**
     * The cache entries: id => [data, lifetime]
     *
     * @var array
     */
    private $cache = [];

    protected function setUp(): void
    {
        $this->cache = [];
        $this->accept = $this->getMockBuilder(Accept::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'getQueryParams',
                '_getOrderByIncrementId',
                'lockOrder',
                'tryLockOrder',
                'unlockOrder',
                'loadFreshOrder',
            ])
            ->getMock();
        $this->accept->method('getQueryParams')->willReturnCallback(function () {
            return $this->query;
        });
        $this->accept->method('_getOrderByIncrementId')->willReturnCallback(function ($incrementId) {
            $this->lookups[] = $incrementId;
            return $this->orders[$incrementId] ?? $this->createOrder(null, '');
        });
        $this->accept->method('loadFreshOrder')->willReturnCallback(function ($id) {
            return $this->loadOrder($id);
        });
        $this->accept->method('tryLockOrder')->willReturnCallback(function (...$args) {
            $this->locks[] = $args;
            return $this->lockResult;
        });

        $helper = $this->getMockBuilder(Data::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getMd5Key', 'generateCheckoutApiKey', 'getCheckoutModel', 'validateCheckoutApiResult'])
            ->getMock();
        $helper->method('getMd5Key')->willReturn(self::MD5_KEY);
        $helper->method('generateCheckoutApiKey')->willReturn('api-key');
        $helper->method('getCheckoutModel')->willReturn($this->createMerchantApi());
        // As the real method: a response must have meta->result = true
        $helper->method('validateCheckoutApiResult')->willReturnCallback(function ($response) {
            return isset($response->meta) && $response->meta->result;
        });

        $paymentRepository = $this->createMock(\Magento\Sales\Api\OrderPaymentRepositoryInterface::class);
        $paymentRepository->method('save')->willReturnCallback(function ($payment) use (&$paymentRepository) {
            $this->saved[] = $this->paymentOwners[spl_object_id($payment)];
            return $payment;
        });

        $redirect = $this->getMockBuilder(\Magento\Framework\Controller\Result\Redirect::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setPath'])
            ->getMock();
        $redirect->method('setPath')->willReturnCallback(function ($path) use (&$redirect) {
            $this->redirectPath = $path;
            return $redirect;
        });
        $redirectFactory = $this->getMockBuilder(\Magento\Framework\Controller\Result\RedirectFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $redirectFactory->method('create')->willReturn($redirect);

        $messageManager = $this->createMock(\Magento\Framework\Message\ManagerInterface::class);
        foreach (['addSuccessMessage', 'addNoticeMessage', 'addErrorMessage', 'addWarningMessage'] as $method) {
            $messageManager->method($method)->willReturnCallback(function ($message) use (&$messageManager) {
                $this->messages[] = (string)$message;
                return $messageManager;
            });
        }
        $this->logger = $this->createMock(\Bambora\Online\Logger\BamboraLogger::class);

        $store = $this->createMock(\Magento\Store\Api\Data\StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(\Magento\Store\Model\StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $this->setSession(null);
        $this->setProperty('_bamboraHelper', $helper);
        $this->setProperty('_paymentRepository', $paymentRepository);
        $this->setProperty('_storeManager', $storeManager);
        $cache = $this->createMock(\Magento\Framework\App\CacheInterface::class);
        $cache->method('load')->willReturnCallback(function ($id) {
            return $this->cache[$id][0] ?? false;
        });
        $cache->method('save')->willReturnCallback(function ($data, $id, $tags = [], $lifetime = null) {
            $this->cache[$id] = [$data, $lifetime];
            return true;
        });

        $this->setProperty('_bamboraLogger', $this->logger);
        $this->setProperty('_cache', $cache);
        $this->setProperty('messageManager', $messageManager);
        $this->setProperty('resultRedirectFactory', $redirectFactory);

        $this->addOrder($this->createOrder(12, '000000012'));
        $this->addOrder($this->createOrder(99, '000000099'));
    }

    public function testUnsignedUrlDoesNotUseTheOrder(): void
    {
        $this->execute(['orderid' => '000000012']);

        $this->assertOrderNotUsed();
    }

    public function testOrderIdAfterTheHashIsNotUsed(): void
    {
        $this->execute($this->renamedOrderId() + ['orderid' => '000000012']);

        $this->assertOrderNotUsed();
    }

    public function testOrderIdBeforeTheSignedParametersIsNotUsed(): void
    {
        $signed = $this->renamedOrderId();
        unset($signed['ui'], $signed['language'], $signed['hash']);
        $signed['hash'] = hash('md5', implode('', $signed) . self::MD5_KEY);

        $this->execute(['orderid' => '000000012'] + $signed);

        $this->assertOrderNotUsed();
    }

    public function testGenuineUrlOpenedByAnotherVisitorDoesNotWriteToTheSession(): void
    {
        $this->execute($this->ownParams());

        $this->assertSame([], $this->session->written);
    }

    public function testOwnOrderIsAccepted(): void
    {
        $this->setSession(99);

        $this->execute(['orderid' => '000000099']);

        $this->assertSame(['000000099' => true], $this->accepted);
        $this->assertSame(['000000099'], $this->saved);
        $this->assertSame([], $this->session->written);
        $this->assertSame(self::SUCCESS_PATH, $this->redirectPath);
    }

    public function testOwnOrderWithOtherPaymentMethodIsNotAccepted(): void
    {
        $this->setSession(99);
        $this->addOrder($this->createOrder(99, '000000099', 'checkmo'));

        $this->execute(['orderid' => '000000099']);

        $this->assertSame([], $this->saved);
    }

    public function testOrderWithTheSameIncrementIdInAnotherStoreIsNotAccepted(): void
    {
        $this->setSession(99);
        $this->orders['000000099'] = $this->createOrder(12, '000000099');

        $this->execute(['orderid' => '000000099']);

        $this->assertSame([], $this->saved);
    }

    public function testOrderIdMustBeAString(): void
    {
        $this->setSession(99);

        $this->execute(['orderid' => ['000000099']]);

        $this->assertSame([], $this->lookups);
        $this->assertSame([], $this->saved);
    }

    public function testPaymentSavedByTheCallbackIsNotOverwritten(): void
    {
        $this->setSession(99);
        $this->orders['000000099'] = $this->createOrder(99, '000000099');
        $this->database[99] = $this->createOrder(99, '000000099', CheckoutPayment::METHOD_CODE, '1234567');

        $this->execute(['orderid' => '000000099']);

        $this->assertSame([], $this->saved);
    }

    public function testAcceptDoesNotWaitForTheCallback(): void
    {
        $this->setSession(99);
        $this->lockResult = false;

        $this->execute(['orderid' => '000000099']);

        $this->assertSame([['000000099']], $this->locks);
        $this->assertSame([], $this->saved);
        $this->assertSame(self::SUCCESS_PATH, $this->redirectPath);
    }

    /**
     * Classes that extend the controllers can override lockOrder($incrementId), so its signature must not change
     */
    public function testLockOrderKeepsItsSignature(): void
    {
        $method = new \ReflectionMethod(AbstractActionController::class, 'lockOrder');

        $this->assertSame(1, $method->getNumberOfParameters());
    }

    public function testVerifiedReturnInAnotherBrowserConfirmsThePayment(): void
    {
        $this->api = 'valid';

        $this->execute($this->ownParams());

        $this->assertSame(['000000099' => true], $this->accepted);
        $this->assertSame(['000000099'], $this->saved);
        $this->assertSame([], $this->session->written);
        $this->assertSame([self::CONFIRMED], $this->messages);
        $this->assertSame(self::HOME_PATH, $this->redirectPath);
    }

    public function testHashOverTheParametersFromTxnidIsValid(): void
    {
        $this->api = 'valid';
        $signed = ['txnid' => '1234567', 'orderid' => '000000099', 'amount' => '3900', 'currency' => 'DKK'];
        $signed['hash'] = hash('md5', implode('', $signed) . self::MD5_KEY);

        $this->execute(['___store' => 'default'] + $signed);

        $this->assertSame(['1234567'], $this->apiCalls);
        $this->assertSame(['000000099'], $this->saved);
        $this->assertSame([], $this->session->written);
        $this->assertSame([self::CONFIRMED], $this->messages);
        $this->assertSame(self::HOME_PATH, $this->redirectPath);
    }

    public function testTransactionMismatchDoesNotAcceptTheOrder(): void
    {
        $this->api = 'invalid';

        $this->execute($this->ownParams());

        $this->assertSame([], $this->saved);
        $this->assertSame([], $this->session->written);
        $this->assertSame([self::PROCESSING], $this->messages);
        $this->assertSame(self::HOME_PATH, $this->redirectPath);
    }

    public function testApiExceptionDoesNotFailThePage(): void
    {
        $this->api = 'throw';
        $this->logger->expects($this->atLeastOnce())
            ->method('addCheckoutError')
            ->with('000000099', $this->stringContains('The Merchant API is not available'));

        $this->execute($this->ownParams());

        $this->assertSame([], $this->saved);
        $this->assertSame([self::PROCESSING], $this->messages);
        $this->assertSame(self::HOME_PATH, $this->redirectPath);
    }

    public function testConfirmedOrderAlreadyCompletedByTheCallback(): void
    {
        $this->api = 'valid';
        $this->database[99] = $this->createOrder(99, '000000099', CheckoutPayment::METHOD_CODE, '1234567');

        $this->execute($this->ownParams());

        $this->assertSame([], $this->saved);
        $this->assertSame([self::CONFIRMED], $this->messages);
    }

    public function testRenamedOrderIdIsNotSentToTheApi(): void
    {
        $this->api = 'valid';
        $before = $this->renamedOrderId();
        unset($before['ui'], $before['language'], $before['hash']);
        $before['hash'] = hash('md5', implode('', $before) . self::MD5_KEY);
        $queries = [$this->renamedOrderId() + ['orderid' => '000000012'], ['orderid' => '000000012'] + $before];

        foreach ($queries as $query) {
            $this->execute($query);
            $this->assertNothing();
        }
    }

    public function testWrongHashShowsNoMessage(): void
    {
        $this->api = 'valid';
        $params = $this->ownParams();
        $params['hash'] = str_repeat('0', 32);

        $this->execute($params);

        $this->assertNothing();
    }

    public function testRepeatedReturnUsesTheCachedConfirmation(): void
    {
        $this->api = 'valid';

        $this->execute($this->ownParams());
        $this->execute($this->ownParams());

        $this->assertCount(1, $this->apiCalls, 'The Merchant API is only called for the first return');
        $this->assertSame([self::CONFIRMED, self::CONFIRMED], $this->messages);
        $this->assertSame([600], array_column($this->cache, 1), 'The answer is kept for 10 minutes');
    }

    public function testRepeatedMismatchUsesTheCachedAnswer(): void
    {
        $this->api = 'invalid';

        $this->execute($this->ownParams());
        $this->execute($this->ownParams());

        $this->assertCount(1, $this->apiCalls);
        $this->assertSame([self::PROCESSING, self::PROCESSING], $this->messages);
        $this->assertSame([], $this->saved);
    }

    public function testApiErrorIsNotCached(): void
    {
        $this->api = 'throw';
        $this->execute($this->ownParams());
        $this->api = 'valid';
        $this->execute($this->ownParams());

        $this->assertCount(2, $this->apiCalls, 'The customer is checked again after an API error');
        $this->assertSame([self::PROCESSING, self::CONFIRMED], $this->messages);
    }

    public function testApiOutageIsNotCached(): void
    {
        // Merchant::getTransaction() returns null, and does not throw, when the API can not be reached
        $this->api = 'down';
        $this->execute($this->ownParams());
        $this->api = 'valid';
        $this->execute($this->ownParams());

        $this->assertCount(2, $this->apiCalls, 'The customer is checked again after an outage');
        $this->assertSame([self::PROCESSING, self::CONFIRMED], $this->messages);
    }

    /**
     * The hash covers the values joined together, so the boundaries between them can be moved.
     * Only the Merchant API (txnid => orderid, amount, currency) stops another order from being used.
     */
    public function testValuesSplitDifferentlyAreStoppedByTheApi(): void
    {
        $this->api = 'valid';
        // The attacker's own transaction id ends with the victim's order id
        $this->transactions['7000000012'] = ['000000099', 3900, 'DKK'];
        $own = ['txnid' => '7000000012', 'orderid' => '000000099', 'amount' => '3900', 'currency' => 'DKK'];
        $own['hash'] = hash('md5', implode('', $own) . self::MD5_KEY);
        $split = ['txnid' => '7', 'orderid' => '000000012', 'amount' => '0000000993900', 'currency' => 'DKK',
            'hash' => $own['hash']];

        $this->execute($own);
        $this->execute($split);

        $this->assertSame(['000000099'], $this->saved, 'Only the attacker\'s own order is accepted');
        $this->assertSame([self::CONFIRMED, self::PROCESSING], $this->messages);
    }

    /**
     * An empty parameter is not part of the hash, and json_encode() fails on a name that is not UTF-8.
     * The cached answer for one order must never be used for another order.
     */
    public function testCachedConfirmationIsNotUsedForAnotherOrder(): void
    {
        $this->api = 'valid';
        $this->transactions['7000000012'] = ['000000099', 3900, 'DKK'];
        $own = ['txnid' => '7000000012', "\xFF" => '', 'orderid' => '000000099', 'amount' => '3900',
            'currency' => 'DKK'];
        $own['hash'] = hash('md5', implode('', $own) . self::MD5_KEY);
        $split = ['txnid' => '7', "\xFF" => '', 'orderid' => '000000012', 'amount' => '0000000993900',
            'currency' => 'DKK', 'hash' => $own['hash']];

        $this->execute($own);
        $this->execute($split);

        $this->assertSame(['7000000012', '7'], $this->apiCalls, 'The other order is checked with the API');
        $this->assertSame(['000000099'], $this->saved);
        $this->assertSame([self::CONFIRMED, self::PROCESSING], $this->messages);
    }

    public function testExtraEmptyParametersUseTheCachedAnswer(): void
    {
        $this->api = 'valid';
        $params = $this->ownParams();
        $hash = $params['hash'];
        unset($params['hash']);

        $this->execute($params + ['hash' => $hash]);
        $this->execute($params + ['a' => '', 'hash' => $hash]);
        $this->execute($params + ['b' => '', 'hash' => $hash]);

        $this->assertCount(1, $this->apiCalls, 'Parameters the API check does not use do not change the cache key');
    }

    public function testTryLockOrderDoesNotWait(): void
    {
        $accept = $this->getMockBuilder(Accept::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $lockManager = $this->createMock(\Magento\Framework\Lock\LockManagerInterface::class);
        $lockManager->expects($this->once())
            ->method('lock')
            ->with('bambora_checkout_order_000000099', 0)
            ->willReturn(true);
        (new \ReflectionProperty(AbstractActionController::class, '_lockManager'))->setValue($accept, $lockManager);

        $locked = (new \ReflectionMethod(AbstractActionController::class, 'tryLockOrder'))
            ->invoke($accept, '000000099');

        $this->assertTrue($locked);
    }

    public function testOtherSignedParametersAreCheckedAgain(): void
    {
        $this->api = 'valid';
        $other = ['txnid' => '7654321', 'orderid' => '000000099', 'amount' => '3900', 'currency' => 'DKK'];
        $other['hash'] = hash('md5', implode('', $other) . self::MD5_KEY);

        $this->execute($this->ownParams());
        $this->execute($other);

        $this->assertCount(2, $this->apiCalls);
    }

    public function testTransactionOrderIdMustMatch(): void
    {
        $message = '';
        $this->assertFalse($this->validateTransaction(['orderid' => '000000099'], $message));
        $this->assertSame('The order id does not match the transaction', $message);
    }

    public function testApprovedTransactionIsValid(): void
    {
        $message = '';
        $this->assertTrue($this->validateTransaction([], $message), $message);
    }

    public function testTransactionStatusIsComparedInLowercase(): void
    {
        $message = '';
        $this->assertTrue($this->validateTransaction(['status' => 'Approved'], $message), $message);
        $this->assertTrue($this->validateTransaction(['status' => ' APPROVED '], $message), $message);
    }

    public function testTransactionThatIsNotApprovedIsNotValid(): void
    {
        foreach (['declined', 'deleted', ' ', ['approved']] as $status) {
            $message = '';
            $valid = $this->validateTransaction(['status' => $status], $message);
            $this->assertFalse($valid, 'Status: ' . json_encode($status));
            $this->assertStringStartsWith('The transaction is not approved', $message);
        }
    }

    public function testTransactionWithoutStatusIsNotValid(): void
    {
        foreach (['', null, '__unset__'] as $status) {
            $message = '';
            $valid = $this->validateTransaction(['status' => $status], $message);
            $this->assertFalse($valid, 'Status: ' . json_encode($status));
            $this->assertSame('The transaction is missing order id, currency, status or total', $message);
        }
    }

    public function testTransactionThatIsNotApprovedDoesNotAcceptTheOrder(): void
    {
        $this->api = 'valid';
        foreach (array_keys($this->transactions) as $txnid) {
            $this->transactions[$txnid][] = 'declined';
        }

        $this->execute($this->ownParams());

        $this->assertSame([], $this->saved);
        $this->assertSame([], $this->session->written);
        $this->assertSame([self::PROCESSING], $this->messages);
        $this->assertSame(self::HOME_PATH, $this->redirectPath);
    }

    /**
     * Validate an approved transaction for order 000000012 against matching callback parameters
     *
     * @param array $changes Values to change on the transaction. The value '__unset__' removes it.
     * @param string $message
     * @return bool
     */
    private function validateTransaction(array $changes, &$message): bool
    {
        $accept = $this->getMockBuilder(Accept::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $transaction = [
            'orderid' => '000000012',
            'status' => 'approved',
            'currency' => (object)['code' => 'DKK', 'number' => '208'],
            'total' => (object)['authorized' => 3900, 'feeamount' => 0],
        ];
        foreach ($changes as $key => $value) {
            if ($value === '__unset__') {
                unset($transaction[$key]);
            } else {
                $transaction[$key] = $value;
            }
        }
        $transactionResponse = (object)['transaction' => (object)$transaction];
        $merchantApi = $this->createMock(\Bambora\Online\Model\Api\Checkout\Merchant::class);
        $merchantApi->method('getTransaction')->willReturn($transactionResponse);
        $helper = $this->getMockBuilder(Data::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['generateCheckoutApiKey', 'getCheckoutModel', 'validateCheckoutApiResult'])
            ->getMock();
        $helper->method('generateCheckoutApiKey')->willReturn('api-key');
        $helper->method('getCheckoutModel')->willReturn($merchantApi);
        $helper->method('validateCheckoutApiResult')->willReturn(true);
        (new \ReflectionProperty(AbstractActionController::class, '_bamboraHelper'))->setValue($accept, $helper);

        $params = ['txnid' => '1234567', 'orderid' => '000000012', 'amount' => '3900', 'currency' => 'DKK'];
        $response = null;
        $method = new \ReflectionMethod(AbstractActionController::class, 'validateCallbackTransaction');
        return $method->invokeArgs($accept, [$params, $this->orders['000000012'], &$response, &$message]);
    }

    public function testLoadFreshOrderDoesNotUseTheRepositoryCache(): void
    {
        $order = $this->createOrder(99, '000000099');
        $orderFactory = $this->createMock(\Magento\Sales\Model\OrderFactory::class);
        $orderFactory->expects($this->once())->method('create')->willReturn($order);
        $resource = $this->createMock(\Magento\Sales\Model\ResourceModel\Order::class);
        $resource->expects($this->once())->method('load')->with($order, 99);
        $repository = $this->createMock(\Magento\Sales\Api\OrderRepositoryInterface::class);
        $repository->expects($this->never())->method('get');
        $controller = $this->createRealController();
        $this->setProperty('_orderFactory', $orderFactory, AbstractActionController::class, $controller);
        $this->setProperty('_orderResource', $resource, AbstractActionController::class, $controller);
        $this->setProperty('_orderRepository', $repository, AbstractActionController::class, $controller);

        $loaded = (new \ReflectionMethod(AbstractActionController::class, 'loadFreshOrder'))
            ->invoke($controller, 99);

        $this->assertSame($order, $loaded);
    }

    public function testSessionOrderIsLoadedByEntityId(): void
    {
        $order = $this->createOrder(99, '000000099');
        $orderFactory = $this->createMock(\Magento\Sales\Model\OrderFactory::class);
        $orderFactory->expects($this->once())->method('create')->willReturn($order);
        $resource = $this->createMock(\Magento\Sales\Model\ResourceModel\Order::class);
        $resource->expects($this->once())->method('load')->with($order, 99);
        $controller = $this->createRealController();
        $this->setProperty('_orderFactory', $orderFactory, AbstractActionController::class, $controller);
        $this->setProperty('_orderResource', $resource, AbstractActionController::class, $controller);
        $this->setProperty('_checkoutSession', $this->session, AbstractActionController::class, $controller);
        $this->setSession(99);
        $this->setProperty('_checkoutSession', $this->session, AbstractActionController::class, $controller);

        $loaded = (new \ReflectionMethod(AbstractActionController::class, '_getOrder'))->invoke($controller);

        $this->assertSame($order, $loaded);
    }

    /**
     * A controller with the real loadFreshOrder() and _getOrder()
     *
     * @return Accept
     */
    private function createRealController(): Accept
    {
        return $this->getMockBuilder(Accept::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
    }

    /**
     * Used by loadFreshOrder()
     *
     * @param mixed $id
     * @return Order
     */
    public function loadOrder($id): Order
    {
        return $this->database[(int)$id] ?? $this->createOrder(null, '');
    }

    /**
     * The attacker's own genuine parameters, signed by Worldline
     *
     * @return array
     */
    private function ownParams(): array
    {
        $params = ['ui' => 'fullscreen', 'language' => 'en-GB', 'txnid' => '1234567', 'orderid' => '000000099',
            'amount' => '3900', 'currency' => 'DKK'];
        return $params + ['hash' => hash('md5', implode('', $params) . self::MD5_KEY)];
    }

    /**
     * The attacker renames the signed orderid, so the hash stays valid, and can add another orderid
     *
     * @return array
     */
    private function renamedOrderId(): array
    {
        $params = [];
        foreach ($this->ownParams() as $key => $value) {
            $params[$key === 'orderid' ? 'x' : $key] = $value;
        }
        return $params;
    }

    /**
     * The Merchant API, answering from $this->transactions as set by $this->api
     *
     * @return \Bambora\Online\Model\Api\Checkout\Merchant|MockObject
     */
    private function createMerchantApi()
    {
        $merchantApi = $this->createMock(\Bambora\Online\Model\Api\Checkout\Merchant::class);
        $merchantApi->method('getTransaction')->willReturnCallback(function ($txnid) {
            $this->apiCalls[] = $txnid;
            if ($this->api === 'throw') {
                throw new \RuntimeException('The Merchant API is not available');
            }
            if ($this->api === 'down') {
                return null;
            }
            if (!isset($this->transactions[$txnid])) {
                return (object)['meta' => (object)[
                    'result' => false,
                    'message' => (object)['merchant' => 'Transaction not found', 'enduser' => ''],
                ]];
            }
            [$orderId, $authorized, $currency] = $this->transactions[$txnid];
            return (object)[
                'meta' => (object)['result' => true],
                'transaction' => (object)[
                    'orderid' => $this->api === 'valid' ? $orderId : '000000098',
                    'status' => $this->transactions[$txnid][3] ?? 'approved',
                    'currency' => (object)['code' => $currency, 'number' => ''],
                    'total' => (object)['authorized' => $authorized, 'feeamount' => 0],
                ],
            ];
        });
        return $merchantApi;
    }

    private function execute(array $query)
    {
        $this->query = $query;
        return $this->accept->execute();
    }

    /**
     * Nothing happens: no Merchant API check, no message, no accepted flag, and the success page redirect
     */
    private function assertNothing(): void
    {
        $this->assertSame([], $this->apiCalls, 'The Merchant API must not be called');
        $this->assertSame([], $this->messages);
        $this->assertSame([], $this->saved);
        $this->assertSame([], $this->session->written);
        $this->assertSame(self::SUCCESS_PATH, $this->redirectPath);
    }

    private function assertOrderNotUsed(): void
    {
        $this->assertSame([], $this->session->written, 'The order must not be put in the session');
        $this->assertSame([], $this->saved, 'The order must not be marked as accepted');
    }

    private function addOrder(Order $order): void
    {
        $this->orders[$order->getIncrementId()] = $order;
        $this->database[(int)$order->getId()] = $order;
    }

    private function createOrder(
        ?int $id,
        string $incrementId,
        ?string $paymentMethod = CheckoutPayment::METHOD_CODE,
        ?string $reference = null
    ): Order {
        $payment = $this->getMockBuilder(\Magento\Sales\Model\Order\Payment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getMethod', 'getAdditionalInformation', 'setAdditionalInformation', 'save', 'getOrder'])
            ->getMock();
        $payment->method('getMethod')->willReturn($paymentMethod);
        $payment->method('getAdditionalInformation')->willReturnCallback(function ($key = null) use ($reference) {
            return $key === CheckoutPayment::METHOD_REFERENCE ? $reference : null;
        });
        $payment->method('setAdditionalInformation')->willReturnCallback(
            function ($key, $value = null) use ($incrementId, &$payment) {
                if ($key === BamboraConstants::PAYMENT_STATUS_ACCEPTED) {
                    $this->accepted[$incrementId] = $value;
                }
                return $payment;
            }
        );
        $this->paymentOwners[spl_object_id($payment)] = $incrementId;
        $payment->expects($this->never())->method('save');
        $payment->method('getOrder')->willReturn(null);

        $order = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getIncrementId', 'getStoreId', 'getQuoteId', 'getPayment'])
            ->getMock();
        $order->method('getId')->willReturn($id);
        $order->method('getIncrementId')->willReturn($incrementId);
        $order->method('getStoreId')->willReturn(1);
        $order->method('getQuoteId')->willReturn($id);
        $order->method('getPayment')->willReturn($payment);
        return $order;
    }

    private function setSession(?int $lastOrderId): void
    {
        $this->session = new class ($lastOrderId) extends \Magento\Checkout\Model\Session {
            /**
             * @var string[]
             */
            public array $written = [];

            // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock
            public function __construct(private ?int $testOrderId)
            {
            }

            public function __call($method, $args)
            {
                if (str_starts_with($method, 'set')) {
                    $this->written[] = $method;
                    return $this;
                }
                return $method === 'getLastOrderId' ? $this->testOrderId : null;
            }
        };
        $this->setProperty('_checkoutSession', $this->session);
    }

    private function setProperty(
        string $name,
        $value,
        string $class = AbstractActionController::class,
        $target = null
    ): void {
        $property = new \ReflectionProperty($class, $name);
        $property->setValue($target ?? $this->accept, $value);
    }
}
