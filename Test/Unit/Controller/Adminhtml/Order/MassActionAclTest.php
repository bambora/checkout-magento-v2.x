<?php
namespace Bambora\Online\Test\Unit\Controller\Adminhtml\Order;

use Bambora\Online\Controller\Adminhtml\Order\MassCancelVoid;
use Bambora\Online\Controller\Adminhtml\Order\MassInvoiceCapture;
use Bambora\Online\Controller\Adminhtml\Order\MassInvoiceRefund;
use PHPUnit\Framework\TestCase;

/**
 * The mass actions must require the core permission of the operation, not only the permission to edit orders
 */
class MassActionAclTest extends TestCase
{
    private const CONTROLLER_DIR = __DIR__ . '/../../../../../Controller/Adminhtml/Order';

    public function testMassActionsRequireTheCorePermission(): void
    {
        $this->assertSame('Magento_Sales::cancel', MassCancelVoid::ADMIN_RESOURCE);
        $this->assertSame('Magento_Sales::invoice', MassInvoiceCapture::ADMIN_RESOURCE);
        $this->assertSame('Magento_Sales::creditmemo', MassInvoiceRefund::ADMIN_RESOURCE);
    }

    public function testEveryOrderActionDeclaresItsOwnPermission(): void
    {
        $files = glob(self::CONTROLLER_DIR . '/*.php');
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $class = 'Bambora\\Online\\Controller\\Adminhtml\\Order\\' . basename($file, '.php');
            $constant = new \ReflectionClassConstant($class, 'ADMIN_RESOURCE');
            $this->assertSame(
                $class,
                $constant->getDeclaringClass()->getName(),
                "{$class} must declare ADMIN_RESOURCE, otherwise it inherits Magento_Sales::actions_edit"
            );
        }
    }

    public function testMassDeleteDoesNotExist(): void
    {
        $this->assertFileDoesNotExist(self::CONTROLLER_DIR . '/MassDelete.php');
    }
}
