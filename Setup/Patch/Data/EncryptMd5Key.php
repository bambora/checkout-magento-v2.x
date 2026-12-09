<?php
namespace Bambora\Online\Setup\Patch\Data;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Encrypt the MD5 keys that are saved in plain text
 *
 * Before version 5.0.0 the MD5 key was saved in plain text. It is now saved encrypted, like the secret token.
 * Keys that are already encrypted are not changed.
 */
class EncryptMd5Key implements DataPatchInterface
{
    private const CONFIG_PATH = 'payment/bambora_checkout/md5key';

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var EncryptorInterface
     */
    private $encryptor;

    /**
     * @param ResourceConnection $resourceConnection
     * @param EncryptorInterface $encryptor
     */
    public function __construct(
        ResourceConnection $resourceConnection,
        EncryptorInterface $encryptor
    ) {
        $this->resourceConnection = $resourceConnection;
        $this->encryptor = $encryptor;
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('core_config_data');
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($table, ['config_id', 'value'])
                ->where('path = ?', self::CONFIG_PATH)
        );

        foreach ($rows as $row) {
            $value = trim((string)$row['value']);
            if ($value === '' || preg_match('/^\d+:\d+:\S+$/', $value)) {
                continue;
            }
            $connection->update(
                $table,
                ['value' => $this->encryptor->encrypt($value)],
                ['config_id = ?' => (int)$row['config_id']]
            );
        }

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }
}
