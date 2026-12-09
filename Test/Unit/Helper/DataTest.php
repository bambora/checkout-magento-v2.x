<?php
namespace Bambora\Online\Test\Unit\Helper;

use Bambora\Online\Helper\BamboraConstants;
use Bambora\Online\Helper\Data;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class DataTest extends TestCase
{
    /**
     * @var Data
     */
    private $helper;

    /**
     * @var ScopeConfigInterface|MockObject
     */
    private $scopeConfig;

    /**
     * @var EncryptorInterface|MockObject
     */
    private $encryptor;

    protected function setUp(): void
    {
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->encryptor = $this->createMock(EncryptorInterface::class);
        $context = $this->createMock(\Magento\Framework\App\Helper\Context::class);
        $context->method('getScopeConfig')->willReturn($this->scopeConfig);

        $this->helper = new Data(
            $context,
            $this->createMock(\Bambora\Online\Logger\BamboraLogger::class),
            $this->encryptor,
            $this->createMock(\Magento\Framework\Module\ModuleListInterface::class),
            $this->createMock(\Magento\Framework\ObjectManagerInterface::class),
            $this->createMock(\Magento\Framework\Locale\ResolverInterface::class),
            $this->createMock(\Magento\Framework\Pricing\Helper\Data::class),
            $this->createMock(\Magento\Framework\App\ProductMetadataInterface::class),
            $this->getMockBuilder(\Magento\Sales\Model\Order\ItemFactory::class)
                ->disableOriginalConstructor()
                ->getMock(),
            $this->createMock(\Magento\Framework\App\CacheInterface::class)
        );
    }

    /**
     * @return array
     */
    public static function minorunitsProvider(): array
    {
        return [
            // Floats can not hold these prices exactly, ex. 1.10 * 100 = 110.00000000000001
            'round up 1.10' => [1.10, 2, BamboraConstants::ROUND_UP, 110],
            'round up 0.57' => [0.57, 2, BamboraConstants::ROUND_UP, 57],
            'round up 1.001' => [1.001, 2, BamboraConstants::ROUND_UP, 101],
            'round down 19.99' => [19.99, 2, BamboraConstants::ROUND_DOWN, 1999],
            'round down 4.35' => [4.35, 2, BamboraConstants::ROUND_DOWN, 435],
            'round down 1.009' => [1.009, 2, BamboraConstants::ROUND_DOWN, 100],
            'round default 39' => [39, 2, BamboraConstants::ROUND_DEFAULT, 3900],
            'round default 1.005' => [1.005, 2, BamboraConstants::ROUND_DEFAULT, 101],
            'string amount' => ['12.34', 2, BamboraConstants::ROUND_DEFAULT, 1234],
            'zero minorunits' => [1234.5, 0, BamboraConstants::ROUND_DOWN, 1234],
            'three minorunits' => [1.2345, 3, BamboraConstants::ROUND_UP, 1235],
            'empty' => [null, 2, BamboraConstants::ROUND_UP, 0],
        ];
    }

    /**
     * PHPUnit 9 (Magento 2.4.6) reads the annotation, PHPUnit 10 and later the attribute.
     *
     * @dataProvider minorunitsProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('minorunitsProvider')]
    public function testConvertPriceToMinorunits($amount, $minorunits, $roundingMode, $expected): void
    {
        $this->assertSame($expected, $this->helper->convertPriceToMinorunits($amount, $minorunits, $roundingMode));
    }

    public function testIsValidMd5HashAcceptsCorrectHashInAnyCase(): void
    {
        $params = ['txnid' => '123', 'orderid' => '000000001', 'amount' => '3900', 'currency' => 'DKK'];
        $hash = hash('md5', '1230000000013900DKK' . 'secret');

        $this->assertTrue($this->helper->isValidMd5Hash($params + ['hash' => $hash], 'secret'));
        $this->assertTrue($this->helper->isValidMd5Hash($params + ['hash' => strtoupper($hash)], 'secret'));
    }

    public function testIsValidMd5HashRejectsWrongHashKeyOrParams(): void
    {
        $params = ['txnid' => '123', 'amount' => '3900'];
        $hash = hash('md5', '1233900' . 'secret');

        $this->assertFalse($this->helper->isValidMd5Hash($params + ['hash' => $hash], 'other'));
        $this->assertFalse($this->helper->isValidMd5Hash($params + ['hash' => $hash], ''));
        $changed = ['txnid' => '123', 'amount' => '3901', 'hash' => $hash];
        $this->assertFalse($this->helper->isValidMd5Hash($changed, 'secret'));
        $this->assertFalse($this->helper->isValidMd5Hash($params, 'secret'));
        $this->assertFalse($this->helper->isValidMd5Hash(['txnid' => ['123'], 'hash' => $hash], 'secret'));
    }

    public function testGetMd5KeyDecryptsEncryptedValue(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('0:3:encrypteddata');
        $this->encryptor->expects($this->once())->method('decrypt')->with('0:3:encrypteddata')->willReturn('secret');

        $this->assertSame('secret', $this->helper->getMd5Key(1));
    }

    public function testGetMd5KeyAcceptsPlainTextValue(): void
    {
        $this->scopeConfig->method('getValue')->willReturn(' plainkey ');
        $this->encryptor->expects($this->never())->method('decrypt');

        $this->assertSame('plainkey', $this->helper->getMd5Key(1));
        $this->assertTrue($this->helper->hasMd5Key(1));
    }

    public function testGetSecretTokenDecryptsEncryptedValue(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('0:3:encrypteddata');
        $this->encryptor->expects($this->once())->method('decrypt')->with('0:3:encrypteddata')->willReturn('token');

        $this->assertSame('token', $this->helper->getSecretToken(1));
    }

    public function testGetSecretTokenAcceptsPlainTextValue(): void
    {
        // bin/magento config:set saves the secret token in plain text.
        $this->scopeConfig->method('getValue')->willReturn('PlainSecretToken123');
        $this->encryptor->expects($this->never())->method('decrypt');

        $this->assertSame('PlainSecretToken123', $this->helper->getSecretToken(1));
    }

    public function testHasMd5KeyIsFalseWithoutKey(): void
    {
        $this->scopeConfig->method('getValue')->willReturn(null);

        $this->assertFalse($this->helper->hasMd5Key(1));
    }

    public function testSignedCallbackParamsRemovesTheParametersAfterTheHash(): void
    {
        // Ex. added by a rewrite rule at the hosting: /index.php?$args&q=$uri
        $signed = ['txnid' => '1', 'orderid' => '000000001', 'hash' => 'abc'];
        $unsignedKeys = null;

        $result = $this->helper->getSignedCallbackParams($signed + ['q' => '/', 'utm' => 'x'], $unsignedKeys);

        $this->assertSame($signed, $result);
        $this->assertSame(['q', 'utm'], $unsignedKeys);
    }

    public function testSignedCallbackParamsKeepsTheParametersWithNothingAfterTheHashOrNoHash(): void
    {
        $signed = ['txnid' => '1', 'hash' => 'abc'];
        $unsignedKeys = null;
        $this->assertSame($signed, $this->helper->getSignedCallbackParams($signed, $unsignedKeys));
        $this->assertSame([], $unsignedKeys);

        $this->assertSame(['txnid' => '1'], $this->helper->getSignedCallbackParams(['txnid' => '1']));
        $this->assertSame([], $this->helper->getSignedCallbackParams([]));
    }
}
