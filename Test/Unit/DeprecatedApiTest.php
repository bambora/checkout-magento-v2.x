<?php
namespace Bambora\Online\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The module must not use the deprecated Magento APIs that have been replaced
 */
class DeprecatedApiTest extends TestCase
{
    private const MODULE_DIR = __DIR__ . '/../..';

    public function testControllersDoNotExtendTheDeprecatedAction(): void
    {
        $files = glob(self::MODULE_DIR . '/Controller/Checkout/*.php');
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $class = '\\Bambora\\Online\\Controller\\Checkout\\' . basename($file, '.php');
            $this->assertFalse(
                is_subclass_of($class, \Magento\Framework\App\Action\Action::class),
                "{$class} extends the deprecated Action class"
            );
            $this->assertTrue(
                is_subclass_of($class, \Magento\Framework\App\Action\HttpGetActionInterface::class),
                "{$class} does not implement HttpGetActionInterface"
            );
        }
    }

    public function testNoObjectManager(): void
    {
        $found = 0;
        foreach (['Controller', 'Observer', 'Helper'] as $directory) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(self::MODULE_DIR . '/' . $directory, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $found++;
                $code = (string)file_get_contents($file->getPathname());
                $this->assertStringNotContainsString(
                    'ObjectManager::',
                    $code,
                    $file->getPathname() . ' uses the ObjectManager statically'
                );
                $this->assertStringNotContainsString(
                    'App\\ObjectManager',
                    $code,
                    $file->getPathname() . ' uses the App\\ObjectManager'
                );
            }
        }
        $this->assertGreaterThan(0, $found);
    }

    /**
     * The production PHP files of the module, relative to the module root, Test directory excluded
     *
     * @return string[] Absolute paths with forward slashes, keyed by the path relative to the module root
     */
    private function productionFiles(): array
    {
        $root = str_replace('\\', '/', (string)realpath(self::MODULE_DIR));
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        $files = [];
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $relative = substr($path, strlen($root) + 1);
            if ($file->getExtension() !== 'php' || strpos($relative, 'Test/') === 0) {
                continue;
            }
            $files[$relative] = $path;
        }
        return $files;
    }

    public function testNoModelLoadOrSave(): void
    {
        $patterns = [
            '/->loadByIncrementId\(/',
            '/_orderFactory->create\(\)->load\(/',
            '/\$(order|payment|savedOrder|item)->save\(\)/',
        ];
        $files = $this->productionFiles();
        $this->assertGreaterThan(0, count($files), 'No production files were scanned');
        $this->assertArrayHasKey('Controller/AbstractActionController.php', $files);
        $found = [];
        foreach ($files as $path) {
            $code = (string)file_get_contents($path);
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $code)) {
                    $found[] = $path . ' matches ' . $pattern;
                }
            }
        }
        $this->assertSame([], $found, "Load and save through the repositories:\n" . implode("\n", $found));
    }

    public function testNoDeprecatedOrderComments(): void
    {
        $patterns = [
            '/addStatusHistoryComment\(/',
            '/setIsCustomerNotified\([^)]*\)\s*->save\(\)/',
        ];
        $files = $this->productionFiles();
        $this->assertGreaterThan(0, count($files), 'No production files were scanned');
        $this->assertArrayHasKey('Controller/AbstractActionController.php', $files);
        $found = [];
        foreach ($files as $path) {
            $code = (string)file_get_contents($path);
            foreach ($patterns as $pattern) {
                $count = preg_match_all($pattern, $code);
                if ($count) {
                    $found[] = $path . ' matches ' . $pattern . ' x' . $count;
                }
            }
        }
        $this->assertSame([], $found, "Use addCommentToStatusHistory and the repository:\n" . implode("\n", $found));
    }
}
