<?php
/**
 * Copyright © Qliro AB. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Qliro\QliroOne\Test\Unit\Model\Config;

use Magento\Config\Model\ResourceModel\Config\Data\Collection;
use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;
use Qliro\QliroOne\Model\Config\Exporter;

/**
 * @see \Qliro\QliroOne\Model\Config\Exporter
 */
class ExporterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/qliro-exporter-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/Qliro/*') ?: []);
        @rmdir($this->dir . '/Qliro');
        rmdir($this->dir);
    }

    public function testNoApiCredentialIsExported(): void
    {
        $rows = [
            'payment/qliroone/qliro_api/merchant_api_key' => 'current-key',
            'payment/qliroone/qliro_api/merchant_api_secret' => 'current-secret',
            'payment/qliroone/qliro_api/previous_credentials' => 'replaced-pairs',
            'payment/qliroone/active' => 'visible-value',
        ];
        $collection = $this->createMock(Collection::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator(array_map(
            fn (string $path, string $value) => new DataObject(
                ['scope' => 'default', 'scope_id' => 0, 'path' => $path, 'value' => $value]
            ),
            array_keys($rows),
            $rows
        )));
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getPath')->willReturn($this->dir);

        $exporter = new Exporter($factory, $directoryList, $this->createMock(ProductMetadataInterface::class));
        $csv = (string)file_get_contents($this->dir . '/' . $exporter->getConfigs());

        self::assertStringContainsString('visible-value', $csv);
        self::assertSame(3, substr_count($csv, '******'));

        foreach (['current-key', 'current-secret', 'replaced-pairs'] as $secret) {
            self::assertStringNotContainsString($secret, $csv);
        }
    }
}
